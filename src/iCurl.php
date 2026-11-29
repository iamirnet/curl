<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Last modified: 7/9/20, 3:50 PM
 * Copyright (c) 2024. Powered by iamir.net
 */

namespace iAmirNet\Curl;

class iCurl
{
    /**
     * @var array The parsed response headers of the last request that asked
     *            for them with the 'CURl_I_HEADERS' option.
     */
    private static $last_headers = [];

    /**
     * @var array The parsed trailers of the last request that asked for them
     *            with the 'CURl_I_HEADERS' option.
     */
    private static $last_trailers = [];

    /**
     * Converts a raw HTTP header string into an associative array.
     *
     * @param string $header The raw HTTP header string.
     * @return array The headers as an associative array, including the HTTP status.
     */
    public static function headers2Array($header)
    {
        $headers = array();
        $lines = explode("\r\n", $header);
        $headers['http_status'] = array_shift($lines);
        foreach ($lines as $index => $line) {
            if (!empty($line)) {
                try {
                    $line = array_map('trim', explode(":", $line, 2));
                    $headers[isset($line[1]) ? $line[0] : "header_{$index}"] = @$line[1] ?: $line[0];
                } catch (\Throwable $exception) {
                }
            }
        }
        return $headers;
    }

    /**
     * Constructs a complete URL with optional query parameters.
     *
     * @param string $url The base URL.
     * @param array $params Query parameters as an associative array.
     * @return string The full URL with appended query parameters.
     */
    private static function endpoint(string $url, array $params = []): string
    {
        return count($params) ? ("{$url}?" . http_build_query($params, '', '&')) : $url;
    }

    /**
     * Initializes a cURL session with common settings.
     *
     * @param string $url The request URL.
     * @param array $headers HTTP headers for the request.
     * @param array $options Additional cURL options.
     * @return resource The initialized cURL handle.
     */
    private static function init(string $url, array $headers, array $options)
    {
        $curl = curl_init();
        $proxy = !empty($options['CURl_I_PROXY']) ? static::proxy($options['CURl_I_PROXY']) : false;
        $version = !empty($options['CURl_I_HTTP_VERSION']) ? static::http_version($options['CURl_I_HTTP_VERSION']) : false;
        $collect = !empty($options['CURl_I_HEADERS']);
        unset($options['CURl_I_TYPE']);
        unset($options['CURl_I_PROXY']);
        unset($options['CURl_I_HTTP_VERSION']);
        unset($options['CURl_I_HEADERS']);
        unset($options['CURl_I_RAW']);
        curl_setopt($curl, CURLOPT_URL, $url);
        if ($version !== false)
            curl_setopt($curl, CURLOPT_HTTP_VERSION, $version);
        if ($collect && !isset($options[CURLOPT_HEADERFUNCTION])) {
            static::$last_headers = [];
            static::$last_trailers = [];
            curl_setopt($curl, CURLOPT_HEADERFUNCTION, static::header_collector(static::$last_headers, static::$last_trailers));
        }
        if (!isset($options[CURLOPT_RETURNTRANSFER]))
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        if (!isset($options[CURLOPT_SSL_VERIFYPEER]))
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        if (!isset($options[CURLOPT_SSL_VERIFYHOST]))
            curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        if ($proxy) {
            curl_setopt($curl, CURLOPT_PROXYTYPE, $proxy[0]);
            curl_setopt($curl, CURLOPT_PROXY, $proxy[1]);
        }
        curl_setopt_array($curl, $options);
        return $curl;
    }

    /**
     * Executes a cURL request and processes the response.
     *
     * @param resource $curl The cURL handle.
     * @param array $request_headers HTTP headers used for the request.
     * @param array $options Additional options used for the request.
     * @return array Response details, including status, headers, and body.
     */
    private static function execute($curl, $request_headers, $options = [])
    {
        $time = microtime(true);
        $response = curl_exec($curl);
        $result['executed_time'] = round(microtime(true) - $time, 3);
        $request_info = curl_getinfo($curl);
        $header_size = @$options[CURLOPT_HEADER] ? curl_getinfo($curl, CURLINFO_HEADER_SIZE) : 0;
        $headers = @$options[CURLOPT_HEADER] ? static::headers2Array(substr($response, 0, $header_size)) : [];

        $output = substr($response, $header_size);
        if (empty($options['CURl_I_RAW']))
            try {
                if (@$headers['content-encoding'] == "gzip" || str_contains(json_encode($request_headers), 'gzip'))
                    $output = zlib_decode($output);
            }catch (\Throwable $exception){}

        if (!empty($options['CURl_I_HEADERS'])) {
            $headers = static::$last_headers + $headers;
            $result['response_trailers'] = static::$last_trailers;
        }

        $result['response_headers'] = $headers;
        $result['request_info'] = $request_info;
        $result['request_headers'] = $request_headers;
        $result['options'] = $options;

        if (curl_errno($curl))
            return array_merge(['status' => false, 'code' => -100, 'message' => curl_error($curl)], $result);
        elseif (($http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE)) !== 200)
            return array_merge(['status' => false, 'code' => "h_" . $http_code, 'message' => curl_error($curl), 'response' => $output], $result);

        curl_close($curl);
        return array_merge(['status' => true, 'code' => 200, 'message' => 'The operation was successful.', 'response' => $output], $result);
    }

    /**
     * Sends a POST request.
     *
     * @param string $url The request URL.
     * @param array $params Query parameters.
     * @param mixed $data The data to send in the POST body.
     * @param array $headers HTTP headers.
     * @param array $options Additional cURL options.
     * @return array Response details, including status and response body.
     */
    public static function post(string $url, array $params = [], $data = null, array $headers = [], array $options = [])
    {
        $curl = static::init(static::endpoint($url, $params), $headers, $options);
        curl_setopt($curl, CURLOPT_POST, true);
        if (static::has_body($data, $options)) curl_setopt($curl, CURLOPT_POSTFIELDS, static::body($headers, $data, $options));
        return static::execute($curl, $headers, $options);
    }

    /**
     * Sends a GET request.
     *
     * @param string $url The request URL.
     * @param array $params Query parameters.
     * @param array $headers HTTP headers.
     * @param array $options Additional cURL options.
     * @return array Response details, including status and response body.
     */
    public static function get(string $url, array $params = [], array $headers = [], array $options = [])
    {
        return static::execute(static::init(static::endpoint($url, $params), $headers, $options), $headers, $options);
    }

    /**
     * Sends a DELETE request.
     *
     * @param string $url The request URL.
     * @param array $params Query parameters.
     * @param mixed $data Data to include in the request body.
     * @param array $headers HTTP headers.
     * @param array $options Additional cURL options.
     * @return array Response details, including status and response body.
     */
    public static function delete(string $url, array $params = [], $data = [], array $headers = [], array $options = [])
    {
        return static::other('DELETE', ...func_get_args());
    }

    /**
     * Sends a PUT request.
     *
     * @param string $url The request URL.
     * @param array $params Query parameters.
     * @param mixed $data Data to include in the request body.
     * @param array $headers HTTP headers.
     * @param array $options Additional cURL options.
     * @return array Response details, including status and response body.
     */
    public static function put(string $url, array $params = [], $data = [], array $headers = [], array $options = [])
    {
        return static::other('PUT', ...func_get_args());
    }

    /**
     * Sends a request with a custom HTTP method.
     *
     * @param string $method The HTTP method (e.g., PATCH, OPTIONS).
     * @param string $url The request URL.
     * @param array $params Query parameters.
     * @param mixed $data Data to include in the request body.
     * @param array $headers HTTP headers.
     * @param array $options Additional cURL options.
     * @return array Response details, including status and response body.
     */
    public static function other(string $method, string $url, array $params = [], $data = [], array $headers = [], array $options = [])
    {
        $curl = static::init(static::endpoint($url, $params), $headers, $options);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        if (static::has_body($data, $options)) curl_setopt($curl, CURLOPT_POSTFIELDS, static::body($headers, $data, $options));
        return static::execute($curl, $headers, $options);
    }

    /**
     * Downloads a file from the given URL and saves it to the specified path.
     *
     * @param string $base The base URL.
     * @param string $url The endpoint to fetch the file from.
     * @param string $out Path to save the downloaded file.
     * @param array $params Query parameters.
     * @param mixed $data Data to include in the request body.
     * @param array $headers HTTP headers.
     * @param string $method HTTP method to use (default: GET).
     * @param array $options Additional cURL options.
     * @return array Status of the operation and storage location.
     */
    public static function download(string $base, string $url, string $out, array $params = [], $data = null, array $headers = [], string $method = 'GET', array $options = [])
    {
        $fp = fopen($out, 'w+');
        $options_all = [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEFILE => '',
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows; U; Windows NT 6.1; en-US; rv:1.9.1.2) Gecko/20090729 Firefox/3.5.2 GTB5',
            CURLOPT_FILE => $fp,
            'CURl_I_TYPE' => "FILE",
        ];
        foreach ($options as $index => $option)
            $options_all[$index] = $option;
        $result = static::request($base, $url, $params, $data, $headers, $method, $options_all, false);
        if (is_array($result) && isset($result['status']) && !$result['status']) {
            if (file_exists($out)) unlink($out);
            return $result;
        }
        fclose($fp);
        return ['status' => true, 'storage' => $out];
    }

    /**
     * Checks if a resource exists at the given URL.
     *
     * @param string $url The URL to check.
     * @return bool True if the resource exists, false otherwise.
     */
    public static function exists(string $url): bool
    {
        $file_headers = @get_headers($url);
        return !(!$file_headers || strpos($file_headers[0], '404') !== false);
    }

    /**
     * Decodes a JSON response into an associative array.
     *
     * @param mixed $response The JSON string or data to decode.
     * @return mixed The decoded array or the original response if decoding fails.
     */
    public static function json_decode($response)
    {
        $output = json_decode($response, true);
        return (json_last_error() === JSON_ERROR_NONE) ? $output : $response;
    }

    /**
     * Checks if a given string is valid JSON.
     *
     * @param mixed $string The string to check.
     * @return bool True if the string is valid JSON, false otherwise.
     */
    public static function is_json($string)
    {
        if (is_array($string))
            return false;
        json_decode($string);
        return (json_last_error() == JSON_ERROR_NONE);
    }

    /**
     * Converts data to a format suitable for sending based on the content type.
     *
     * @param array $headers HTTP headers.
     * @param mixed $data Data to convert.
     * @return mixed The formatted data.
     */
    public static function convert_data($headers, $data)
    {
        $content_type = static::get_content_type($headers);
        if (static::is_content_type_json($headers, $content_type))
            return is_array($data) || is_object($data) ? json_encode((array)$data) : $data;
        if (static::is_content_type_url($headers, $content_type))
            return is_array($data) || is_object($data) ? http_build_query((array)$data) : $data;
        return $data;
    }

    /**
     * Tells whether the given data should be sent as a request body.
     *
     * Raw requests send anything that is not null, so that an empty string or
     * a "0" byte reaches the server untouched; without 'CURl_I_RAW' the old
     * truthiness check is kept.
     *
     * @param mixed $data Data to send.
     * @param array $options Additional options used for the request.
     * @return bool True when the body must be attached to the request.
     */
    private static function has_body($data, $options)
    {
        return !empty($options['CURl_I_RAW']) ? $data !== null : (bool)$data;
    }

    /**
     * Prepares the request body, leaving raw bodies untouched.
     *
     * @param array $headers HTTP headers.
     * @param mixed $data Data to send.
     * @param array $options Additional options used for the request.
     * @return mixed The body to hand to cURL.
     */
    private static function body($headers, $data, $options)
    {
        return !empty($options['CURl_I_RAW']) ? $data : static::convert_data($headers, $data);
    }

    /**
     * Converts an associative array of headers into cURL header lines.
     *
     * @param array $headers Headers as an associative array.
     * @return array The headers as "Name: value" lines.
     */
    public static function header_lines(array $headers): array
    {
        $lines = [];
        foreach ($headers as $index => $header)
            $lines[] = "{$index}: {$header}";
        return $lines;
    }

    /**
     * Builds a CURLOPT_HEADERFUNCTION callback that fills a header map and,
     * separately, the trailers that arrive after the body.
     *
     * Names are lower-cased; the status line is kept under 'http_status'. A
     * repeated header keeps its last value, as headers2Array does.
     *
     * @param array $headers Filled with the response headers.
     * @param array $trailers Filled with the trailers of the response.
     * @return callable The callback to pass to CURLOPT_HEADERFUNCTION.
     */
    public static function header_collector(&$headers, &$trailers): callable
    {
        $headers = [];
        $trailers = [];
        $body_started = false;
        return function ($curl, $line) use (&$headers, &$trailers, &$body_started) {
            $length = strlen($line);
            $trimmed = trim($line);
            if ($trimmed === '') {
                if ($headers) $body_started = true;
                return $length;
            }
            if (stripos($trimmed, 'HTTP/') === 0) {
                $headers = ['http_status' => $trimmed];
                $trailers = [];
                $body_started = false;
                return $length;
            }
            $parts = array_map('trim', explode(':', $trimmed, 2));
            $name = strtolower($parts[0]);
            $value = isset($parts[1]) ? $parts[1] : '';
            if ($body_started)
                $trailers[$name] = $value;
            else
                $headers[$name] = $value;
            return $length;
        };
    }

    /**
     * Resolves an HTTP version given as '1.0', '1.1', '2', '2.0', '2tls' or
     * '2prior' (or as a CURL_HTTP_VERSION_* constant) into the cURL value.
     *
     * @param mixed $version The wanted version.
     * @return int|false The cURL constant, or false when it is unknown or the
     *                   installed cURL does not provide it.
     */
    public static function http_version($version)
    {
        if (is_int($version))
            return $version;
        $names = [
            '1.0' => 'CURL_HTTP_VERSION_1_0',
            '1.1' => 'CURL_HTTP_VERSION_1_1',
            '2' => 'CURL_HTTP_VERSION_2_0',
            '2.0' => 'CURL_HTTP_VERSION_2_0',
            '2tls' => 'CURL_HTTP_VERSION_2TLS',
            '2prior' => 'CURL_HTTP_VERSION_2_PRIOR_KNOWLEDGE',
        ];
        $name = @$names[strtolower(trim((string)$version))];
        return $name && defined($name) ? constant($name) : false;
    }

    /**
     * Tells whether the installed cURL was built with HTTP/2 support.
     *
     * @return bool True when HTTP/2 can be negotiated.
     */
    public static function supports_http2(): bool
    {
        $version = @curl_version();
        return defined('CURL_VERSION_HTTP2') && is_array($version) && (bool)($version['features'] & CURL_VERSION_HTTP2);
    }

    /**
     * Checks if the content type is JSON.
     *
     * @param array $headers HTTP headers.
     * @param string|null $content_type Optional explicit content type.
     * @return bool True if the content type is JSON, false otherwise.
     */
    public static function is_content_type_json($headers, $content_type = null)
    {
        return static::is_content_type($headers, 'json', $content_type);
    }

    /**
     * Checks if the content type is URL-encoded.
     *
     * @param array $headers HTTP headers.
     * @param string|null $content_type Optional explicit content type.
     * @return bool True if the content type is URL-encoded, false otherwise.
     */
    public static function is_content_type_url($headers, $content_type = null)
    {
        return static::is_content_type($headers, 'x-www-form-urlencoded', $content_type);
    }

    /**
     * Checks if the content type matches a given type.
     *
     * @param array $headers HTTP headers.
     * @param string $type The type to check (e.g., JSON, URL-encoded).
     * @param string|null $content_type Optional explicit content type.
     * @return bool True if the content type matches, false otherwise.
     */
    public static function is_content_type($headers, $type, $content_type = null)
    {
        $content_type = ($content_type ?: static::get_content_type($headers)) ?: '';
        return strpos($content_type, $type) !== false || $content_type == $type;
    }

    /**
     * Extracts the content type from headers.
     *
     * @param array $headers HTTP headers.
     * @return string|false The content type or false if not found.
     */
    public static function get_content_type($headers)
    {
        foreach ($headers as $header)
            if (strpos(strtolower($header), 'content-type') !== false)
                try {
                    return trim(explode(':', $header)[1]);
                } catch (\Throwable $exception) {
                    return $header;
                }
        return false;
    }

    /**
     * Sends an HTTP request using the specified method and parameters.
     *
     * @param string $base The base URL.
     * @param string $url The endpoint URL.
     * @param array $params Query parameters.
     * @param mixed $data Data to send in the request body.
     * @param array $headers HTTP headers.
     * @param string $method HTTP method (GET, POST, etc.).
     * @param array $options Additional cURL options.
     * @param bool $is_json Whether to decode the response as JSON.
     * @return array The response details, including status and body.
     */
    public static function request(string $base, string $url, array $params = [], $data = null, array $headers = [], string $method = 'GET', array $options = [], $is_json = true)
    {
        $formattedHeaders = static::header_lines($headers);
        $endpoint = "{$base}{$url}";
        switch (strtoupper($method)) {
            case 'GET':
                $result = static::get($endpoint, $params, $formattedHeaders, $options);
                break;
            case 'POST':
                $result = static::post($endpoint, $params, $data, $formattedHeaders, $options);
                break;
            case 'DELETE':
                $result = static::delete($endpoint, $params, $data, $formattedHeaders, $options);
                break;
            case 'PUT':
                $result = static::put($endpoint, $params, $data, $formattedHeaders, $options);
                break;
            default:
                $result = static::other($method, $endpoint, $params, $data, $formattedHeaders, $options);
                break;
        }
        if ($is_json && isset($result['response']))
            $result['response'] = static::json_decode($result['response']);
        return $result;
    }


    /**
     * Sends a request and hands the response body to a callback as it
     * arrives, instead of buffering it.
     *
     * The callback is called with every chunk cURL reads, while the response
     * is still open, and gets the response headers parsed so far:
     *
     *     function (string $chunk, array $headers, array $trailers)
     *
     * Chunks are the bytes as they come off the socket, so a frame or an
     * event may be split across calls: assembling them is the caller's job.
     * Returning false (or any falsy value other than null, so a callback that
     * returns nothing keeps reading) stops the transfer, and so does throwing
     * from the callback; the handle is closed cleanly either way and the
     * exception is rethrown to the caller. No gzip decoding and no JSON
     * decoding happen on a stream.
     *
     * @param string $base The base URL.
     * @param string $url The endpoint URL.
     * @param callable $on_chunk Called with every chunk of the response body.
     * @param array $params Query parameters.
     * @param mixed $data Data to send in the request body.
     * @param array $headers HTTP headers as an associative array.
     * @param string $method HTTP method (GET, POST, etc.).
     * @param array $options Additional cURL options.
     * @return array The outcome, including the response headers, the trailers
     *               and how many chunks the callback received.
     */
    public static function stream(string $base, string $url, callable $on_chunk, array $params = [], $data = null, array $headers = [], string $method = 'GET', array $options = [])
    {
        $formattedHeaders = static::header_lines($headers);
        $response_headers = $response_trailers = [];
        $chunks = 0;
        $aborted = false;
        $failure = null;
        $request_options = $options;
        $request_options[CURLOPT_RETURNTRANSFER] = false;
        $request_options[CURLOPT_HEADER] = false;
        $request_options[CURLOPT_HEADERFUNCTION] = static::header_collector($response_headers, $response_trailers);
        $request_options[CURLOPT_WRITEFUNCTION] = function ($curl, $chunk) use ($on_chunk, &$response_headers, &$response_trailers, &$chunks, &$aborted, &$failure) {
            try {
                $keep = $on_chunk($chunk, $response_headers, $response_trailers);
            } catch (\Throwable $exception) {
                $failure = $exception;
                return 0;
            }
            $chunks++;
            if ($keep !== null && !$keep) {
                $aborted = true;
                return 0;
            }
            return strlen($chunk);
        };

        $curl = static::init(static::endpoint("{$base}{$url}", $params), $formattedHeaders, $request_options);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        if (static::has_body($data, $options)) curl_setopt($curl, CURLOPT_POSTFIELDS, static::body($formattedHeaders, $data, $options));

        $time = microtime(true);
        curl_exec($curl);
        $result = [
            'executed_time' => round(microtime(true) - $time, 3),
            'chunks' => $chunks,
            'aborted' => $aborted,
            'response_headers' => $response_headers,
            'response_trailers' => $response_trailers,
            'request_info' => curl_getinfo($curl),
            'request_headers' => $formattedHeaders,
            'options' => $options,
        ];
        $error = curl_errno($curl) ? curl_error($curl) : null;
        $http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($failure)
            throw $failure;
        if ($aborted)
            return array_merge(['status' => false, 'code' => 'aborted', 'message' => 'The stream was stopped by the callback.'], $result);
        if ($error !== null)
            return array_merge(['status' => false, 'code' => -100, 'message' => $error], $result);
        if ($http_code !== 200)
            return array_merge(['status' => false, 'code' => "h_" . $http_code, 'message' => ''], $result);
        return array_merge(['status' => true, 'code' => 200, 'message' => 'The operation was successful.'], $result);
    }

    public static function proxy($url)
    {
        $parsed = parse_url($url);
        if (!isset($parsed['scheme'], $parsed['host'], $parsed['port']))
            return false;

        $scheme = strtolower($parsed['scheme']);
        $host = $parsed['host'];
        $port = $parsed['port'];

        $address = "{$host}:{$port}";
        switch ($scheme) {
            case 'http':
            case 'https':
                $type = CURLPROXY_HTTP;
                break;
            case 'socks':
            case 'socks5':
                $type = CURLPROXY_SOCKS5;
                break;
            case 'socks4':
                $type = CURLPROXY_SOCKS4;
                break;
            default:
                return false;
        }
        return [$type, $address];
    }

    public static function randomUA()
    {
        return sprintf(
            "Mozilla/5.0 (Windows NT %d.0; Win64; x64) AppleWebKit/537.%d (KHTML, like Gecko) Chrome/%d.0.%d.120 Safari/537.%d",
            rand(6, 15), rand(36, 86), rand(90, 120), rand(2000, 6000), rand(36, 86));
    }
}
