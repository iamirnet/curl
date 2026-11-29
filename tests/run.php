<?php
/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Copyright (c) 2024. Powered by iamir.net
 *
 * Checks for the streaming reads, the parsed headers and trailers, the raw
 * bodies and the HTTP version option. The repository carries no dev
 * dependency, so this is a plain script:
 *
 *     php tests/run.php
 *
 * The same file is the router of the built-in server it starts, so the
 * checks run against a real socket.
 */

if (PHP_SAPI === 'cli-server') {
    @ini_set('zlib.output_compression', '0');
    @ini_set('output_buffering', '0');
    @ini_set('implicit_flush', '1');
    while (ob_get_level()) ob_end_clean();
    ob_implicit_flush(true);

    switch (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
        case '/chunks':
            header('Content-Type: text/plain');
            header('X-Chunked-Demo: yes');
            echo str_pad('one', 1024, '.');
            flush();
            usleep(400000);
            echo str_pad('two', 1024, '.');
            flush();
            usleep(400000);
            break;
        case '/echo':
            header('Content-Type: application/octet-stream');
            echo file_get_contents('php://input');
            break;
        default:
            header('Content-Type: text/plain');
            echo 'ok';
            break;
    }
    return;
}

require __DIR__ . '/../src/iCurl.php';
require __DIR__ . '/../src/helpers.php';

use iAmirNet\Curl\iCurl;

$failed = 0;
$checks = 0;

function check(string $name, bool $ok, string $detail = '')
{
    global $failed, $checks;
    $checks++;
    if (!$ok) $failed++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . ($detail !== '' ? " [{$detail}]" : '') . PHP_EOL;
}

$port = 8731;
$socket = @stream_socket_server("tcp://127.0.0.1:{$port}", $errno, $error);
while ($socket === false && $port < 8760) {
    $socket = @stream_socket_server("tcp://127.0.0.1:" . ++$port, $errno, $error);
}
if ($socket === false) {
    fwrite(STDERR, "No free port for the test server." . PHP_EOL);
    exit(1);
}
fclose($socket);

$base = "http://127.0.0.1:{$port}";
$descriptors = [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']];
$server = proc_open(
    PHP_BINARY . " -S 127.0.0.1:{$port} " . escapeshellarg(__FILE__),
    $descriptors,
    $pipes
);
if (!is_resource($server)) {
    fwrite(STDERR, "Unable to start the test server." . PHP_EOL);
    exit(1);
}
register_shutdown_function(function () use ($server, $pipes) {
    foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
    proc_terminate($server);
    proc_close($server);
});

for ($try = 0; $try < 50; $try++) {
    $probe = @fsockopen('127.0.0.1', $port, $errno, $error, 0.2);
    if ($probe) { fclose($probe); break; }
    usleep(100000);
}

echo "iCurl checks against {$base}" . PHP_EOL;

/* The body arrives while the response is still open. */
$seen = [];
$result = iCurl::stream($base, '/chunks', function ($chunk) use (&$seen) {
    $seen[] = [microtime(true), strlen($chunk)];
});
$finished = microtime(true);
check('stream: the transfer succeeded', ($result['status'] ?? false) === true, (string)($result['message'] ?? ''));
check('stream: the callback was called more than once', count($seen) > 1, 'chunks=' . count($seen));
check('stream: the first chunk arrived before the end', $seen && ($finished - $seen[0][0]) > 0.3,
    'lead=' . ($seen ? round($finished - $seen[0][0], 3) . 's' : 'n/a'));
check('stream: the chunk count is reported', ($result['chunks'] ?? 0) === count($seen), 'reported=' . ($result['chunks'] ?? 0));
check('stream: the response headers are a map', ($result['response_headers']['x-chunked-demo'] ?? null) === 'yes');
check('stream: the status line is kept', str_contains($result['response_headers']['http_status'] ?? '', '200'));

/* A falsy return stops the transfer. */
$count = 0;
$result = iCurl::stream($base, '/chunks', function ($chunk) use (&$count) {
    $count++;
    return false;
});
check('abort: the callback stopped the transfer', ($result['aborted'] ?? false) === true && ($result['status'] ?? true) === false);
check('abort: no chunk came after the stop', $count === 1, 'chunks=' . $count);

/* So does throwing from the callback. */
$thrown = null;
try {
    iCurl::stream($base, '/chunks', function ($chunk) {
        throw new \RuntimeException('stop here');
    });
} catch (\Throwable $exception) {
    $thrown = $exception;
}
check('abort: the callback exception reached the caller', $thrown instanceof \RuntimeException && $thrown->getMessage() === 'stop here');

/* A callback that returns nothing keeps reading. */
$count = 0;
$result = iCurl::stream($base, '/chunks', function ($chunk) use (&$count) { $count++; });
check('stream: returning nothing is not an abort', ($result['aborted'] ?? true) === false && $count > 1, 'chunks=' . $count);

/* Headers as a map on an ordinary request, body untouched. */
$result = iCurl::request($base, '/', [], null, [], 'GET', ['CURl_I_HEADERS' => true], false);
check('headers: the map is parsed without CURLOPT_HEADER', str_contains($result['response_headers']['content-type'] ?? '', 'text/plain'), json_encode($result['response_headers'] ?? []));
check('headers: the body carries no header blob', ($result['response'] ?? null) === 'ok', (string)($result['response'] ?? ''));
check('headers: the trailers are a separate map', is_array($result['response_trailers'] ?? null));

/* Raw bodies out and back, byte for byte. */
$binary = "\x00\x01\x02proto\xff\x00";
$result = iCurl::request($base, '/echo', [], $binary, ['Content-Type' => 'application/proto'], 'POST', ['CURl_I_RAW' => true], false);
check('raw: the body came back untouched', ($result['response'] ?? null) === $binary, bin2hex((string)($result['response'] ?? '')));
$result = iCurl::request($base, '/echo', [], '0', ['Content-Type' => 'application/proto'], 'POST', ['CURl_I_RAW' => true], false);
check('raw: a falsy body is still sent', ($result['response'] ?? null) === '0');

/* Trailers, parsed off the wire format the Connect protocol uses. */
$headers = $trailers = [];
$collector = iCurl::header_collector($headers, $trailers);
foreach (["HTTP/1.1 200 OK\r\n", "Content-Type: application/connect+proto\r\n", "\r\n", "grpc-status: 3\r\n", "grpc-message: bad request\r\n", "\r\n"] as $line)
    $collector(null, $line);
check('trailers: headers and trailers are separate',
    ($headers['content-type'] ?? null) === 'application/connect+proto' && !isset($headers['grpc-status'])
    && ($trailers['grpc-status'] ?? null) === '3' && ($trailers['grpc-message'] ?? null) === 'bad request');

/* The HTTP version option. */
check('http: version names resolve', iCurl::http_version('1.1') === CURL_HTTP_VERSION_1_1 && iCurl::http_version('junk') === false);
check('http: HTTP/2 support is reported', is_bool(iCurl::supports_http2()), iCurl::supports_http2() ? 'available' : 'not built in');
if (iCurl::supports_http2()) {
    $result = iCurl::request($base, '/', [], null, [], 'GET', ['CURl_I_HTTP_VERSION' => '2'], false);
    check('http: an HTTP/2 request still works against an HTTP/1.1 server', ($result['status'] ?? false) === true, (string)($result['message'] ?? ''));
}

/* Nothing of the old behaviour moved. */
$result = iCurl::request($base, '/', [], null, [], 'GET', [CURLOPT_HEADER => true], false);
check('compatibility: CURLOPT_HEADER still returns the old blob parsing',
    ($result['response'] ?? null) === 'ok' && str_contains($result['response_headers']['http_status'] ?? '', '200')
    && !isset($result['response_trailers']));

echo PHP_EOL . ($failed ? "{$failed} of {$checks} checks failed" : "all {$checks} checks passed") . PHP_EOL;
exit($failed ? 1 : 0);
