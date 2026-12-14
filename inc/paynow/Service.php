<?php
/**
 * XDS Zimbabwe — Paynow Order Creation, Idempotent Payment Finalization & Inquiry Bridge
 * Module: inc/paynow/Service.php
 *
 * Key invariants:
 *   - Prices are ALWAYS resolved server-side from `billable_services` (never trusted from client).
 *   - Linked `contact_inquiries` rows are created ONLY upon confirmed payment (keeps CMS inbox free of unpaid noise).
 *   - Payment finalization uses row locking (`SELECT ... FOR UPDATE`) and is strictly idempotent.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/index.php';
require_once __DIR__ . '/PaynowClient.php';

function xds_paynow_is_settled_status(string $status): bool
{
    $norm = strtolower(trim($status));
    return in_array($norm, ['paid', 'awaiting delivery', 'delivered'], true);
}

function xds_paynow_is_terminal_failure(string $status): bool
{
    $norm = strtolower(trim($status));
    return in_array($norm, ['cancelled', 'failed', 'disputed', 'refunded'], true);
}

function xds_paynow_need_category_for_items(array $items): string
{
    $firstCat = (string)($items[0]['category'] ?? 'credit');
    return match ($firstCat) {
        'commercial'   => 'Commercial Reports & Collections Tracing',
        'agricultural' => 'Agricultural Services & Agro Credit Scoring',
        'bundle'       => 'Credit Information Services / Bureau Subscription',
        default        => 'Request My Personal Credit Report',
    };
}

/**
 * Validates selected billable services, creates `service_orders` + `paynow_transactions`,
 * calls Paynow (Web or Express), and stores gateway response metadata.
 */
function xds_paynow_create_order_and_initiate(PDO $db, array $input, ?array $user = null): array
{
    $currency = xds_normalize_currency((string)($input['currency'] ?? 'USD'));
    if ($currency === null) {
        return ['ok' => false, 'status' => 422, 'message' => 'Please select a valid currency (USD or ZiG).'];
    }

    $gwConfig = xds_get_paynow_config($currency, true);
    if ($gwConfig === null) {
        return [
            'ok'      => false,
            'status'  => 503,
            'message' => "Online {$currency} payments are currently unavailable. Please choose another currency or contact XDS Harare.",
        ];
    }

    $channel = strtolower(trim((string)($input['channel'] ?? 'web')));
    if (!in_array($channel, ['web', 'ecocash', 'onemoney', 'innbucks'], true)) {
        return ['ok' => false, 'status' => 422, 'message' => 'Unsupported payment channel selected.'];
    }

    $sourcePage = preg_replace('/[^a-z0-9_-]/i', '', (string)($input['source_page'] ?? 'credit-information')) ?: 'credit-information';

    // Customer identity: prefer logged-in subscriber details when authenticated
    if ($user !== null) {
        $customerName  = trim((string)($input['customer_name'] ?? $user['full_name'] ?? ''));
        $customerEmail = strtolower(trim((string)($input['customer_email'] ?? $user['email'] ?? '')));
        $organization  = trim((string)($input['organization'] ?? $user['organization'] ?? ''));
        $portalUserId  = (int)$user['id'];
    } else {
        $customerName  = trim((string)($input['customer_name'] ?? ''));
        $customerEmail = strtolower(trim((string)($input['customer_email'] ?? '')));
        $organization  = trim((string)($input['organization'] ?? ''));
        $portalUserId  = null;
    }

    $customerPhone = trim((string)($input['customer_phone'] ?? ''));
    $payerPhoneRaw = trim((string)($input['payer_phone'] ?? $customerPhone));
    $customerNotes = trim((string)($input['customer_notes'] ?? ''));

    $errors = [];
    if ($customerName === '' || mb_strlen($customerName) > 140) {
        $errors['customer_name'] = 'Please enter your full name.';
    }
    if ($customerEmail === '' || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($customerEmail) > 160) {
        $errors['customer_email'] = 'Please enter a valid email address for your receipt.';
    }
    if (mb_strlen($customerNotes) > 3000) {
        $errors['customer_notes'] = 'Additional details must be 3,000 characters or fewer.';
    }

    $payerPhone = null;
    if ($channel !== 'web') {
        $payerPhone = XdsPaynowClient::normalizeZwPhone($payerPhoneRaw, $channel);
        if ($payerPhone === null) {
            $hint = match ($channel) {
                'ecocash'  => 'Enter a valid Econet EcoCash number (e.g., 077... or 078...).',
                'onemoney' => 'Enter a valid NetOne OneMoney number (e.g., 071...).',
                default    => 'Enter a valid Zimbabwean mobile number (e.g., 077... / 071...).',
            };
            $errors['payer_phone'] = $hint;
        }
    }

    // Resolve requested items strictly from `billable_services`
    $rawItems = $input['items'] ?? null;
    if (!is_array($rawItems) || empty($rawItems)) {
        $singleId = (int)($input['service_id'] ?? 0);
        $singleQty = max(1, min(50, (int)($input['quantity'] ?? 1)));
        if ($singleId > 0) {
            $rawItems = [['service_id' => $singleId, 'quantity' => $singleQty]];
        }
    }

    if (!is_array($rawItems) || empty($rawItems)) {
        $errors['service_id'] = 'Please select at least one bureau service.';
    }

    if (!empty($errors)) {
        return [
            'ok'      => false,
            'status'  => 422,
            'message' => 'Please review the highlighted checkout fields.',
            'errors'  => $errors,
        ];
    }

    $priceCol = $currency === 'USD' ? 'price_usd' : 'price_zig';
    $snapshot = [];
    $totalCents = 0;

    $svcStmt = $db->prepare('SELECT * FROM `billable_services` WHERE `id` = :id AND `is_active` = 1 LIMIT 1');
    foreach ($rawItems as $entry) {
        $sid = (int)($entry['service_id'] ?? 0);
        $qty = max(1, min(50, (int)($entry['quantity'] ?? 1)));
        if ($sid <= 0) {
            continue;
        }
        $svcStmt->execute([':id' => $sid]);
        $svc = $svcStmt->fetch();
        if (!is_array($svc)) {
            return ['ok' => false, 'status' => 422, 'message' => 'One of the selected services is no longer available.'];
        }

        // Enforce audience boundary: public callers cannot buy subscriber-only packages
        if ($portalUserId === null && ($svc['target_audience'] ?? 'both') === 'subscriber') {
            return ['ok' => false, 'status' => 403, 'message' => 'This package requires a Credit Service Portal subscriber login.'];
        }

        $unitPrice = (float)($svc[$priceCol] ?? 0);
        if ($unitPrice <= 0) {
            return [
                'ok'      => false,
                'status'  => 422,
                'message' => sprintf('"%s" is not priced for %s payments.', (string)$svc['title'], $currency),
            ];
        }

        $unitCents = (int)round($unitPrice * 100);
        $lineCents = $unitCents * $qty;
        $totalCents += $lineCents;

        $snapshot[] = [
            'service_id'   => (int)$svc['id'],
            'service_code' => (string)$svc['service_code'],
            'category'     => (string)$svc['category'],
            'title'        => (string)$svc['title'],
            'quantity'     => $qty,
            'unit_price'   => number_format($unitCents / 100, 2, '.', ''),
            'line_total'   => number_format($lineCents / 100, 2, '.', ''),
        ];
    }

    if (empty($snapshot) || $totalCents <= 0) {
        return ['ok' => false, 'status' => 422, 'message' => 'Please select at least one valid billable service.'];
    }

    $totalAmount    = number_format($totalCents / 100, 2, '.', '');
    $orderReference = 'XDS-ORD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $receiptToken   = bin2hex(random_bytes(16));
    $txReference    = $orderReference . '-1';

    $db->beginTransaction();
    try {
        $ordStmt = $db->prepare(
            'INSERT INTO `service_orders`
                (`order_reference`, `receipt_token`, `portal_user_id`, `source_page`,
                 `customer_name`, `customer_email`, `customer_phone`, `organization`,
                 `customer_notes`, `currency`, `total_amount`, `items_snapshot_json`, `status`)
             VALUES
                (:ref, :tok, :uid, :src, :cname, :cemail, :cphone, :org,
                 :notes, :cur, :tot, :items, "pending")'
        );
        $ordStmt->execute([
            ':ref'    => $orderReference,
            ':tok'    => $receiptToken,
            ':uid'    => $portalUserId,
            ':src'    => $sourcePage,
            ':cname'  => $customerName,
            ':cemail' => $customerEmail,
            ':cphone' => $customerPhone !== '' ? $customerPhone : ($payerPhone ?: null),
            ':org'    => $organization !== '' ? $organization : null,
            ':notes'  => $customerNotes !== '' ? $customerNotes : null,
            ':cur'    => $currency,
            ':tot'    => $totalAmount,
            ':items'  => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $orderId = (int)$db->lastInsertId();

        $txStmt = $db->prepare(
            'INSERT INTO `paynow_transactions`
                (`order_id`, `tx_reference`, `channel`, `payer_phone`, `amount`, `currency`, `status`)
             VALUES
                (:oid, :txref, :ch, :pphone, :amt, :cur, "Created")'
        );
        $txStmt->execute([
            ':oid'    => $orderId,
            ':txref'  => $txReference,
            ':ch'     => $channel,
            ':pphone' => $payerPhone,
            ':amt'    => $totalAmount,
            ':cur'    => $currency,
        ]);
        $txId = (int)$db->lastInsertId();

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[XDS Paynow Order Insert] ' . $e->getMessage());
        return ['ok' => false, 'status' => 500, 'message' => 'Could not create your service order. Please try again.'];
    }

    $returnUrl = SITE_ORIGIN . xds_url('payment/return/?ref=' . rawurlencode($orderReference) . '&token=' . rawurlencode($receiptToken));
    $resultUrl = SITE_ORIGIN . xds_url('inc/paynow/webhook.php');

    // In Paynow test mode, authemail must match the merchant's Paynow account email
    $authEmail = ($gwConfig['mode'] === 'test' && !empty($gwConfig['merchant_email']))
        ? (string)$gwConfig['merchant_email']
        : $customerEmail;

    $summaryTitles = implode(', ', array_map(
        static fn(array $it): string => ($it['quantity'] > 1 ? $it['quantity'] . 'x ' : '') . $it['title'],
        $snapshot
    ));

    $client = new XdsPaynowClient((string)$gwConfig['integration_id'], (string)$gwConfig['integration_key']);
    $gwParams = [
        'reference'      => $txReference,
        'amount'         => $totalAmount,
        'additionalinfo' => "XDS Zimbabwe ({$orderReference}): {$summaryTitles}",
        'returnurl'      => $returnUrl,
        'resulturl'      => $resultUrl,
        'authemail'      => $authEmail,
    ];

    if ($channel === 'web') {
        $gwRes = $client->initiateWeb($gwParams);
    } else {
        $gwParams['phone']  = (string)$payerPhone;
        $gwParams['method'] = $channel;
        $gwRes = $client->initiateExpress($gwParams);
    }

    if (!$gwRes['ok']) {
        $db->prepare(
            'UPDATE `paynow_transactions` SET `status` = "Failed", `instructions` = :err WHERE `id` = :id'
        )->execute([
            ':err' => substr((string)($gwRes['error'] ?? 'Gateway error'), 0, 500),
            ':id'  => $txId,
        ]);

        return [
            'ok'      => false,
            'status'  => 502,
            'message' => (string)($gwRes['error'] ?? 'Paynow could not initialize this payment.'),
        ];
    }

    $txStatus = $channel === 'web' ? 'Created' : 'Sent';
    $db->prepare(
        'UPDATE `paynow_transactions`
         SET `poll_url` = :poll,
             `browser_url` = :browser,
             `instructions` = :inst,
             `innbucks_code` = :ibcode,
             `innbucks_expiry` = :ibexp,
             `status` = :st
         WHERE `id` = :id'
    )->execute([
        ':poll'    => $gwRes['poll_url'] ?: null,
        ':browser' => $gwRes['browser_url'] ?: null,
        ':inst'    => $gwRes['instructions'] ?: null,
        ':ibcode'  => $gwRes['innbucks_code'] ?: null,
        ':ibexp'   => $gwRes['innbucks_expiry'] ?: null,
        ':st'      => $txStatus,
        ':id'      => $txId,
    ]);

    return [
        'ok'              => true,
        'status'          => 201,
        'order_reference' => $orderReference,
        'receipt_token'   => $receiptToken,
        'tx_reference'    => $txReference,
        'currency'        => $currency,
        'total_amount'    => $totalAmount,
        'channel'         => $channel,
        'browser_url'     => $gwRes['browser_url'] ?? '',
        'instructions'    => $gwRes['instructions'] ?? '',
        'innbucks_code'   => $gwRes['innbucks_code'] ?? '',
        'innbucks_expiry' => $gwRes['innbucks_expiry'] ?? '',
        'deep_link'       => $gwRes['deep_link'] ?? '',
        'return_url'      => xds_url('payment/return/?ref=' . rawurlencode($orderReference) . '&token=' . rawurlencode($receiptToken)),
        'status_url'      => xds_url('inc/paynow/status.php?ref=' . rawurlencode($orderReference) . '&token=' . rawurlencode($receiptToken)),
        'message'         => $channel === 'web'
            ? 'Redirecting you to Paynow secure checkout...'
            : 'Payment request sent. Complete the prompt on your mobile phone.',
    ];
}

/**
 * Atomically and idempotently applies a verified Paynow poll result to `paynow_transactions`,
 * `service_orders`, `contact_inquiries` (created only upon confirmed payment), and `cms_activity_log`.
 */
function xds_paynow_finalize_from_poll(
    PDO $db,
    int $txId,
    array $pollResult,
    string $actorName = 'Paynow Webhook',
    ?array $rawWebhookPayload = null
): array {
    $db->beginTransaction();
    try {
        $txStmt = $db->prepare('SELECT * FROM `paynow_transactions` WHERE `id` = :id FOR UPDATE');
        $txStmt->execute([':id' => $txId]);
        $tx = $txStmt->fetch();
        if (!is_array($tx)) {
            $db->rollBack();
            return ['ok' => false, 'message' => 'Transaction not found.'];
        }

        $ordStmt = $db->prepare('SELECT * FROM `service_orders` WHERE `id` = :oid FOR UPDATE');
        $ordStmt->execute([':oid' => (int)$tx['order_id']]);
        $order = $ordStmt->fetch();
        if (!is_array($order)) {
            $db->rollBack();
            return ['ok' => false, 'message' => 'Order not found.'];
        }

        $pollRef    = trim((string)($pollResult['reference'] ?? ''));
        $pollAmount = (float)($pollResult['amount'] ?? 0);
        $txAmount   = (float)$tx['amount'];
        $pollStatus = trim((string)($pollResult['status'] ?? 'Unknown'));
        $paynowRef  = trim((string)($pollResult['paynowreference'] ?? ''));

        // Guard against reference or amount tampering
        if ($pollRef !== '' && $pollRef !== (string)$tx['tx_reference']) {
            $db->rollBack();
            error_log("[XDS Paynow] Reference mismatch: expected {$tx['tx_reference']}, got {$pollRef}");
            return ['ok' => false, 'message' => 'Transaction reference mismatch.'];
        }

        if ($pollAmount > 0 && abs($pollAmount - $txAmount) > 0.01) {
            $db->rollBack();
            error_log("[XDS Paynow] Amount mismatch on {$tx['tx_reference']}: expected {$txAmount}, got {$pollAmount}");
            return ['ok' => false, 'message' => 'Transaction amount mismatch.'];
        }

        $webhookJson = $rawWebhookPayload !== null
            ? json_encode($rawWebhookPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : ($tx['last_webhook_json'] ?? null);

        $isSettled = xds_paynow_is_settled_status($pollStatus);

        $db->prepare(
            'UPDATE `paynow_transactions`
             SET `paynow_reference` = COALESCE(NULLIF(:pnref, ""), `paynow_reference`),
                 `status` = :st,
                 `last_polled_at` = CURRENT_TIMESTAMP,
                 `verified_at` = CASE WHEN :settled = 1 AND `verified_at` IS NULL THEN CURRENT_TIMESTAMP ELSE `verified_at` END,
                 `last_webhook_json` = :wjson
             WHERE `id` = :id'
        )->execute([
            ':pnref'   => $paynowRef,
            ':st'      => substr($pollStatus, 0, 40),
            ':settled' => $isSettled ? 1 : 0,
            ':wjson'   => $webhookJson,
            ':id'      => $txId,
        ]);

        $orderStatus = (string)$order['status'];
        $newlyPaid   = false;

        if ($isSettled && !in_array($orderStatus, ['paid', 'fulfilled'], true)) {
            $newlyPaid = true;
            $inquiryId = $order['inquiry_id'] ? (int)$order['inquiry_id'] : null;

            // Create linked contact_inquiry strictly upon confirmed payment (noise-free CMS inbox)
            if ($inquiryId === null) {
                $items = xds_decode_json($order['items_snapshot_json'] ?? null, []);
                $nameParts = preg_split('/\s+/', trim((string)$order['customer_name']), 2) ?: ['Customer', ''];
                $firstName = substr($nameParts[0] ?: 'Customer', 0, 80);
                $lastName  = substr($nameParts[1] ?? '-', 0, 80);
                if ($lastName === '') {
                    $lastName = '-';
                }

                $lines = [];
                foreach ($items as $it) {
                    $lines[] = sprintf(
                        '- %dx %s (%s) — %s %s',
                        (int)($it['quantity'] ?? 1),
                        (string)($it['title'] ?? 'Service'),
                        (string)($it['service_code'] ?? ''),
                        (string)$order['currency'],
                        (string)($it['line_total'] ?? '0.00')
                    );
                }
                $inquiryMsg = sprintf(
                    "[PAID - %s | %s %s | Paynow Ref: %s]\n\nOrdered Services:\n%s",
                    (string)$order['order_reference'],
                    (string)$order['currency'],
                    number_format((float)$order['total_amount'], 2, '.', ','),
                    $paynowRef !== '' ? $paynowRef : 'Verified',
                    implode("\n", $lines)
                );
                if (!empty($order['customer_notes'])) {
                    $inquiryMsg .= "\n\nCustomer Notes:\n" . (string)$order['customer_notes'];
                }

                $inqRef = 'XDS-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
                $inqStmt = $db->prepare(
                    'INSERT INTO `contact_inquiries`
                        (`reference_code`, `firstname`, `lastname`, `email`, `phone`, `company`,
                         `need_category`, `message`, `source_page`, `status`)
                     VALUES
                        (:ref, :fn, :ln, :em, :ph, :co, :need, :msg, :src, "in_review")'
                );
                $inqStmt->execute([
                    ':ref'  => $inqRef,
                    ':fn'   => $firstName,
                    ':ln'   => $lastName,
                    ':em'   => (string)$order['customer_email'],
                    ':ph'   => $order['customer_phone'] ?: null,
                    ':co'   => $order['organization'] ?: null,
                    ':need' => xds_paynow_need_category_for_items($items),
                    ':msg'  => $inquiryMsg,
                    ':src'  => 'paynow:' . (string)$order['source_page'],
                ]);
                $inquiryId = (int)$db->lastInsertId();
            }

            $db->prepare(
                'UPDATE `service_orders`
                 SET `status` = "paid",
                     `paid_at` = COALESCE(`paid_at`, CURRENT_TIMESTAMP),
                     `inquiry_id` = :inqid
                 WHERE `id` = :oid'
            )->execute([
                ':inqid' => $inquiryId,
                ':oid'   => (int)$order['id'],
            ]);
            $orderStatus = 'paid';
        } elseif (strtolower($pollStatus) === 'refunded' && $orderStatus === 'paid') {
            $db->prepare('UPDATE `service_orders` SET `status` = "refunded" WHERE `id` = :oid')
               ->execute([':oid' => (int)$order['id']]);
            $orderStatus = 'refunded';
        }

        $db->commit();

        if ($newlyPaid) {
            xds_log_cms_activity(
                'Billing',
                'payment_confirmed',
                sprintf(
                    'Payment confirmed for %s (%s %s via %s)',
                    (string)$order['order_reference'],
                    (string)$order['currency'],
                    number_format((float)$order['total_amount'], 2, '.', ','),
                    strtoupper((string)$tx['channel'])
                ),
                $actorName
            );
        }

        return [
            'ok'           => true,
            'order_status' => $orderStatus,
            'tx_status'    => $pollStatus,
            'newly_paid'   => $newlyPaid,
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[XDS Paynow Finalize] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Failed to finalize payment state.'];
    }
}
