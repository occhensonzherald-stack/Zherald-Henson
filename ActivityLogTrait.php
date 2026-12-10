<?php
declare(strict_types=1);

namespace App\Traits;

/**
 * Writes an audit row to activity_logs (insert only; the table has triggers that refuse UPDATE and DELETE).
 * The class using this trait must have a `$db` property holding an App\Database\Database.
 */
trait ActivityLogTrait
{
    /**
     * @param array<string,mixed>|null $previous values before the change
     * @param array<string,mixed>|null $new      values after the change
     */
    protected function logActivity(
        ?int $userId, string $action, string $details = '',
        ?string $entityType = null, ?int $entityId = null, ?array $previous = null, ?array $new = null
    ): void {
        $this->db->execute(
            'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, previous_values, new_values, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $action, $entityType, $entityId, mb_substr($details, 0, 255),
             $previous === null ? null : json_encode($previous, JSON_UNESCAPED_UNICODE),
             $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE),
             isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null]
        );
    }
}
