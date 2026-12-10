<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Session;
use App\Models\User;
use App\Services\AuthService;

/** Blocks access to a module unless the signed-in user has the right role. */
class AuthMiddleware
{
    public function __construct(private AuthService $auth)
    {
    }

    public function requireRole(string ...$roles): User
    {
        $user = $this->auth->currentUser();

        if ($user === null) {
            Session::flash('error', 'Please sign in to continue.');
            $this->redirect('public/index.php');
        }
        if (!in_array($user->getRole(), $roles, true)) {
            Session::flash('error', 'Your account cannot open that page.');
            $this->redirect($user->getHomePath());
        }
        return $user;
    }

    private function redirect(string $path): never
    {
        header('Location: ' . url($path));
        exit;
    }
}
