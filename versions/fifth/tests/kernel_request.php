<?php
declare(strict_types=1);

// CLI transport for smoke tests on machines without a listening socket.
// Capture the application's response headers, which CLI SAPI otherwise discards.
namespace STS\Http;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

function header(string $line): void
{
    [$name, $value] = explode(':', $line, 2);
    $GLOBALS['responseHeaders'][strtolower($name)] = trim($value);
}

$request = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$_SERVER['REQUEST_METHOD'] = $request['method'];
$_SERVER['REQUEST_URI'] = $request['path'];
$_SERVER['HTTP_HOST'] = 'sts.test';
parse_str(parse_url($request['path'], PHP_URL_QUERY) ?? '', $_GET);
$_POST = $request['data'] ?? [];
if (!empty($request['session'])) {
    session_id($request['session']);
}
$responseHeaders = [];
http_response_code(200);
ob_start();
require dirname(__DIR__) . '/public/index.php';
$body = ob_get_clean();
echo json_encode(['status' => http_response_code(), 'headers' => $responseHeaders,
    'session' => session_id(), 'body' => $body], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
