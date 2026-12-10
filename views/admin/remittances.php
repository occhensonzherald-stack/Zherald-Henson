<?php
/** @var array $filters @var array $rows @var \App\Helpers\Paginator $pager @var ?array $open @var array $openPayments @var float $unremitted @var array $cashiers */
use App\Helpers\DateFormatter;
use App\Helpers\Ui;

$st = $filters['status'];
?>
<div class="stats">
    <?= Ui::stat('Unremitted cash (all cashiers)', Ui::money($unremitted), 'Cash payments minus verified remittances', $unremitted > 0 ? 'warning' : 'success') ?>
</div>

<?php if ($open): $short = (float) $open['amount'] - (float) $open['expected_amount']; ?>
<section class="card" id="review">
    <div class="card-head"><h2>Review <?= e($open['remittance_no']) ?></h2><?= Ui::remittanceStatus($open['status']) ?></div>
    <dl class="kv">
        <dt>Cashier</dt><dd><?= e($open['cashier_name']) ?></dd>
        <dt>Expected (recorded cash)</dt><dd><?= Ui::money($open['expected_amount']) ?></dd>
        <dt>Actual amount remitted</dt><dd><strong><?= Ui::money($open['amount']) ?></strong></dd>
        <dt>Difference</dt><dd><?= abs($short) < 0.005 ? Ui::chip('success', 'Matches') : Ui::chip('error', ($short < 0 ? 'Short ' : 'Over ') . \App\Helpers\MoneyFormatter::format(abs($short))) ?></dd>
        <dt>Cashier remarks</dt><dd><?= e((string) $open['remarks']) ?: '—' ?></dd>
        <?php if ($open['admin_remarks']): ?><dt>Admin remarks</dt><dd><?= e($open['admin_remarks']) ?> <span class="muted small">(<?= e((string) $open['admin_name']) ?>)</span></dd><?php endif; ?>
    </dl>
    <h3 style="margin:14px 0 6px">Cash payments included</h3>
    <?= Ui::table([
        ['label' => 'Receipt', 'render' => static fn (array $p): string => '<a href="?page=receipt&id=' . (int) $p['id'] . '" target="_blank" rel="noopener">' . e($p['receipt_no']) . '</a>'],
        ['label' => 'Transaction', 'render' => static fn (array $p): string => e($p['txn_no'])],
        ['label' => 'Customer', 'render' => static fn (array $p): string => e((string) $p['customer_name'])],
        ['label' => 'Amount', 'class' => 'num', 'render' => static fn (array $p): string => Ui::money($p['amount'])],
        ['label' => 'Paid', 'render' => static fn (array $p): string => e(DateFormatter::dateTime((string) $p['paid_at']))],
    ], $openPayments) ?>
    <?php if ($open['status'] === 'submitted'): ?>
    <form method="post" action="?page=remit_review" class="stack" data-validate style="margin-top:14px">
        <?= Ui::csrf() ?><input type="hidden" name="id" value="<?= (int) $open['id'] ?>">
        <label class="field">Remarks <small class="hint">Required when rejecting or when the amount is short</small>
            <input name="remarks" maxlength="255"></label>
        <div class="row">
            <button class="btn btn-success" name="decision" value="verify" data-confirm="Confirm you counted the cash and received <?= e(\App\Helpers\MoneyFormatter::format((float) $open['amount'])) ?>?" data-confirm-ok="Verify">Verify cash received</button>
            <button class="btn btn-danger" name="decision" value="reject" data-confirm="Reject this remittance? The cashier will have to submit it again." data-confirm-ok="Reject">Reject</button>
        </div>
    </form>
    <?php else: ?><p class="muted">Only submitted remittances can be reviewed.</p><?php endif; ?>
</section>
<?php endif; ?>

<form method="get" class="card filters" data-no-guard>
    <input type="hidden" name="page" value="remittances">
    <label class="field">Status
        <select name="status"><option value="">All</option>
            <?php foreach (['submitted' => 'Submitted (to review)', 'pending' => 'Pending (cashier)', 'verified' => 'Verified', 'rejected' => 'Rejected'] as $k => $l): ?>
                <option value="<?= $k ?>"<?= $st === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
    <label class="field">Cashier
        <select name="cashier_id"><option value="">All</option>
            <?php foreach ($cashiers as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $filters['cashier_id'] === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['full_name']) ?></option><?php endforeach; ?></select></label>
    <label class="field">From <input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
    <label class="field">To <input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
    <div class="actions"><button class="btn btn-primary">Filter</button><a class="btn btn-ghost" href="?page=remittances">Reset</a></div>
</form>
<section class="card">
    <?= Ui::table([
        ['label' => 'Remittance', 'render' => static fn (array $r): string => '<a href="?page=remittances&id=' . (int) $r['id'] . '#review"><strong>' . e($r['remittance_no']) . '</strong></a>'],
        ['label' => 'Cashier', 'render' => static fn (array $r): string => e($r['cashier_name'])],
        ['label' => 'Expected', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['expected_amount'])],
        ['label' => 'Remitted', 'class' => 'num', 'render' => static fn (array $r): string => '<strong>' . Ui::money($r['amount']) . '</strong>'],
        ['label' => 'Status', 'render' => static fn (array $r): string => Ui::remittanceStatus($r['status'])],
        ['label' => 'Submitted', 'render' => static fn (array $r): string => $r['submitted_at'] ? e(DateFormatter::dateTime((string) $r['submitted_at'])) : '—'],
        ['label' => 'Reviewed by', 'render' => static fn (array $r): string => e((string) ($r['admin_name'] ?? '')) ?: '—'],
    ], $rows, 'No remittances match.') ?>
    <?= Ui::pager($pager) ?>
</section>
