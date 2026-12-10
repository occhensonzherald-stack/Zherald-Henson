<?php
/** @var array $filters @var iterable $entries @var \App\Helpers\Paginator $pager @var \App\Models\User[] $users */
use App\Helpers\DateFormatter;
use App\Helpers\Ui;
?>
<form method="get" class="card filters" data-no-guard>
    <input type="hidden" name="page" value="logs">
    <label class="field wide">Search <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Action or details"></label>
    <label class="field">User
        <select name="user_id"><option value="">Everyone</option>
            <?php foreach ($users as $u): ?><option value="<?= $u->getId() ?>"<?= (string) $filters['user_id'] === (string) $u->getId() ? ' selected' : '' ?>><?= e($u->getFullName()) ?></option><?php endforeach; ?></select></label>
    <label class="field">From <input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
    <label class="field">To <input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
    <div class="actions"><button class="btn btn-primary">Filter</button><a class="btn btn-ghost" href="?page=logs">Reset</a></div>
</form>
<section class="card">
    <p class="muted small">The log is read-only. Entries cannot be edited or deleted, even from the database.</p>
    <?= Ui::table([
        ['label' => 'When', 'render' => static fn (array $l): string => e(DateFormatter::dateTime((string) $l['created_at']))],
        ['label' => 'User', 'render' => static fn (array $l): string => e((string) ($l['full_name'] ?? 'System'))],
        ['label' => 'Action', 'render' => static fn (array $l): string => '<code>' . e($l['action']) . '</code>'],
        ['label' => 'Details', 'render' => static function (array $l): string {
            $h = e($l['details']);
            if (!empty($l['previous_values']) || !empty($l['new_values'])) {
                $h .= '<details><summary class="small muted">Before / after</summary><pre class="small">Before: ' . e((string) $l['previous_values']) . "\nAfter: " . e((string) $l['new_values']) . '</pre></details>';
            }
            return $h;
        }],
        ['label' => 'IP', 'render' => static fn (array $l): string => e((string) $l['ip_address'])],
    ], $entries, 'No log entries match.') ?>
    <?= Ui::pager($pager) ?>
</section>
