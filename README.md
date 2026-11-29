[![Latest Version](https://img.shields.io/github/release/iamirnet/curl.svg?style=flat-square)](https://github.com/iamirnet/curl/releases)
[![GitHub last commit](https://img.shields.io/github/last-commit/iamirnet/curl.svg?style=flat-square)](#)
[![Packagist Downloads](https://img.shields.io/packagist/dt/iamirnet/curl.svg?style=flat-square)](https://packagist.org/packages/iamirnet/curl)

# iCurl

iCurl is a lightweight PHP library for making HTTP requests using cURL. It supports various HTTP methods, handles JSON and URL-encoded data, and simplifies common cURL operations.

---

## Features

- Easy-to-use interface for HTTP methods: `GET`, `POST`, `PUT`, `DELETE`, and more.
- Automatic handling of query parameters and data formatting.
- Streaming reads: the response body handed to a callback as it arrives, abortable from the callback.
- Response headers and trailers parsed into maps, raw binary bodies in and out, and a choice of HTTP version.
- Built-in support for file downloads.
- JSON encoding/decoding and validation utilities.
- Flexible configuration with additional cURL options.

---
#### Installation
```
composer require iamirnet/curl
```
<details>
 <summary>Click for help with installation</summary>

## Install Composer
If the above step didn't work, install composer and try again.
#### Debian / Ubuntu
```
sudo apt-get install curl php-curl
curl -s http://getcomposer.org/installer | php
php composer.phar install
```
Composer not found? Use this command instead:
```
php composer.phar require "iamirnet/curl"
```

#### Installing on Windows
Download and install composer:
1. https://getcomposer.org/download/
2. Create a folder on your drive like C:\iAmirNet\XT
3. Run command prompt and type `cd C:\iAmirNet\XT`
4. ```composer require iamirnet/curl```
5. Once complete copy the vendor folder into your project.

</details>

#### Getting started
`composer require iamirnet/curl`
```php
require 'vendor/autoload.php';
$service = new iAmirNet\Curl\iCurlService('https://api.example.com', ['Authorization' => 'Bearer token']);
```



---

## Usage
### Creating an iCurlService Instance

```php
$service = new iAmirNet\Curl\iCurlService('https://api.example.com', ['Authorization' => 'Bearer token']);
```

### Sending a GET Request

```php
$response = $service->get('/endpoint', ['param1' => 'value1']);
echo $response;
```

### Sending a POST Request

```php
$data = ['key' => 'value'];
$response = $service->post('/endpoint', $data);
echo $response;
```

### Sending a PUT Request

```php
$data = ['key' => 'newValue'];
$response = $service->put('/endpoint', [], $data);
echo $response;
```

### Sending a DELETE Request

```php
$response = $service->delete('/endpoint');
echo $response;
```

---
### Usage Static

#### Sending a GET Request

```php
$response = iAmirNet\Curl\iCurl::get('https://api.example.com/data', ['key' => 'value'], ['Authorization' => 'Bearer token']);
if ($response['status']) {
    print_r($response['response']);
} else {
    echo "Error: " . $response['message'];
}
```

#### Sending a POST Request

```php
$data = ['name' => 'John Doe', 'email' => 'john@example.com'];
$response = iAmirNet\Curl\iCurl::post('https://api.example.com/users', [], $data, ['Content-Type' => 'application/json']);
if ($response['status']) {
    echo "User created successfully!";
} else {
    echo "Error: " . $response['message'];
}
```

#### Sending a PUT Request

```php
$data = ['name' => 'Jane Doe'];
$response = iAmirNet\Curl\iCurl::put('https://api.example.com/users/1', [], $data, ['Content-Type' => 'application/json']);
if ($response['status']) {
    echo "User updated successfully!";
} else {
    echo "Error: " . $response['message'];
}
```

#### Sending a DELETE Request

```php
$response = iAmirNet\Curl\iCurl::delete('https://api.example.com/users/1', [], [], ['Authorization' => 'Bearer token']);
if ($response['status']) {
    echo "User deleted successfully!";
} else {
    echo "Error: " . $response['message'];
}
```

---

### Advanced Features

#### Streaming a Response Body

`iCurl::stream()` hands the body to a callback while the response is still
open, instead of buffering it. Every chunk is the bytes as they came off the
socket, so a length-prefixed frame or a server-sent event may be split across
two calls; assembling them is the caller's job.

```php
$result = iAmirNet\Curl\iCurl::stream(
    'https://api.example.com',
    '/v1/messages',
    function (string $chunk, array $headers, array $trailers) {
        echo $chunk;
    },
    [],
    ['stream' => true],
    ['Content-Type' => 'application/json'],
    'POST'
);

if (!$result['status']) {
    echo "Stream failed: " . $result['message'];
}
```

The callback receives the chunk, the response headers parsed so far and the
trailers parsed so far. Returning `false` (or any falsy value **other than**
`null`, so a callback that returns nothing simply keeps reading) stops the
transfer; throwing from the callback stops it too and the exception is
rethrown to the caller. The handle is closed cleanly either way.

The result is the usual array, without `response`:

| Key | Meaning |
| --- | --- |
| `status`, `code`, `message` | `true` / `200` when the whole response was read; `aborted` when the callback stopped it; `-100` on a cURL error; `h_<code>` on a non-200 status |
| `chunks` | How many chunks the callback received |
| `aborted` | Whether the callback stopped the transfer |
| `response_headers` | The response headers as a lower-cased map, with the status line under `http_status` |
| `response_trailers` | The trailers that arrived after the body, as a lower-cased map |
| `request_info`, `request_headers`, `options`, `executed_time` | As for any other request |

No gzip decoding and no JSON decoding happen on a stream: the bytes are
handed over as they arrive.

`iCurlService::stream()` and the `i_curl_stream()` helper do the same with the
service's base URL, headers and options.

#### Response Headers and Trailers

Pass `'CURl_I_HEADERS' => true` to any request and the response headers come
back parsed, as a lower-cased map under `response_headers`, with the trailers
in a separate `response_trailers` map. Unlike `CURLOPT_HEADER`, nothing is
prepended to the body, so the caller never splits a blob — and trailers
(`grpc-status` and `grpc-message` of the Connect protocol, for instance) are
only reachable this way.

```php
$result = iAmirNet\Curl\iCurl::request('https://api.example.com', '/v1/items', [], null, [], 'GET', ['CURl_I_HEADERS' => true]);
echo $result['response_headers']['content-type'];
echo $result['response_trailers']['grpc-status'] ?? '';
```

A repeated header keeps its last value, as `headers2Array()` does. On a
redirect chain the map holds the last response. `CURLOPT_HEADER` keeps
behaving exactly as before when `CURl_I_HEADERS` is not given.

#### Raw (Binary) Bodies

Pass `'CURl_I_RAW' => true` and the body is sent exactly as given — no form
encoding, no JSON encoding — and the response is returned byte for byte, with
no gzip handling. A falsy body such as `'0'` or `''` is still sent. This is
what a protobuf payload needs:

```php
$result = iAmirNet\Curl\iCurl::request(
    'https://api.example.com',
    '/service/Method',
    [],
    $protoBytes,
    ['Content-Type' => 'application/proto'],
    'POST',
    ['CURl_I_RAW' => true, 'CURl_I_HEADERS' => true],
    false
);
$bytes = $result['response'];
```

Pass `$is_json = false` as the last argument of `request()` so the bytes are
not run through the JSON decoder.

#### HTTP Version

Pass `'CURl_I_HTTP_VERSION'` to choose the protocol version: `'1.0'`, `'1.1'`,
`'2'`, `'2tls'`, `'2prior'`, or a `CURL_HTTP_VERSION_*` constant. Without it
nothing is set and cURL keeps its own default, so existing requests are
unchanged.

```php
$result = iAmirNet\Curl\iCurl::request('https://api.example.com', '/v1/items', [], null, [], 'GET', ['CURl_I_HTTP_VERSION' => '2']);
```

If the installed cURL was **not built with HTTP/2**, the option is simply not
applied: the name does not exist as a constant on very old builds, and when
`CURL_HTTP_VERSION_2_0` exists but the library lacks the feature, cURL falls
back to HTTP/1.1 for the request. Nothing is thrown and no request fails
because of it. Ask first with `iCurl::supports_http2()`, which reports what
the installed cURL can negotiate.

#### Downloading Files

```php
$response = iAmirNet\Curl\iCurl::download(
    'https://files.example.com',
    '/path/to/file.zip',
    '/local/storage/file.zip',
    [],
    null,
    ['Authorization' => 'Bearer token'],
    'GET'
);

if ($response['status']) {
    echo "File downloaded to: " . $response['storage'];
} else {
    echo "Download failed: " . $response['message'];
}
```

#### Checking Resource Existence

```php
$url = 'https://example.com/resource';
if (iAmirNet\Curl\iCurl::exists($url)) {
    echo "Resource exists!";
} else {
    echo "Resource does not exist.";
}
```

#### Handling JSON

##### Decoding JSON Responses

```php
$jsonString = '{"name":"John", "age":30}';
$decoded = iAmirNet\Curl\iCurl::json_decode($jsonString);
print_r($decoded);
```

##### Validating JSON Strings

```php
$jsonString = '{"name":"John", "age":30}';
if (iAmirNet\Curl\iCurl::is_json($jsonString)) {
    echo "Valid JSON!";
} else {
    echo "Invalid JSON!";
}
```

---
# iCurl Functions

This package provides helper functions for interacting with the iCurl class. These functions make it easy to send HTTP requests (GET, POST, PUT, DELETE) and check if a URL exists.

---

## Functions Overview

### `i_curl`

This function sends an HTTP request to the specified endpoint using the specified method.

```php
i_curl(string $base, string $url, array $params = [], $data = null, array $headers = [], string $method = 'GET', array $options = [])
```

**Parameters:**
- `string $base`: The base URL for the request.
- `string $url`: The specific URL endpoint for the request.
- `array $params`: Optional query parameters to send with the request.
- `$data`: Optional data to send in the request body.
- `array $headers`: Optional headers to include in the request.
- `string $method`: The HTTP method (default is 'GET').
- `array $options`: Additional curl options.

**Returns:**
- The response from the `iCurl::request` function.

---

### `i_curl_get`

This function sends a GET request to the specified endpoint.

```php
i_curl_get(string $base, string $url, array $params = [], array $headers = [], array $options = [])
```

**Parameters:**
- `string $base`: The base URL for the request.
- `string $url`: The specific URL endpoint for the GET request.
- `array $params`: Optional query parameters to send with the GET request.
- `array $headers`: Optional headers to include in the request.
- `array $options`: Additional curl options.

**Returns:**
- The response from the `iCurl::request` function.

---

### `i_curl_post`

This function sends a POST request to the specified endpoint.

```php
i_curl_post(string $base, string $url, $data = null, array $params = [], array $headers = [], array $options = [])
```

**Parameters:**
- `string $base`: The base URL for the request.
- `string $url`: The specific URL endpoint for the POST request.
- `$data`: Data to send in the POST request body.
- `array $params`: Optional query parameters to send with the POST request.
- `array $headers`: Optional headers to include in the request.
- `array $options`: Additional curl options.

**Returns:**
- The response from the `iCurl::request` function.

---

### `i_curl_delete`

This function sends a DELETE request to the specified endpoint.

```php
i_curl_delete(string $base, string $url, $data = null, array $params = [], array $headers = [], array $options = [])
```

**Parameters:**
- `string $base`: The base URL for the request.
- `string $url`: The specific URL endpoint for the DELETE request.
- `$data`: Optional data to send in the DELETE request body.
- `array $params`: Optional query parameters to send with the DELETE request.
- `array $headers`: Optional headers to include in the request.
- `array $options`: Additional curl options.

**Returns:**
- The response from the `iCurl::request` function.

---

### `i_curl_put`

This function sends a PUT request to the specified endpoint.

```php
i_curl_put(string $base, string $url, $data = null, array $params = [], array $headers = [], array $options = [])
```

**Parameters:**
- `string $base`: The base URL for the request.
- `string $url`: The specific URL endpoint for the PUT request.
- `$data`: Data to send in the PUT request body.
- `array $params`: Optional query parameters to send with the PUT request.
- `array $headers`: Optional headers to include in the request.
- `array $options`: Additional curl options.

**Returns:**
- The response from the `iCurl::request` function.

---

### `i_curl_stream`

This function sends a request and reads the response body as it arrives.

```php
i_curl_stream(string $base, string $url, callable $on_chunk, array $params = [], $data = null, array $headers = [], string $method = 'GET', array $options = [])
```

**Parameters:**
- `string $base`: The base URL for the request.
- `string $url`: The specific URL endpoint for the request.
- `callable $on_chunk`: Called with every chunk of the response body.
- `array $params`: Optional query parameters.
- `$data`: Optional data to send in the request body.
- `array $headers`: Optional headers to include in the request.
- `string $method`: The HTTP method (default is 'GET').
- `array $options`: Additional curl options.

**Returns:**
- The response from the `iCurl::stream` function.

---

### `i_curl_dl`

This function downloads a file from the specified URL.

```php
i_curl_dl(string $base, string $url, string $out, array $params = [], $data = null, array $headers = [], string $method = 'GET', array $options = [])
```

**Parameters:**
- `string $base`: The base URL for the request.
- `string $url`: The specific URL endpoint to download the file from.
- `string $out`: The local path to save the downloaded file.
- `array $params`: Optional query parameters to send with the request.
- `$data`: Optional data to send with the request.
- `array $headers`: Optional headers to include in the request.
- `string $method`: The HTTP method for the request (default is 'GET').
- `array $options`: Additional curl options.

**Returns:**
- The response from the `iCurl::download` function.

---

### `i_curl_exists`

This function checks if a URL exists by sending a HEAD request.

```php
i_curl_exists(string $base, string $url = '')
```

**Parameters:**
- `string $base`: The base URL for the request.
- `string $url`: The specific URL to check for existence.

**Returns:**
- `true` if the URL exists, `false` if it does not.

---

## Tests

The package carries no dev dependency, so the checks are a plain script. It
starts a PHP built-in server on a free local port and runs against a real
socket:

```
php tests/run.php
```

---

## License

This project is licensed under the MIT License. See the [LICENSE](LICENSE) file for details.

## Contribution
- Give us a star :star:
- Fork and Clone! Awesome
- Select existing [issues](https://github.com/iamirnet/curl/issues) or create a [new issue](https://github.com/iamirnet/curl/issues/new) and give us a PR with your bugfix or improvement after. We love it ❤️

## Donate
- USDT Or TRX: TW5yoa21PJQe1dy1ErnCxh3kfpwDaivHQZ 😘❤
