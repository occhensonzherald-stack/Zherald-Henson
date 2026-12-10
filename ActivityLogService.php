<?php
declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use Generator;

/** Read-only access to the audit trail (writes go through ActivityLogTrait; the table refuses updates and deletes). */
class ActivityLogService
{
    public const PAGE_SIZE = 50;

    public function __construct(private Database $db)
    {
    }

    /** Filters: q (action/details), user_id, from, to. @return array{where:string,params:array} */
    private function filter(array $f): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!empty($f['user_id'])) {
            $where[] = 'l.user_id = ?';
            $params[] = (int) $f['user_id'];
        }
        if (!empty($f['from'])) {
            $where[] = 'DATE(l.created_at) >= ?';
            $params[] = $f['from'];
        }
        if (!empty($f['to'])) {
            $where[] = 'DATE(l.created_at) <= ?';
            $params[] = $f['to'];
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(l.action LIKE ? OR l.details LIKE ?)';
            $like = '%' . CustomerService::escapeLike($q) . '%';
            array_push($params, $like, $like);
        }
        return ['where' => implode(' AND ', $where), 'params' => $params];
    }

    public function total(array $f = []): int
    {
        $x = $this->filter($f);
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM activity_logs l WHERE ' . $x['where'], $x['params']);
    }

    /**
     * Streams log rows newest first with a generator, in small chunks, so a huge log never sits in memory.
     * @return Generator<int, array<string,mixed>>
     */
    public function recent(array $f, int $limit = self::PAGE_SIZE, int $offset = 0): Generator
    {
        $x = $this->filter($f);
        $chunk = 25;
        for ($sent = 0; $sent < $limit; $sent += $chunk) {
            $take = min($chunk, $limit - $sent);
            $rows = $this->db->fetchAll(
                'SELECT l.*, u.username, u.full_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
                  WHERE ' . $x['where'] . ' ORDER BY l.id DESC LIMIT ' . $take . ' OFFSET ' . ($offset + $sent), $x['params']);
            yield from $rows;
            if (count($rows) < $take) {
                return;
            }
        }
    }

    /** Log entries of one record (a transaction's history), oldest first. */
    public function forEntity(string $type, int $id): array
    {
        return $this->db->fetchAll(
            'SELECT l.*, u.full_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
              WHERE l.entity_type = ? AND l.entity_id = ? ORDER BY l.id', [$type, $id]);
    }
}
