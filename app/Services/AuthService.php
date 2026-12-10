<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Session;
use App\Database\Database;
use App\Models\User;
use App\Traits\ActivityLogTrait;

class AuthService
{
    use ActivityLogTrait;

    public function __construct(private Database $db)
    {
    }

    /** Returns the user when credentials are valid, otherwise null. */
    public function attempt(string $username, string $password): ?User
    {
        $lock = sys_get_temp_dir() . '/qh_login_' . md5(__DIR__ . strtolower(trim($username)));
        $fails = is_file($lock) && time() - filemtime($lock) < 300 ? (int) file_get_contents($lock) : 0;
        if ($fails >= 5) {
            return null;
        }
        $row = $this->db->fetchOne('SELECT * FROM users WHERE username = ?', [trim($username)]);
        if ($row === null) {
            return null;
        }
        $user = User::fromRow($row);
        if (!$user->isActive() || !$user->verifyPassword($password)) {
            file_put_contents($lock, (string) ($fails + 1), LOCK_EX);
            return null;
        }
        if ($user->needsPasswordRehash()) {
            $this->db->execute('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user->getId()]);
        }
        if (is_file($lock)) {
            unlink($lock);
        }
        session_regenerate_id(true);
        Session::set('user_id', $user->getId());
        $this->logActivity($user->getId(), 'login', $user->getUsername());
        return $user;
    }

    public function find(int $id): ?User
    {
        $row = $this->db->fetchOne('SELECT * FROM users WHERE id = ?', [$id]);
        return $row === null ? null : User::fromRow($row);
    }

    public function currentUser(): ?User
    {
        $id = Session::get('user_id');
        if (!$id) {
            return null;
        }
        $user = $this->find((int) $id);
        return ($user !== null && $user->isActive()) ? $user : null;
    }

    public function logout(): void
    {
        $user = $this->currentUser();
        if ($user !== null) {
            $this->logActivity($user->getId(), 'logout', $user->getUsername());
        }
        Session::destroy();
    }
}
