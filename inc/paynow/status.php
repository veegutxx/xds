<?php
/**
 * XDS Zimbabwe — Paynow Order Status & Throttled Poll Endpoint
 * Module: inc/paynow/status.php
 * Method: GET
 * Auth  : Requires valid `?token={receipt_token}`, matching logged-in `portal_user_id`, or admin session
 */

declare(strict_types=1);

require_once __DIR__ . '/Service.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    xds_json_response(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

$orderRef = trim((string)($_GET['ref'] ?? ''));
$token    = trim((string)($_GET['token'] ?? ''));

if ($orderRef === '') {
    xds_json_response(['ok' => false, 'message' => 'Order reference is required.'], 400);
}

$pdo = xds_db();
if ($pdo === null) {
    xds_json_response(['ok' => false, 'message' => 'Billing database is currently unavailable.'], 503);
}

try {
    $ordStmt = $pdo->prepare('SELECT * FROM `service_orders` WHERE `order_reference` = :ref LIMIT 1');
    $ordStmt->execute([':ref' => $orderRef]);
    $order = $ordStmt->fetch();
} catch (Throwable $e) {
    error_log('[XDS Paynow Status] Lookup failed: ' . $e->getMessage());
    xds_json_response(['ok' => false, 'message' => 'Could not load order status.'], 500);
}

if (!is_array($order)) {
    xds_json_response(['ok' => false, 'message' => 'Order not found.'], 404);
}

// Authorize access: matching receipt_token, owning subscriber, or CMS admin
$currentUser = xds_current_user();
$authorized  = false;
if ($token !== '' && !empty($order['receipt_token']) && hash_equals((string)$order['receipt_token'], $token)) {
    $authorized = true;
} elseif ($currentUser !== null && !empty($order['portal_user_id']) && (int)$currentUser['id'] === (int)$order['portal_user_id']) {
    $authorized = true;
} elseif (xds_is_admin()) {
    $authorized = true;
}

if (!$authorized) {
    xds_json_response(['ok' => false, 'message' => 'Unauthorized receipt access.'], 403);
}

$txStmt = $pdo->prepare('SELECT * FROM `paynow_transactions` WHERE `order_id` = :oid ORDER BY `id` DESC LIMIT 1');
$txStmt->execute([':oid' => (int)$order['id']]);
$tx = $txStmt->fetch() ?: null;

// Throttled server-side poll_url sync when order is still pending (handles delayed/local webhooks)
if (
    is_array($tx) &&
    (string)$order['status'] === 'pending' &&
    !empty($tx['poll_url']) &&
    XdsPaynowClient::isValidPollUrl((string)$tx['poll_url']) &&
    !xds_paynow_is_terminal_failure((string)$tx['status'])
) {
    $lastPolled = !empty($tx['last_polled_at']) ? strtotime((string)$tx['last_polled_at']) : 0;
    $forcePoll  = xds_is_admin() && !empty($_GET['force']);
    if ($forcePoll || (time() - $lastPolled) >= 4) {
        $gwConfig = xds_get_paynow_config((string)$tx['currency'], false);
        if ($gwConfig !== null && !empty($gwConfig['integration_key'])) {
            $client  = new XdsPaynowClient((string)$gwConfig['integration_id'], (string)$gwConfig['integration_key']);
            $pollRes = $client->pollStatus((string)$tx['poll_url']);
            if ($pollRes['ok']) {
                xds_paynow_finalize_from_poll($pdo, (int)$tx['id'], $pollRes, 'Paynow Poll Sync');

                // Reload updated rows
                $ordStmt->execute([':ref' => $orderRef]);
                $order = $ordStmt->fetch() ?: $order;
                $txStmt->execute([':oid' => (int)$order['id']]);
                $tx = $txStmt->fetch() ?: $tx;
            } else {
                // Record poll attempt timestamp to avoid hammering gateway on transient errors
                $pdo->prepare('UPDATE `paynow_transactions` SET `last_polled_at` = CURRENT_TIMESTAMP WHERE `id` = :id')
                    ->execute([':id' => (int)$tx['id']]);
            }
        }
    }
}

$items = xds_decode_json($order['items_snapshot_json'] ?? null, []);
$sanitizedItems = array_map(static function (array $it): array {
    return [
        'service_code' => (string)($it['service_code'] ?? ''),
        'title'        => (string)($it['title'] ?? 'Bureau Service'),
        'quantity'     => (int)($it['quantity'] ?? 1),
        'unit_price'   => (string)($it['unit_price'] ?? '0.00'),
        'line_total'   => (string)($it['line_total'] ?? '0.00'),
    ];
}, $items);

$txStatus = is_array($tx) ? (string)$tx['status'] : 'Pending';
$isPending = (string)$order['status'] === 'pending' && !xds_paynow_is_terminal_failure($txStatus);

xds_json_response([
    'ok'               => true,
    'order_reference'  => (string)$order['order_reference'],
    'status'           => (string)$order['status'],
    'tx_status'        => $txStatus,
    'is_pending'       => $isPending,
    'is_paid'          => in_array((string)$order['status'], ['paid', 'fulfilled'], true),
    'is_failed'        => xds_paynow_is_terminal_failure($txStatus) || (string)$order['status'] === 'cancelled',
    'paynow_reference' => is_array($tx) ? ($tx['paynow_reference'] ?: null) : null,
    'channel'          => is_array($tx) ? (string)$tx['channel'] : 'web',
    'currency'         => (string)$order['currency'],
    'total_amount'     => number_format((float)$order['total_amount'], 2, '.', ''),
    'paid_at'          => $order['paid_at'] ?? null,
    'created_at'       => $order['created_at'] ?? null,
    'items'            => $sanitizedItems,
    'instructions'     => ($isPending && is_array($tx)) ? ($tx['instructions'] ?: null) : null,
    'innbucks_code'    => ($isPending && is_array($tx)) ? ($tx['innbucks_code'] ?: null) : null,
    'innbucks_expiry'  => ($isPending && is_array($tx)) ? ($tx['innbucks_expiry'] ?: null) : null,
    'browser_url'      => ($isPending && is_array($tx) && (string)$tx['channel'] === 'web') ? ($tx['browser_url'] ?: null) : null,
]);
