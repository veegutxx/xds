<?php
/**
 * XDS Zimbabwe — Paynow Server-to-Server Result Webhook (resulturl)
 * Module: inc/paynow/webhook.php
 * Method: POST (No CSRF — authenticated via SHA-512 hash + server-to-server pollurl check)
 */

declare(strict_types=1);

require_once __DIR__ . '/Service.php';

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo 'Method Not Allowed';
    exit;
}

$payload = $_POST;
if (empty($payload)) {
    $raw = file_get_contents('php://input') ?: '';
    $payload = XdsPaynowClient::parseResponseBody($raw);
}

$txReference = trim((string)($payload['reference'] ?? ''));
if ($txReference === '' || empty($payload['hash'])) {
    http_response_code(400);
    echo 'Invalid Paynow payload';
    exit;
}

$pdo = xds_db();
if ($pdo === null) {
    error_log('[XDS Paynow Webhook] Database offline during callback for ' . $txReference);
    http_response_code(503);
    echo 'Service Unavailable';
    exit;
}

try {
    $stmt = $pdo->prepare('SELECT * FROM `paynow_transactions` WHERE `tx_reference` = :ref LIMIT 1');
    $stmt->execute([':ref' => $txReference]);
    $tx = $stmt->fetch();
} catch (Throwable $e) {
    error_log('[XDS Paynow Webhook] DB lookup error: ' . $e->getMessage());
    http_response_code(500);
    echo 'Database Error';
    exit;
}

if (!is_array($tx)) {
    error_log('[XDS Paynow Webhook] Unknown transaction reference: ' . $txReference);
    http_response_code(404);
    echo 'Unknown Reference';
    exit;
}

// Resolve integration key strictly from the transaction's stored currency (USD or ZiG)
$gwConfig = xds_get_paynow_config((string)$tx['currency'], false);
if ($gwConfig === null || empty($gwConfig['integration_key'])) {
    error_log('[XDS Paynow Webhook] Missing integration key for currency ' . $tx['currency']);
    http_response_code(500);
    echo 'Gateway Misconfigured';
    exit;
}

if (!XdsPaynowClient::verifyHash($payload, (string)$gwConfig['integration_key'])) {
    error_log('[XDS Paynow Webhook] Invalid SHA-512 hash for ' . $txReference);
    http_response_code(403);
    echo 'Invalid Hash';
    exit;
}

// Always verify authoritative status directly against Paynow pollurl server-to-server
$pollUrl = trim((string)($tx['poll_url'] ?? ''));
if ($pollUrl === '' && !empty($payload['pollurl']) && XdsPaynowClient::isValidPollUrl((string)$payload['pollurl'])) {
    $pollUrl = trim((string)$payload['pollurl']);
}

if ($pollUrl === '' || !XdsPaynowClient::isValidPollUrl($pollUrl)) {
    error_log('[XDS Paynow Webhook] Missing or untrusted poll_url for ' . $txReference);
    http_response_code(400);
    echo 'Invalid Poll URL';
    exit;
}

$client  = new XdsPaynowClient((string)$gwConfig['integration_id'], (string)$gwConfig['integration_key']);
$pollRes = $client->pollStatus($pollUrl);

if (!$pollRes['ok']) {
    error_log('[XDS Paynow Webhook] pollStatus failed for ' . $txReference . ': ' . ($pollRes['error'] ?? 'unknown'));
    http_response_code(502);
    echo 'Poll Verification Failed';
    exit;
}

$final = xds_paynow_finalize_from_poll($pdo, (int)$tx['id'], $pollRes, 'Paynow Webhook', $payload);
if (!$final['ok']) {
    http_response_code(500);
    echo 'Finalize Failed';
    exit;
}

http_response_code(200);
echo 'OK';
exit;
