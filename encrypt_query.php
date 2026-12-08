<?php
declare(strict_types=1);
require __DIR__ . '/app.php';
require_auth();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['error' => 'Use POST to protect query values.']);
    exit;
}
try {
    echo json_encode(['url' => app_query_url($_POST)], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    http_response_code(400);
    echo json_encode(['error' => 'The search or filter values could not be encoded.']);
}
