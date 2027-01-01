<?php
/**
 * POINT D'ENTRÉE HTTP STATELESS : API REST v1 Partoches
 * Zéro session_start(), zéro cookie PHPSESSID (ADR-12, RG-52).
 */

define('PARTOCHES_API_STATELESS', true);

require_once dirname(__DIR__, 2) . '/autoload.php';
require_once dirname(__DIR__, 2) . '/php/lib/configMysql.php';
require_once dirname(__DIR__, 2) . '/php/api/ApiV1Controller.php';

global $mysqli;
$db = $mysqli ?? ($_SESSION['mysql'] ?? null);
if (!($db instanceof mysqli)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Connexion MySQL indisponible.']);
    exit;
}

// Résolution de la route (support réécriture .htaccess et fallback ?route=...)
if (isset($_GET['route']) && trim((string)$_GET['route']) !== '') {
    $route = (string)$_GET['route'];
} else {
    $requestPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');
    if (preg_match('#^/api/v1/index\.php(/.*)?$#', $requestPath, $matches)) {
        $route = $matches[1] ?? '/';
    } elseif (preg_match('#^/api/v1(/.*)?$#', $requestPath, $matches)) {
        $route = $matches[1] ?? '/';
    } else {
        $route = $requestPath;
    }
}

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
$rawBody = file_get_contents('php://input');
$headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];

$controller = new ApiV1Controller($db);
$response = $controller->handleRequest($method, $route, $_GET, $rawBody === false ? null : $rawBody, $_FILES, $_SERVER, $headers);

http_response_code((int)$response['status']);
foreach (($response['headers'] ?? []) as $headerName => $headerValue) {
    header($headerName . ': ' . $headerValue);
}

if (!empty($response['file']) && is_array($response['file'])) {
    $file = $response['file'];
    header('Content-Type: ' . $file['mime']);
    header('Content-Disposition: inline; filename="' . str_replace('"', '', basename((string)$file['filename'])) . '"');
    header('Content-Length: ' . (int)$file['size']);
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    readfile((string)$file['path']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
echo json_encode($response['body'] ?? ['success' => false], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
