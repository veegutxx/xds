<?php
/**
 * XDS Zimbabwe — Paynow Checkout Initiation Endpoint
 * Module: inc/paynow/initiate.php
 * Method: POST (CSRF-protected)
 */

declare(strict_types=1);

require_once __DIR__ . '/Service.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    xds_json_response(['ok' => false, 'message' => 'Method not allowed. Use POST.'], 405);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $raw   = file_get_contents('php://input');
    $input = json_decode($raw ?: '{}', true);
    if (!is_array($input)) {
        $input = [];
    }
} else {
    $input = $_POST;
}

// Honeypot check for public requests
if (!empty($input['website_url'])) {
    xds_json_response(['ok' => false, 'message' => 'Invalid checkout submission.'], 400);
}

$csrfToken = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
if (!xds_verify_csrf(is_string($csrfToken) ? $csrfToken : null)) {
    xds_json_response([
        'ok'      => false,
        'message' => 'Your security session expired. Please refresh the page and try again.',
    ], 403);
}

$pdo = xds_db();
if ($pdo === null) {
    xds_json_response([
        'ok'      => false,
        'message' => 'Online payments are temporarily unavailable while our billing database is offline. Please call +263 242 779 344.',
    ], 503);
}

$user   = xds_current_user();
$result = xds_paynow_create_order_and_initiate($pdo, $input, $user);
$status = (int)($result['status'] ?? ($result['ok'] ? 201 : 400));
unset($result['status']);

xds_json_response($result, $status);
