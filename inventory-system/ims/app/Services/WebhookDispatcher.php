<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class WebhookDispatcher
{
    public function __construct(private PDO $pdo, private string $encryptionKey)
    {
    }

    public function dispatch(string $event, array $payload): void
    {
        try {
            $rows = $this->pdo->query('SELECT id, url, secret, events FROM webhook_endpoints WHERE is_active = 1')->fetchAll();
        } catch (\Throwable $exception) {
            error_log('Could not load webhook endpoints: ' . $exception->getMessage());
            return;
        }
        foreach ($rows as $endpoint) {
            $events = json_decode($endpoint['events'], true);
            if (!is_array($events) || !in_array($event, $events, true)) {
                continue;
            }
            $this->deliver((int)$endpoint['id'], $endpoint['url'], $endpoint['secret'], $event, $payload);
        }
    }

    public static function encryptSecret(string $secret, string $applicationKey): string
    {
        $key = hash('sha256', $applicationKey, true);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('Could not protect webhook secret.');
        }
        return base64_encode($iv . $tag . $cipher);
    }

    private function deliver(int $endpointId, string $url, string $encryptedSecret, string $event, array $payload): void
    {
        $responseCode = null;
        $deliveredAt = null;
        try {
            $host = parse_url($url, PHP_URL_HOST);
            $ip = is_string($host) ? gethostbyname($host) : '';
            if (parse_url($url, PHP_URL_SCHEME) !== 'https' ||
                !in_array(parse_url($url, PHP_URL_PORT), [null, 443], true) || !$ip ||
                filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new \RuntimeException('Webhook host is not publicly routable over HTTPS.');
            }
            $secret = $this->decryptSecret($encryptedSecret);
            $body = json_encode(['event' => $event, 'data' => $payload, 'created_at' => gmdate(DATE_ATOM)], JSON_THROW_ON_ERROR);
            $signature = hash_hmac('sha256', $body, $secret);
            if (!function_exists('curl_init')) {
                throw new \RuntimeException('PHP cURL extension is required for webhook delivery.');
            }
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'X-Stockroom-Event: ' . $event,
                    'X-Stockroom-Signature: sha256=' . $signature,
                ],
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_WRITEFUNCTION => static fn ($handle, string $chunk): int => strlen($chunk) <= 16384 ? strlen($chunk) : 0,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_RESOLVE => [$host . ':443:' . $ip],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            ]);
            try {
                curl_exec($curl);
                $responseCode = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                if (curl_errno($curl)) {
                    throw new \RuntimeException('Webhook delivery failed: ' . curl_error($curl));
                }
            } finally {
                curl_close($curl);
            }
            if ($responseCode >= 200 && $responseCode < 300) {
                $deliveredAt = gmdate('Y-m-d H:i:s');
            }
        } catch (\Throwable $exception) {
            error_log($exception->getMessage());
        }

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO webhook_deliveries (endpoint_id, event_name, payload, response_code, delivered_at)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$endpointId, $event, json_encode($payload), $responseCode, $deliveredAt]);
        } catch (\Throwable $exception) {
            error_log('Could not record webhook delivery: ' . $exception->getMessage());
        }
    }

    private function decryptSecret(string $encoded): string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 29) {
            throw new \RuntimeException('Webhook secret is invalid.');
        }
        $key = hash('sha256', $this->encryptionKey, true);
        $secret = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($secret === false) {
            throw new \RuntimeException('Webhook secret could not be decrypted.');
        }
        return $secret;
    }
}
