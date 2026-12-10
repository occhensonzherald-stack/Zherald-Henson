<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Helpers\Validator;
use App\Models\User;
use App\Traits\ActivityLogTrait;
use InvalidArgumentException;

/** Admin tools for creating and managing accounts. */
class UserService
{
    use ActivityLogTrait;

    public function __construct(private Database $db)
    {
    }

    /** @return User[] */
    public function all(): array
    {
        $users = [];
        foreach ($this->db->fetchAll('SELECT * FROM users ORDER BY FIELD(role, "admin", "cashier", "staff"), full_name') as $row) {
            $users[] = User::fromRow($row);
        }
        return $users;
    }

    /** Active accounts of one role (used by report filters). @return array<int,array{id:int,full_name:string}> */
    public function byRole(string $role): array
    {
        return $this->db->fetchAll('SELECT id, full_name FROM users WHERE role = ? AND is_active = 1 ORDER BY full_name', [$role]);
    }

    public function create(array $input, int $adminId): int
    {
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        $name     = trim((string) ($input['full_name'] ?? ''));
        $role     = (string) ($input['role'] ?? '');
        $password = (string) ($input['password'] ?? '');

        $errors = Validator::collect(
            Validator::required($username, 'Username'),
            Validator::required($name, 'Full name'),
        );
        if (!in_array($role, User::roles(), true)) {
            $errors[] = 'Choose a valid role.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
            $errors[] = 'Username must be 3 to 50 letters, digits, dots, dashes or underscores.';
        }
        if (mb_strlen($name) > 100) {
            $errors[] = 'Full name must be 100 characters or fewer.';
        }
        if ($this->db->fetchValue('SELECT id FROM users WHERE username = ?', [$username]) !== null) {
            $errors[] = 'That username is already taken.';
        }
        if ($errors) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $this->db->execute(
            'INSERT INTO users (username, password, full_name, role) VALUES (?, ?, ?, ?)',
            [$username, password_hash($password, PASSWORD_DEFAULT), $name, $role]
        );
        $id = $this->db->lastInsertId();                    // read before the log insert changes it
        $this->logActivity($adminId, 'user_created', $username . ' (' . $role . ')', 'user', $id, null, ['username' => $username, 'role' => $role, 'full_name' => $name]);
        return $id;
    }

    public function toggle(int $id, int $adminId): void
    {
        if ($id === $adminId) {
            throw new InvalidArgumentException('You cannot deactivate your own account.');
        }
        if ($this->db->execute('UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$id]) === 0) {
            throw new InvalidArgumentException('That account does not exist.');
        }
        $this->logActivity($adminId, 'user_toggled', '#' . $id, 'user', $id);
    }

    public function resetPassword(int $id, string $password, int $adminId): void
    {
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('Password must be at least 8 characters.');
        }
        if ($this->db->fetchValue('SELECT id FROM users WHERE id = ?', [$id]) === null) {
            throw new InvalidArgumentException('That account does not exist.');
        }
        $this->db->execute('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
        $this->logActivity($adminId, 'password_reset', '#' . $id, 'user', $id);
    }

    /** A signed-in user changes only their own username. */
    public function changeOwnUsername(User $user, string $username): void
    {
        $username = strtolower(trim($username));
        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
            throw new InvalidArgumentException('Username must be 3 to 50 letters, digits, dots, dashes or underscores.');
        }
        $duplicate = $this->db->fetchValue('SELECT id FROM users WHERE username = ? AND id <> ?', [$username, $user->getId()]);
        if ($duplicate !== null) {
            throw new InvalidArgumentException('That username is already taken.');
        }
        $this->db->execute('UPDATE users SET username = ? WHERE id = ?', [$username, $user->getId()]);
        $this->logActivity($user->getId(), 'username_changed', $username, 'user', $user->getId(),
            ['username' => $user->getUsername()], ['username' => $username]);
    }

    /** A signed-in user changes their own password (current password required). */
    public function changeOwnPassword(User $user, string $current, string $new, string $confirm): void
    {
        if (!$user->verifyPassword($current)) {
            throw new InvalidArgumentException('Your current password is not correct.');
        }
        if (strlen($new) < 8) {
            throw new InvalidArgumentException('The new password must be at least 8 characters.');
        }
        if ($new !== $confirm) {
            throw new InvalidArgumentException('The new password and its confirmation do not match.');
        }
        $this->db->execute('UPDATE users SET password = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user->getId()]);
        $this->logActivity($user->getId(), 'password_changed', $user->getUsername(), 'user', $user->getId());
    }

    /** Admin renames an account or changes its role (never your own role, so the last Admin cannot be demoted). */
    public function update(int $id, string $fullName, string $role, int $adminId): void
    {
        $fullName = trim($fullName);
        if ($fullName === '' || mb_strlen($fullName) > 100) {
            throw new InvalidArgumentException('Enter a full name (up to 100 characters).');
        }
        if (!in_array($role, User::roles(), true)) {
            throw new InvalidArgumentException('Choose a valid role.');
        }
        $old = $this->db->fetchOne('SELECT full_name, role FROM users WHERE id = ?', [$id]);
        if ($old === null) {
            throw new InvalidArgumentException('That account does not exist.');
        }
        if ($id === $adminId && $role !== $old['role']) {
            throw new InvalidArgumentException('You cannot change your own role.');
        }
        $this->db->execute('UPDATE users SET full_name = ?, role = ? WHERE id = ?', [$fullName, $role, $id]);
        $this->logActivity($adminId, 'user_updated', '#' . $id, 'user', $id, $old, ['full_name' => $fullName, 'role' => $role]);
    }
}
