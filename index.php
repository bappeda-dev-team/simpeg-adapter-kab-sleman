<?php

declare(strict_types=1);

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
    $value =
        $resource .
        $parameter .
        date('Ymd') .
        'JQ';

    $sha1 = sha1($value);
    $md5  = md5($sha1);

    return strrev($md5);
}


function fetchEsakip(
    string $baseUrl,
    string $resource,
    string $parameter
): array {
    $token = generateToken($resource, $parameter);

    $url = sprintf(
        '%s/%s/%s/%s',
        $baseUrl,
        rawurlencode($resource),
        rawurlencode($parameter),
        $token
    );

    $method = $resource === 'list_pegawai'
        ? 'PUT'
        : 'GET';


    /*
     * ============================================================
     * DEBUG REQUEST
     * ============================================================
     */

    error_log('============================================================');
    error_log('e-SAKIP REQUEST');
    error_log('============================================================');
    error_log('Timestamp : ' . date('c'));
    error_log('Method    : ' . $method);
    error_log('Resource  : ' . $resource);
    error_log('Parameter : ' . $parameter);
    error_log('Token     : ' . $token);
    error_log('Base URL  : ' . $baseUrl);
    error_log('URL       : ' . $url);

    error_log('Server IP : ' . ($_SERVER['SERVER_ADDR'] ?? 'unknown'));
    error_log('Remote IP : ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    error_log('Host      : ' . ($_SERVER['HTTP_HOST'] ?? 'unknown'));
    error_log('UserAgent : ' . ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));


    $ch = curl_init($url);

    if ($ch === false) {
        error_log('e-SAKIP ERROR: curl_init() failed');

        return [
            'error' => 'Failed to initialize cURL',
        ];
    }


    /*
     * ============================================================
     * REQUEST HEADERS
     * ============================================================
     */

    $requestHeaders = [
        'Accept: application/json, text/plain, */*',
        'Accept-Language: id-ID,id;q=0.9,en;q=0.8',
        'Cache-Control: no-cache',
        'Pragma: no-cache',
    ];


    /*
     * ============================================================
     * CURL CONFIG
     * ============================================================
     */

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,

        // Disable redirect sementara untuk debugging.
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXREDIRS => 5,

        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,

        CURLOPT_CUSTOMREQUEST => $method,

        CURLOPT_HTTPHEADER => $requestHeaders,

        CURLOPT_USERAGENT =>
        'e-SAKIP-Adapter/1.0',

        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,

        // Debug cURL verbose output.
        CURLOPT_VERBOSE => true,
    ]);


    /*
     * ============================================================
     * EXECUTE
     * ============================================================
     */

    $verboseStream = fopen('php://temp', 'w+');

    if ($verboseStream !== false) {
        curl_setopt($ch, CURLOPT_STDERR, $verboseStream);
    }

    $startTime = microtime(true);

    $response = curl_exec($ch);

    $duration = microtime(true) - $startTime;


    /*
     * ============================================================
     * CURL DEBUG
     * ============================================================
     */

    if ($verboseStream !== false) {
        rewind($verboseStream);

        $verboseLog = stream_get_contents($verboseStream);

        error_log(
            "e-SAKIP CURL VERBOSE:\n" .
                ($verboseLog !== false ? $verboseLog : '')
        );

        fclose($verboseStream);
    }


    /*
     * ============================================================
     * CURL ERROR
     * ============================================================
     */

    if ($response === false) {
        $error = curl_error($ch);
        $errno = curl_errno($ch);

        error_log('============================================================');
        error_log('e-SAKIP CURL ERROR');
        error_log('============================================================');
        error_log('cURL errno : ' . $errno);
        error_log('cURL error : ' . $error);
        error_log('Duration   : ' . $duration . ' seconds');

        return [
            'error' => 'Failed to connect to e-SAKIP',
            'curl_errno' => $errno,
            'message' => $error,
        ];
    }


    /*
     * ============================================================
     * RESPONSE INFO
     * ============================================================
     */

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $primaryIp = curl_getinfo($ch, CURLINFO_PRIMARY_IP);
    $localIp = curl_getinfo($ch, CURLINFO_LOCAL_IP);
    $localPort = curl_getinfo($ch, CURLINFO_LOCAL_PORT);
    $remotePort = curl_getinfo($ch, CURLINFO_PRIMARY_PORT);
    $totalTime = curl_getinfo($ch, CURLINFO_TOTAL_TIME);
    $redirectCount = curl_getinfo($ch, CURLINFO_REDIRECT_COUNT);
    $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);


    /*
     * ============================================================
     * RESPONSE DEBUG
     * ============================================================
     */

    error_log('============================================================');
    error_log('e-SAKIP RESPONSE');
    error_log('============================================================');
    error_log('HTTP Status    : ' . $httpCode);
    error_log('Content-Type   : ' . ($contentType ?? 'unknown'));
    error_log('Effective URL  : ' . ($effectiveUrl ?? 'unknown'));
    error_log('Primary IP     : ' . ($primaryIp ?? 'unknown'));
    error_log('Remote Port    : ' . ($remotePort ?? 'unknown'));
    error_log('Local IP       : ' . ($localIp ?? 'unknown'));
    error_log('Local Port     : ' . ($localPort ?? 'unknown'));
    error_log('Total Time     : ' . $totalTime);
    error_log('Redirect Count : ' . $redirectCount);
    error_log('Redirect URL   : ' . ($redirectUrl ?? 'none'));

    error_log('------------------------------------------------------------');
    error_log('e-SAKIP RESPONSE BODY');
    error_log('------------------------------------------------------------');

    error_log($response);

    error_log('============================================================');


    /*
     * ============================================================
     * HTTP ERROR
     * ============================================================
     */

    if ($httpCode >= 400) {
        return [
            'error' => 'Upstream request failed',

            'upstream_status' => $httpCode,

            'content_type' => $contentType,

            'effective_url' => $effectiveUrl,

            'primary_ip' => $primaryIp,

            'local_ip' => $localIp,

            'redirect_url' => $redirectUrl,

            'response' => $response,
        ];
    }


    /*
     * ============================================================
     * EMPTY RESPONSE
     * ============================================================
     */

    if (trim($response) === '') {
        return [
            'error' => 'Empty response from e-SAKIP',
            'upstream_status' => $httpCode,
            'content_type' => $contentType,
        ];
    }


    /*
     * ============================================================
     * DETECT HTML
     * ============================================================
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
            'effective_url' => $effectiveUrl,
            'primary_ip' => $primaryIp,
            'response' => $response,
        ];
    }


    /*
     * ============================================================
     * PARSE JSON
     * ============================================================
     */

    try {
        return json_decode(
            $response,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    } catch (JsonException $e) {

        error_log('============================================================');
        error_log('e-SAKIP JSON ERROR');
        error_log('============================================================');
        error_log('JSON error: ' . $e->getMessage());
        error_log('Response  : ' . $response);
        error_log('============================================================');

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
 * ================================================================
 * ROUTING
 * ================================================================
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
 * ================================================================
 * METHOD
 * ================================================================
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');

    jsonResponse([
        'error' => 'Method Not Allowed',
    ], 405);
}


/*
 * ================================================================
 * HEALTH
 * ================================================================
 */

if ($path === '/health') {
    jsonResponse([
        'status' => 'UP',
    ]);
}


/*
 * ================================================================
 * ROUTE VALIDATION
 * ================================================================
 */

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


$baseUrl = $simpegBaseUrl;
$resource = $segments[1];
$parameter = $segments[2];


/*
 * ================================================================
 * FETCH
 * ================================================================
 */

try {

    $result = fetchEsakip(
        $baseUrl,
        $resource,
        $parameter
    );


    /*
     * Upstream error
     */
    if (
        is_array($result) &&
        isset($result['error']) &&
        isset($result['upstream_status'])
    ) {
        jsonResponse(
            $result,
            502
        );
    }


    /*
     * Internal adapter error
     */
    if (
        is_array($result) &&
        isset($result['error']) &&
        !isset($result['upstream_status'])
    ) {
        jsonResponse(
            $result,
            500
        );
    }


    /*
     * Success
     */
    jsonResponse($result);
} catch (Throwable $e) {

    error_log('============================================================');
    error_log('e-SAKIP INTERNAL ERROR');
    error_log('============================================================');
    error_log('Exception: ' . $e::class);
    error_log('Message  : ' . $e->getMessage());
    error_log('File     : ' . $e->getFile());
    error_log('Line     : ' . $e->getLine());
    error_log('Trace    : ' . $e->getTraceAsString());
    error_log('============================================================');

    jsonResponse([
        'error' => 'Internal Server Error',
        'message' => $e->getMessage(),
    ], 500);
}
