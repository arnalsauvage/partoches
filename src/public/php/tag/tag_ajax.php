<?php
/**
 * ENDPOINT AJAX : tag_ajax.php
 * Retourne exclusivement du JSON UTF-8 (US-096).
 */

ob_start();
require_once file_exists(dirname(__DIR__, 3) . '/autoload.php')
    ? dirname(__DIR__, 3) . '/autoload.php'
    : dirname(__DIR__, 2) . '/autoload.php';
require_once __DIR__ . '/TagRepository.php';
require_once __DIR__ . '/TagService.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$params = ($method === 'POST') ? $_POST : $_GET;

$response = TagService::handleAjaxRequest($params, $method);

if (ob_get_length() !== false) {
    ob_clean();
}
http_response_code($response['status']);
header('Content-Type: application/json; charset=UTF-8');
echo json_encode($response['payload'], JSON_UNESCAPED_UNICODE);
exit;
