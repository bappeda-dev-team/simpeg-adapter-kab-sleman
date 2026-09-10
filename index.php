<?php

declare(strict_types=1);

// set timezone
date_default_timezone_set(
    getenv('TZ') ?: 'Asia/Jakarta'
);

header('Content-Type: application/json; charset=utf-8');

$simpegBaseUrl = getenv('SIMPEG_BASE_URL');

if ($simpegBaseUrl === false || trim($simpegBaseUrl) === '') {
    throw new RuntimeException(
        'SIMPEG_BASE_URL environment variable is not configured'
    );
}

$simpegBaseUrl = rtrim($simpegBaseUrl, '/');


function jsonResponse(mixed $data, int $status = 200): never
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_PRETTY_PRINT |
            JSON_THROW_ON_ERROR
    );

    exit;
}


function generateToken(string $resource, string $parameter): string
{
    $date = date('Ymd');

    $value =
        $resource .
        $parameter .
        $date .
        'JQ';

    error_log(
        sprintf(
            'Generating token: resource=%s parameter=%s date=%s timezone=%s',
            $resource,
            $parameter,
            $date,
            date_default_timezone_get()
        )
    );

    $sha1 = sha1($value);
    $md5  = md5($sha1);

    return strrev($md5);
}


function fetchEsakip(string $base_url, string $resource, string $parameter): mixed
{
    $token = generateToken($resource, $parameter);

    $url = sprintf(
        '%s/%s/%s/%s',
        $base_url,
        rawurlencode($resource),
        rawurlencode($parameter),
        $token
    );

    error_log(
        sprintf(
            'e-SAKIP request: resource=%s parameter=%s',
            $resource,
            $parameter
        )
    );

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,

        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,

        CURLOPT_HTTPGET => true,

        CURLOPT_HTTPHEADER => [
            'Accept: application/json, text/plain, */*',
        ],

        CURLOPT_USERAGENT =>
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) ' .
            'AppleWebKit/537.36 (KHTML, like Gecko) ' .
            'Chrome/139.0.0.0 Safari/537.36',

        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        // SPECIAL REQUIREMENT
        CURLOPT_CUSTOMREQUEST => $resource == 'list_pegawai' ? 'PUT' : 'GET',
    ]);

    $response = curl_exec($ch);

    if ($response === false) {
        $error = curl_error($ch);

        return [
            'error' => 'Failed to connect to e-SAKIP',
            'message' => $error,
        ];
    }

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

    error_log("e-SAKIP HTTP status: {$httpCode}");
    error_log("e-SAKIP Content-Type: {$contentType}");

    /**
     * Jangan gunakan curl_close().
     * PHP 8.5 sudah deprecated karena tidak diperlukan.
     */

    /**
     * Pastikan upstream bukan HTML/Cloudflare.
     */
    if (
        stripos($response, '<html') !== false ||
        stripos($response, '<!doctype html') !== false ||
        stripos($response, 'Just a moment') !== false ||
        stripos($response, 'Enable JavaScript and cookies to continue') !== false
    ) {
        return [
            'error' => 'Upstream returned HTML instead of JSON',
            'upstream_status' => $httpCode,
            'content_type' => $contentType,
        ];
    }

    /**
     * Parse upstream JSON.
     */
    try {
        return json_decode(
            $response,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    } catch (JsonException $e) {
        return [
            'error' => 'Invalid JSON response from e-SAKIP',
            'upstream_status' => $httpCode,
            'content_type' => $contentType,
            'message' => $e->getMessage(),
            'raw_response' => $response,
        ];
    }
}


/*
 * Routing
 *
 * GET /api-simpeg/{resource}/{parameter}
 */

$path = parse_url(
    $_SERVER['REQUEST_URI'] ?? '/',
    PHP_URL_PATH
);

$segments = array_values(
    array_filter(
        explode('/', trim($path, '/')),
        fn($segment) => $segment !== ''
    )
);


/*
 * Method
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');

    jsonResponse([
        'error' => 'Method Not Allowed',
    ], 405);
}


/*
 * Route
 */
if ($path === '/health') {
    jsonResponse([
        'status' => 'UP',
    ]);
}

if (
    count($segments) !== 3 ||
    $segments[0] !== 'api-simpeg'
) {
    jsonResponse([
        'error' => 'Not Found',
        'usage' => '/api-simpeg/{resource}/{parameter}',
        'example' => '/api-simpeg/master_opd/1',
    ], 404);
}


$base_url = $simpegBaseUrl;
$resource = $segments[1];
$parameter = $segments[2];


/*
 * Fetch
 */

try {
    $result = fetchEsakip(
        $base_url,
        $resource,
        $parameter
    );

    jsonResponse($result);
} catch (Throwable $e) {

    jsonResponse([
        'error' => 'Internal Server Error',
        'message' => $e->getMessage(),
    ], 500);
}
