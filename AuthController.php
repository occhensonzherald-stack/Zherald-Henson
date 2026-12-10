<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Session;
use App\Services\AuthService;

class AuthController
{
    public function __construct(private AuthService $auth, private \App\Services\SettingsService $settings)
    {
    }

    public function handle(): void
    {
        $action = $_GET['action'] ?? 'login';

        switch ($action) {
            case 'logout':
                if ($_SERVER['REQUEST_METHOD'] === 'POST' && Session::verifyCsrf($_POST['_token'] ?? null)) {
                    $this->auth->logout();
                    Session::start();
                    Session::flash('success', 'You are signed out.');
                }
                $this->redirect('public/index.php');
                // no break needed: redirect() exits
            default:
                $this->login();
        }
    }

    private function login(): void
    {
        $user = $this->auth->currentUser();
        if ($user !== null) {
            $this->redirect($user->getHomePath());
        }

        $error    = null;
        $username = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');

            if (!Session::verifyCsrf($_POST['_token'] ?? null)) {
                $error = 'The form expired. Please try again.';
            } elseif ($username === '' || $password === '') {
                $error = 'Enter your username and password.';
            } else {
                $user = $this->auth->attempt($username, $password);
                if ($user !== null) {
                    $this->redirect($user->getHomePath());
                }
                $error = 'Wrong username or password. After 5 wrong tries, wait 5 minutes.';
            }
        }

        $flash = Session::pullFlash();
        $settings = $this->settings;
        require __DIR__ . '/../../views/auth/login.php';
    }

    private function redirect(string $path): never
    {
        header('Location: ' . url($path));
        exit;
    }
}
