<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Services\WebhookDispatcher;

final class IntegrationsController extends Controller
{
    public function index(): void
    {
        Auth::requireRole(['admin'], $this->basePath);
        $apiKeys = $this->pdo->query(
            'SELECT k.id, k.name, k.last_used_at, k.expires_at, k.created_at, l.name AS location
             FROM api_keys k LEFT JOIN locations l ON l.id = k.location_id
             WHERE k.revoked_at IS NULL ORDER BY k.created_at DESC'
        )->fetchAll();
        $webhooks = $this->pdo->query('SELECT id, name, url, events, is_active, created_at FROM webhook_endpoints ORDER BY created_at DESC')->fetchAll();
        $locations = $this->pdo->query('SELECT id, name FROM locations WHERE is_active = 1 ORDER BY name')->fetchAll();
        $oneTimeKey = $_SESSION['_one_time_api_key'] ?? null;
        unset($_SESSION['_one_time_api_key']);
        $this->render('integrations', compact('apiKeys', 'webhooks', 'locations', 'oneTimeKey') + ['csrf' => Csrf::token()]);
    }

    public function createApiKey(): void
    {
        $user = Auth::requireRole(['admin'], $this->basePath);
        $this->post();
        $name = trim((string)($_POST['name'] ?? ''));
        $rawLocationId = (string)($_POST['location_id'] ?? '');
        $locationId = $rawLocationId === ''
            ? null
            : filter_var($rawLocationId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($name === '' || mb_strlen($name) > 100) {
            $this->flash('Enter an API key name up to 100 characters.', 'danger');
            $this->redirect('/integrations');
        }
        if ($rawLocationId !== '' && $locationId === false) {
            $this->flash('Choose an active location or leave the scope blank.', 'danger');
            $this->redirect('/integrations');
        }
        if ($locationId) {
            $exists = $this->pdo->prepare('SELECT 1 FROM locations WHERE id = ? AND is_active = 1');
            $exists->execute([$locationId]);
            if (!$exists->fetchColumn()) {
                $this->flash('Choose an active location.', 'danger');
                $this->redirect('/integrations');
            }
        }
        $key = 'sk_' . bin2hex(random_bytes(32));
        $stmt = $this->pdo->prepare('INSERT INTO api_keys (name, key_hash, location_id, created_by) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, hash('sha256', $key), $locationId, (int)$user['id']]);
        $_SESSION['_one_time_api_key'] = $key;
        $this->flash('API key created. Copy it now; it will not be shown again.', 'success');
        $this->redirect('/integrations');
    }

    public function revokeApiKey(string $id): void
    {
        Auth::requireRole(['admin'], $this->basePath);
        $this->post();
        $stmt = $this->pdo->prepare('UPDATE api_keys SET revoked_at = NOW() WHERE id = ? AND revoked_at IS NULL');
        $stmt->execute([(int)$id]);
        $this->flash($stmt->rowCount() ? 'API key revoked.' : 'Active API key not found.', 'success');
        $this->redirect('/integrations');
    }

    public function toggleWebhook(string $id): void
    {
        Auth::requireRole(['admin'], $this->basePath);
        $this->post();
        $stmt = $this->pdo->prepare('UPDATE webhook_endpoints SET is_active = 1 - is_active WHERE id = ?');
        $stmt->execute([(int)$id]);
        $this->flash($stmt->rowCount() ? 'Webhook endpoint status updated.' : 'Webhook endpoint not found.', 'success');
        $this->redirect('/integrations');
    }

    public function createWebhook(array $config): void
    {
        $user = Auth::requireRole(['admin'], $this->basePath);
        $this->post();
        $name = trim((string)($_POST['name'] ?? ''));
        $url = trim((string)($_POST['url'] ?? ''));
        $secret = (string)($_POST['secret'] ?? '');
        $events = $_POST['events'] ?? [];
        $allowedEvents = ['order.shipped', 'stock.low'];
        if ($name === '' || mb_strlen($name) > 100 || !filter_var($url, FILTER_VALIDATE_URL) ||
            parse_url($url, PHP_URL_SCHEME) !== 'https' ||
            !in_array(parse_url($url, PHP_URL_PORT), [null, 443], true) ||
            parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null ||
            strlen($secret) < 24 ||
            strlen((string)$config['app_key']) < 32 ||
            !is_array($events) || !$events ||
            array_filter($events, static fn ($event): bool => !is_string($event) || !in_array($event, $allowedEvents, true))) {
            $this->flash('Enter a valid HTTPS URL, a secret of 24+ characters, select events, and configure IMS_APP_KEY (32+ characters).', 'danger');
            $this->redirect('/integrations');
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO webhook_endpoints (name, url, secret, events, created_by)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $name,
            $url,
            WebhookDispatcher::encryptSecret($secret, (string)$config['app_key']),
            json_encode(array_values($events), JSON_THROW_ON_ERROR),
            (int)$user['id'],
        ]);
        $this->flash('Webhook endpoint created.', 'success');
        $this->redirect('/integrations');
    }
}
