<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use PDOException;
use RuntimeException;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Auth::user() !== null) {
            $this->redirect('/');
        }
        $registeredIdentity = $_SESSION['_last_registered_identity'] ?? null;
        unset($_SESSION['_last_registered_identity']);
        $this->render('login', [
            'csrf' => \App\Core\Csrf::token(),
            'registeredIdentity' => $registeredIdentity,
        ]);
    }

    public function login(): void
    {
        $this->post();
        $identity = trim((string)($_POST['identity'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        if (strlen($identity) > 254 || strlen($password) > 255 || !Auth::attempt($this->pdo, $identity, $password)) {
            $_SESSION['_flash'] = ['type' => 'danger', 'message' => 'Invalid username/email or password.'];
            $this->redirect('/login');
        }
        $this->redirect('/');
    }

    public function register(): void
    {
        $this->post();
        $username = trim((string)($_POST['username'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $confirmation = (string)($_POST['confirm_password'] ?? '');

        try {
            if (!preg_match('/\A[A-Za-z0-9._-]{3,60}\z/', $username) ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 ||
                strlen($password) < 12 || strlen($password) > 255 ||
                !hash_equals($password, $confirmation)) {
                throw new RuntimeException('Enter a valid username and email, and use matching passwords of at least 12 characters.');
            }

            $role = $this->pdo->prepare("SELECT id FROM roles WHERE name = 'store_clerk'");
            $role->execute();
            $roleId = $role->fetchColumn();
            $locationId = $this->pdo->query(
                'SELECT id FROM locations WHERE is_active = 1 ORDER BY id LIMIT 1'
            )->fetchColumn();
            if (!$roleId || !$locationId) {
                throw new RuntimeException('Account registration is unavailable because no staff role or active location is configured.');
            }

            $this->pdo->beginTransaction();
            $this->pdo->prepare(
                'INSERT INTO users (role_id, username, email, password_hash) VALUES (?, ?, ?, ?)'
            )->execute([(int)$roleId, $username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare(
                'INSERT INTO user_locations (user_id, location_id, is_default) VALUES (?, ?, 1)'
            )->execute([$userId, (int)$locationId]);
            $this->pdo->commit();

            $_SESSION['_flash'] = ['type' => 'success', 'message' => 'Account created. You can now sign in.'];
            $_SESSION['_last_registered_identity'] = ['username' => $username, 'email' => $email];
        } catch (PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log($exception->getMessage());
            $_SESSION['_flash'] = [
                'type' => 'danger',
                'message' => $exception->getCode() === '23000'
                    ? 'That username or email is already in use.'
                    : 'Could not create the account. Please try again.',
            ];
        } catch (RuntimeException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $_SESSION['_flash'] = ['type' => 'danger', 'message' => $exception->getMessage()];
        }

        $this->redirect('/login?tab=register');
    }

    public function logout(): void
    {
        $this->post();
        Auth::logout();
        $this->redirect('/login');
    }
}
