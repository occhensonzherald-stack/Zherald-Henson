<?php
/** @var array $f @var string $tab @var array $fin @var array $staffList @var array $cashierList @var array $series @var array $counts @var array $rows */
use App\Helpers\DateFormatter;
use App\Helpers\MoneyFormatter;
use App\Helpers\Ui;

$tabs = ['sales' => 'Sales & collections', 'cashiers' => 'By cashier', 'staff' => 'By staff', 'payments' => 'Payment history', 'outstanding' => 'Outstanding',
         'remittances' => 'Remittances', 'services' => 'Popular services'];
$keep = ['from' => $f['from'], 'to' => $f['to'], 'group' => $f['group']];
$sel = static fn (mixed $a, mixed $b): string => (string) $a === (string) $b ? ' selected' : '';
?>
<form method="get" class="card filters reports-filters no-print" data-no-guard>
    <input type="hidden" name="page" value="reports"><input type="hidden" name="tab" value="<?= e($tab) ?>">
    <label class="field">From <input type="date" name="from" value="<?= e($f['from']) ?>"></label>
    <label class="field">To <input type="date" name="to" value="<?= e($f['to']) ?>"></label>
    <label class="field">Group by
        <select name="group"><?php foreach (['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly'] as $k => $l): ?><option value="<?= $k ?>"<?= $sel($f['group'], $k) ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label class="field">Staff
        <select name="staff_id"><option value="">All</option><?php foreach ($staffList as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $sel($f['staff_id'], $s['id']) ?>><?= e($s['full_name']) ?></option><?php endforeach; ?></select></label>
    <label class="field">Cashier
        <select name="cashier_id"><option value="">All</option><?php foreach ($cashierList as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $sel($f['cashier_id'], $s['id']) ?>><?= e($s['full_name']) ?></option><?php endforeach; ?></select></label>
    <label class="field">Method
        <select name="method"><option value="">All</option><option value="cash"<?= $sel($f['method'], 'cash') ?>>Cash</option><option value="ewallet"<?= $sel($f['method'], 'ewallet') ?>>E-Wallet</option></select></label>
    <label class="field">Payment status
        <select name="payment_status"><option value="">All</option><?php foreach (['unpaid' => 'Unpaid', 'paid' => 'Paid'] as $k => $l): ?><option value="<?= $k ?>"<?= $sel($f['payment_status'], $k) ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <div class="reports-actions"><button class="btn btn-primary" type="submit">Apply filters</button>
        <a class="btn btn-ghost" href="?page=reports&amp;tab=<?= e($tab) ?>">Reset</a>
        <a class="btn btn-ghost" href="<?= e(Ui::query(['page' => 'export'], ['tab'])) ?>">Download CSV</a>
        <button class="btn btn-ghost" type="button" data-print>Print report</button></div>
</form>

<div class="stats">
    <?= Ui::stat('Total sales', Ui::money($fin['total_sales']), $fin['transactions'] . ' transactions') ?>
    <?= Ui::stat('Collections', Ui::money($fin['collections']), 'Cash ' . Ui::money($fin['cash']) . ' · E-Wallet ' . Ui::money($fin['ewallet']), 'success') ?>
    <?= Ui::stat('Outstanding', Ui::money($fin['outstanding']), $fin['outstanding_count'] . ' open', 'warning') ?>
    <?= Ui::stat('Verified remittances', Ui::money($fin['verified_remitted'])) ?>
    <?= Ui::stat('Unremitted cash', Ui::money($fin['unremitted_cash']), '', $fin['unremitted_cash'] > 0 ? 'error' : 'success') ?>
</div>

<nav class="tabs no-print" aria-label="Report type">
    <?php foreach ($tabs as $k => $l): ?><a href="<?= e('?' . http_build_query(['page' => 'reports', 'tab' => $k] + array_filter($_GET, static fn ($v, $key): bool => $key !== 'page' && $key !== 'tab' && $v !== '', ARRAY_FILTER_USE_BOTH))) ?>" class="<?= $tab === $k ? 'is-active' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
</nav>

<section class="card">
<h2><?= e($tabs[$tab]) ?> · <?= e(DateFormatter::date($f['from'])) ?> to <?= e(DateFormatter::date($f['to'])) ?></h2>
<?php
switch ($tab) {
    case 'sales':
        echo Ui::barChart($series, 'Sales and collections');
        echo Ui::table([
            ['label' => 'Period', 'render' => static fn (array $r): string => e($r['label'])],
            ['label' => 'Sales (billed)', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['sales'])],
            ['label' => 'Collections', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['collections'])],
        ], $series, 'No activity in this period.');
        echo '<p class="muted small" style="margin-top:10px">Transactions: ' . (int) $counts['pending'] . ' pending · ' . (int) $counts['processing'] . ' processing · ' . (int) $counts['completed'] . ' completed.</p>';
        break;
    case 'cashiers':
        echo Ui::table([
            ['label' => 'Cashier', 'render' => static fn (array $r): string => e($r['full_name'])],
            ['label' => 'Payments', 'class' => 'num', 'render' => static fn (array $r): string => (string) (int) $r['payments']],
            ['label' => 'Cash', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['cash'])],
            ['label' => 'E-Wallet', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['ewallet'])],
            ['label' => 'Total', 'class' => 'num', 'render' => static fn (array $r): string => '<strong>' . Ui::money($r['total']) . '</strong>'],
        ], $rows, 'No collections in this period.');
        break;
    case 'staff':
        echo Ui::table([
            ['label' => 'Staff', 'render' => static fn (array $r): string => e($r['full_name'])],
            ['label' => 'Jobs assigned', 'class' => 'num', 'render' => static fn (array $r): string => (string) (int) $r['assigned_jobs']],
            ['label' => 'Vehicles accommodated', 'class' => 'num', 'render' => static fn (array $r): string => (string) (int) $r['vehicles_accommodated']],
            ['label' => 'Vehicles washed', 'class' => 'num', 'render' => static fn (array $r): string => (string) (int) $r['vehicles_washed']],
            ['label' => 'Completed transactions', 'class' => 'num', 'render' => static fn (array $r): string => (string) (int) $r['completed_transactions']],
            ['label' => 'Transferred in', 'class' => 'num', 'render' => static fn (array $r): string => (string) (int) $r['transferred_in']],
            ['label' => 'Transferred out', 'class' => 'num', 'render' => static fn (array $r): string => (string) (int) $r['transferred_out']],
            ['label' => 'Services performed', 'render' => static fn (array $r): string => e($r['services_performed'] ?? '—')],
            ['label' => 'Service value', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['service_value'])],
        ], $rows, 'No washing activity in this period.');
        break;
    case 'payments':
        echo Ui::table([
            ['label' => 'Receipt', 'render' => static fn (array $r): string => '<a href="?page=receipt&id=' . (int) $r['id'] . '" target="_blank" rel="noopener">' . e($r['receipt_no']) . '</a>'],
            ['label' => 'Transaction', 'render' => static fn (array $r): string => e($r['txn_no'])],
            ['label' => 'Customer', 'render' => static fn (array $r): string => e((string) $r['customer_name'])],
            ['label' => 'Method', 'render' => static fn (array $r): string => Ui::method($r['method'])],
            ['label' => 'Reference', 'render' => static fn (array $r): string => e($r['reference_no']) ?: '—'],
            ['label' => 'Amount', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['amount'])],
            ['label' => 'Status', 'render' => static fn (array $r): string => Ui::paymentRowStatus($r['status'])],
            ['label' => 'Date', 'render' => static fn (array $r): string => e(DateFormatter::dateTime((string) $r['paid_at']))],
        ], $rows, 'No payments in this period.');
        break;
    case 'outstanding':
        echo Ui::table([
            ['label' => 'Transaction', 'render' => static fn (array $r): string => '<a href="?page=view&id=' . (int) $r['id'] . '">' . e($r['txn_no']) . '</a>'],
            ['label' => 'Customer', 'render' => static fn (array $r): string => e((string) $r['customer_name']) . '<br><small class="muted">' . e((string) $r['phone']) . '</small>'],
            ['label' => 'Submitted', 'render' => static fn (array $r): string => e(DateFormatter::dateTime((string) $r['submitted_at']))],
            ['label' => 'Payment', 'render' => static fn (array $r): string => Ui::payStatus($r['payment_status'])],
            ['label' => 'Total', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['total'])],
            ['label' => 'Balance', 'class' => 'num', 'render' => static fn (array $r): string => '<strong>' . Ui::money($r['balance']) . '</strong>'],
        ], $rows, 'Nothing is owed.');
        break;
    case 'remittances':
        echo Ui::table([
            ['label' => 'Remittance', 'render' => static fn (array $r): string => '<a href="?page=remittances&id=' . (int) $r['id'] . '">' . e($r['remittance_no']) . '</a>'],
            ['label' => 'Cashier', 'render' => static fn (array $r): string => e($r['cashier_name'])],
            ['label' => 'Expected', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['expected_amount'])],
            ['label' => 'Remitted', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['amount'])],
            ['label' => 'Status', 'render' => static fn (array $r): string => Ui::remittanceStatus($r['status'])],
            ['label' => 'Date', 'render' => static fn (array $r): string => e(DateFormatter::dateTime((string) $r['created_at']))],
        ], $rows, 'No remittances in this period.');
        break;
    case 'services':
        echo Ui::rankBars(array_map(static fn (array $r): array => ['label' => $r['service_name'], 'value' => (float) $r['qty'], 'text' => (int) $r['qty'] . ' · ' . MoneyFormatter::format((float) $r['revenue'])], $rows));
        break;
}
?>
</section>
