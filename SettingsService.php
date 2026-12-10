<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Traits\ActivityLogTrait;
use InvalidArgumentException;

/** Business settings stored in the settings table (name, contact, logo, e-wallet QR). */
class SettingsService
{
    use ActivityLogTrait;

    private ?array $cache = null;

    public function __construct(private Database $db)
    {
    }

    /** @return array<string,string> */
    public function all(): array
    {
        if ($this->cache === null) {
            $this->cache = array_column($this->db->fetchAll('SELECT setting_key, setting_value FROM settings'), 'setting_value', 'setting_key');
        }
        return $this->cache;
    }

    public function get(string $key, string $default = ''): string
    {
        return $this->all()[$key] ?? $default;
    }

    /** @param array<string,mixed> $input posted form; $files = $_FILES */
    public function save(array $input, array $files, int $adminId): void
    {
        $text = ['business_name' => 100, 'business_address' => 255, 'business_phone' => 40, 'business_email' => 100,
                 'ewallet_name' => 40, 'ewallet_account' => 60, 'receipt_footer' => 160];
        $new = [];
        foreach ($text as $key => $max) {
            $value = trim((string) ($input[$key] ?? ''));
            if (mb_strlen($value) > $max) {
                throw new InvalidArgumentException("$key must be $max characters or fewer.");
            }
            $new[$key] = $value;
        }
        if ($new['business_name'] === '') {
            throw new InvalidArgumentException('Business name is required.');
        }
        if ($new['business_email'] !== '' && !filter_var($new['business_email'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid business email address.');
        }
        foreach (['ewallet_qr' => 'ewallet_qr', 'business_logo' => 'business_logo'] as $field => $key) {
            $path = $this->storeImage($files[$field] ?? null, $key);
            if ($path !== null) {
                $new[$key] = $path;
            }
        }

        $old = $this->all();
        $changed = array_diff_assoc($new, $old);
        foreach ($new as $key => $value) {
            $this->db->execute('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$key, $value]);
        }
        $this->cache = null;
        if ($changed) {
            $this->logActivity($adminId, 'settings_updated', implode(', ', array_keys($changed)), 'settings', null,
                array_intersect_key($old, $changed), $changed);
        }
    }

    /**
     * Saves an uploaded PNG/JPG/WebP (max 2 MB) under public/uploads with a random name.
     * The type is checked from the file contents, not the browser's claim.
     * @return string|null project-relative path, or null when nothing was uploaded
     */
    private function storeImage(?array $file, string $prefix): ?string
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('The image could not be uploaded. Try a smaller file.');
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            throw new InvalidArgumentException('The image must be 2 MB or smaller.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $ext  = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
        if ($ext === null || @getimagesize($file['tmp_name']) === false) {
            throw new InvalidArgumentException('Upload a PNG, JPG or WebP image.');
        }
        $dir = __DIR__ . '/../../public/uploads';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new InvalidArgumentException('The uploads folder cannot be created. Check folder permissions.');
        }
        $name = $prefix . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new InvalidArgumentException('The image could not be saved. Check folder permissions.');
        }
        return 'public/uploads/' . $name;
    }
}
