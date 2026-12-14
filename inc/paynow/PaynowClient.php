<?php
/**
 * XDS Zimbabwe — Zero-Dependency Native PHP/cURL Paynow Zimbabwe Client
 * Module: inc/paynow/PaynowClient.php
 *
 * Supports:
 *   - Hosted Web Checkout (initiatetransaction)
 *   - Express Mobile Checkout (remotetransaction: EcoCash, OneMoney, InnBucks)
 *   - Server-to-server pollurl status verification (with SSRF host allow-list)
 *   - Constant-time SHA-512 hash generation & verification
 */

declare(strict_types=1);

final class XdsPaynowClient
{
    public const WEB_INIT_URL     = 'https://www.paynow.co.zw/interface/initiatetransaction';
    public const EXPRESS_INIT_URL = 'https://www.paynow.co.zw/interface/remotetransaction';
    public const ALLOWED_HOSTS    = ['www.paynow.co.zw', 'paynow.co.zw'];

    private string $integrationId;
    private string $integrationKey;
    private int $timeoutSeconds;

    public function __construct(string $integrationId, string $integrationKey, int $timeoutSeconds = 20)
    {
        $this->integrationId  = trim($integrationId);
        $this->integrationKey = trim($integrationKey);
        $this->timeoutSeconds = max(5, $timeoutSeconds);
    }

    /**
     * Generates uppercase SHA-512 hash over ordered field values + Integration Key.
     * Per Paynow spec: concatenate raw (non-URL-encoded) values in exact order, excluding 'hash'.
     */
    public static function generateHash(array $fields, string $integrationKey): string
    {
        $concat = '';
        foreach ($fields as $key => $value) {
            if (strtolower((string)$key) === 'hash') {
                continue;
            }
            $concat .= (string)$value;
        }
        $concat .= $integrationKey;
        return strtoupper(hash('sha512', $concat));
    }

    /**
     * Verifies an incoming Paynow response or webhook payload using constant-time hash_equals().
     */
    public static function verifyHash(array $payload, string $integrationKey): bool
    {
        $receivedHash = '';
        foreach ($payload as $k => $v) {
            if (strtolower((string)$k) === 'hash') {
                $receivedHash = strtoupper(trim((string)$v));
                break;
            }
        }
        if ($receivedHash === '' || $integrationKey === '') {
            return false;
        }
        $expected = self::generateHash($payload, $integrationKey);
        return hash_equals($expected, $receivedHash);
    }

    /**
     * Parses a URL-encoded Paynow response body into an ordered associative array.
     */
    public static function parseResponseBody(string $body): array
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return [];
        }
        $parsed = [];
        parse_str($trimmed, $parsed);
        return is_array($parsed) ? $parsed : [];
    }

    /**
     * Validates that a poll URL points strictly to Paynow Zimbabwe over HTTPS (SSRF guard).
     */
    public static function isValidPollUrl(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host   = strtolower((string)($parts['host'] ?? ''));
        return $scheme === 'https' && in_array($host, self::ALLOWED_HOSTS, true);
    }

    /**
     * Normalizes Zimbabwean mobile numbers to 10-digit local format (07XXXXXXXX)
     * and validates carrier prefix for EcoCash / OneMoney / InnBucks.
     */
    public static function normalizeZwPhone(string $rawPhone, string $channel): ?string
    {
        $digits = preg_replace('/\D+/', '', trim($rawPhone)) ?: '';
        if (str_starts_with($digits, '263') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 3);
        } elseif (strlen($digits) === 9 && str_starts_with($digits, '7')) {
            $digits = '0' . $digits;
        }

        if (!preg_match('/^07[1-8]\d{7}$/', $digits)) {
            return null;
        }

        $ch = strtolower($channel);
        if ($ch === 'ecocash' && !preg_match('/^07[78]\d{7}$/', $digits)) {
            return null;
        }
        if ($ch === 'onemoney' && !preg_match('/^071\d{7}$/', $digits)) {
            return null;
        }
        return $digits;
    }

    /**
     * Initiates a Paynow Hosted Web Checkout transaction.
     */
    public function initiateWeb(array $params): array
    {
        $fields = [
            'id'             => $this->integrationId,
            'reference'      => (string)($params['reference'] ?? ''),
            'amount'         => number_format((float)($params['amount'] ?? 0), 2, '.', ''),
            'additionalinfo' => substr(trim((string)($params['additionalinfo'] ?? 'XDS Zimbabwe Service Order')), 0, 250),
            'returnurl'      => (string)($params['returnurl'] ?? ''),
            'resulturl'      => (string)($params['resulturl'] ?? ''),
            'authemail'      => trim((string)($params['authemail'] ?? '')),
            'status'         => 'Message',
        ];
        $fields['hash'] = self::generateHash($fields, $this->integrationKey);

        return $this->sendTransactionRequest(self::WEB_INIT_URL, $fields);
    }

    /**
     * Initiates a Paynow Express Checkout transaction (ecocash, onemoney, innbucks).
     */
    public function initiateExpress(array $params): array
    {
        $method = strtolower(trim((string)($params['method'] ?? 'ecocash')));
        if (!in_array($method, ['ecocash', 'onemoney', 'innbucks'], true)) {
            return ['ok' => false, 'error' => 'Unsupported Express Checkout method.'];
        }

        $fields = [
            'id'             => $this->integrationId,
            'reference'      => (string)($params['reference'] ?? ''),
            'amount'         => number_format((float)($params['amount'] ?? 0), 2, '.', ''),
            'additionalinfo' => substr(trim((string)($params['additionalinfo'] ?? 'XDS Zimbabwe Service Order')), 0, 250),
            'returnurl'      => (string)($params['returnurl'] ?? ''),
            'resulturl'      => (string)($params['resulturl'] ?? ''),
            'authemail'      => trim((string)($params['authemail'] ?? '')),
            'phone'          => trim((string)($params['phone'] ?? '')),
            'method'         => $method,
            'status'         => 'Message',
        ];
        $fields['hash'] = self::generateHash($fields, $this->integrationKey);

        return $this->sendTransactionRequest(self::EXPRESS_INIT_URL, $fields);
    }

    /**
     * Polls a Paynow pollurl server-to-server and validates the returned SHA-512 hash.
     */
    public function pollStatus(string $pollUrl): array
    {
        if (!self::isValidPollUrl($pollUrl)) {
            return ['ok' => false, 'error' => 'Invalid or untrusted Paynow poll URL.'];
        }

        $http = $this->curlPost($pollUrl, []);
        if (!$http['ok']) {
            return ['ok' => false, 'error' => $http['error']];
        }

        $data = self::parseResponseBody($http['body']);
        if (empty($data)) {
            return ['ok' => false, 'error' => 'Empty response from Paynow status endpoint.'];
        }

        if (!self::verifyHash($data, $this->integrationKey)) {
            return ['ok' => false, 'error' => 'Paynow poll response hash verification failed.', 'raw' => $data];
        }

        return [
            'ok'              => true,
            'reference'       => (string)($data['reference'] ?? ''),
            'paynowreference' => (string)($data['paynowreference'] ?? ''),
            'amount'          => (float)($data['amount'] ?? 0),
            'status'          => trim((string)($data['status'] ?? 'Unknown')),
            'poll_url'        => (string)($data['pollurl'] ?? $pollUrl),
            'raw'             => $data,
        ];
    }

    private function sendTransactionRequest(string $endpoint, array $fields): array
    {
        if ($this->integrationId === '' || $this->integrationKey === '') {
            return ['ok' => false, 'error' => 'Paynow merchant credentials are not configured.'];
        }

        $http = $this->curlPost($endpoint, $fields);
        if (!$http['ok']) {
            return ['ok' => false, 'error' => $http['error']];
        }

        $data = self::parseResponseBody($http['body']);
        if (empty($data)) {
            return ['ok' => false, 'error' => 'Invalid response received from Paynow gateway.'];
        }

        $status = strtolower(trim((string)($data['status'] ?? 'error')));
        if ($status !== 'ok') {
            $errMsg = trim((string)($data['error'] ?? 'Paynow declined the transaction request.'));
            return ['ok' => false, 'error' => $errMsg, 'raw' => $data];
        }

        if (!self::verifyHash($data, $this->integrationKey)) {
            return ['ok' => false, 'error' => 'Paynow gateway response failed integrity verification.', 'raw' => $data];
        }

        $pollUrl = trim((string)($data['pollurl'] ?? ''));
        if ($pollUrl !== '' && !self::isValidPollUrl($pollUrl)) {
            return ['ok' => false, 'error' => 'Paynow returned an untrusted poll URL.', 'raw' => $data];
        }

        return [
            'ok'              => true,
            'browser_url'     => trim((string)($data['browserurl'] ?? '')),
            'poll_url'        => $pollUrl,
            'instructions'    => trim((string)($data['instructions'] ?? '')),
            'innbucks_code'   => trim((string)($data['authorizationcode'] ?? '')),
            'innbucks_expiry' => trim((string)($data['authorizationexpires'] ?? '')),
            'deep_link'       => trim((string)($data['deepLink'] ?? ($data['deeplink'] ?? ''))),
            'raw'             => $data,
        ];
    }

    private function curlPost(string $url, array $fields): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'PHP cURL extension is required for Paynow integration.'];
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'error' => 'Failed to initialize cURL session.'];
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/x-www-form-urlencoded',
                'User-Agent: XDS-Zimbabwe-Paynow/1.0',
            ],
        ]);

        $body     = curl_exec($ch);
        $curlErr  = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            error_log('[XDS Paynow cURL] ' . $curlErr);
            return ['ok' => false, 'error' => 'Could not reach Paynow gateway. Please try again shortly.'];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            error_log("[XDS Paynow HTTP {$httpCode}] " . substr((string)$body, 0, 300));
            return ['ok' => false, 'error' => "Paynow gateway returned HTTP {$httpCode}."];
        }

        return ['ok' => true, 'body' => (string)$body];
    }
}
