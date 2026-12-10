<?php
/** @var array $today @var array $month @var array $series @var array $popular @var array $pending @var array $outstanding @var array $cashiers @var array $counts */
use App\Helpers\DateFormatter;
use App\Helpers\Ui;
?>
<h2 class="section-title">Today · <?= e(DateFormatter::date(date('Y-m-d'))) ?></h2>
<div class="stats">
    <?= Ui::stat('Total sales today', Ui::money($today['total_sales']), $today['transactions'] . ' transaction(s) billed') ?>
    <?= Ui::stat('Collections today', Ui::money($today['collections']), 'Verified payments only', 'success') ?>
    <?= Ui::stat('Cash', Ui::money($today['cash']), 'Collected by cashiers') ?>
    <?= Ui::stat('E-Wallet', Ui::money($today['ewallet']), 'Verified by reference', 'info') ?>
    <?= Ui::stat('Outstanding balance', Ui::money($today['outstanding']), $today['outstanding_count'] . ' transaction(s) owe money', $today['outstanding'] > 0 ? 'warning' : 'neutral') ?>
    <?= Ui::stat('Unremitted cash', Ui::money($today['unremitted_cash']), 'Cash not yet verified by Admin', $today['unremitted_cash'] > 0 ? 'error' : 'success') ?>
    <?= Ui::stat('Verified remittances', Ui::money($today['verified_remitted']), 'Cash confirmed received') ?>
</div>

<div class="grid grid-main">
    <section class="card">
        <h2>Sales vs collections · last 14 days</h2>
        <p class="muted small">Sales are what was billed. Collections are verified payments received. They are different numbers.</p>
        <?= Ui::barChart($series, 'Sales and collections for the last 14 days') ?>
    </section>
    <div class="stack">
        <section class="card">
            <div class="card-head"><h2>Pending remittances</h2><a class="btn btn-ghost btn-sm" href="?page=remittances">Review</a></div>
            <?= Ui::table([
                ['label' => 'Cashier', 'render' => static fn (array $r): string => '<a href="?page=remittances&id=' . (int) $r['id'] . '">' . e($r['cashier_name']) . '</a><br><small class="muted">' . e($r['remittance_no']) . '</small>'],
                ['label' => 'Amount', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['amount'])],
            ], $pending, 'No remittances waiting for you.') ?>
        </section>
        <section class="card">
            <h2>Today by status</h2>
            <dl class="kv">
                <dt>Pending</dt><dd><?= (int) $counts['pending'] ?></dd>
                <dt>Processing</dt><dd><?= (int) $counts['processing'] ?></dd>
                <dt>Completed</dt><dd><?= (int) $counts['completed'] ?></dd>
            </dl>
        </section>
    </div>
</div>

<h2 class="section-title">This month</h2>
<div class="stats">
    <?= Ui::stat('Sales', Ui::money($month['total_sales']), $month['transactions'] . ' transactions') ?>
    <?= Ui::stat('Collections', Ui::money($month['collections']), 'Cash ' . Ui::money($month['cash']) . ' · E-Wallet ' . Ui::money($month['ewallet']), 'success') ?>
</div>

<div class="grid grid-2">
    <section class="card">
        <h2>Popular services this month</h2>
        <?= Ui::rankBars(array_map(static fn (array $r): array => ['label' => $r['service_name'], 'value' => (float) $r['qty'], 'text' => (int) $r['qty'] . ' · ' . \App\Helpers\MoneyFormatter::format((float) $r["revenue"])], $popular)) ?>
    </section>
    <section class="card">
        <h2>Today's collections by cashier</h2>
        <?= Ui::table([
            ['label' => 'Cashier', 'render' => static fn (array $r): string => e($r['full_name'])],
            ['label' => 'Cash', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['cash'])],
            ['label' => 'E-Wallet', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['ewallet'])],
            ['label' => 'Total', 'class' => 'num', 'render' => static fn (array $r): string => '<strong>' . Ui::money($r['total']) . '</strong>'],
        ], $cashiers, 'No payments received today.') ?>
    </section>
</div>

<section class="card">
    <div class="card-head"><h2>Oldest unpaid balances</h2><a class="btn btn-ghost btn-sm" href="?page=reports&tab=outstanding">All outstanding</a></div>
    <?= Ui::table([
        ['label' => 'Transaction', 'render' => static fn (array $r): string => '<a href="?page=view&id=' . (int) $r['id'] . '">' . e($r['txn_no']) . '</a>'],
        ['label' => 'Customer', 'render' => static fn (array $r): string => e((string) $r['customer_name'])],
        ['label' => 'Submitted', 'render' => static fn (array $r): string => e(DateFormatter::ago((string) $r['submitted_at']))],
        ['label' => 'Balance', 'class' => 'num', 'render' => static fn (array $r): string => '<strong>' . Ui::money($r['balance']) . '</strong>'],
    ], $outstanding, 'Nothing is owed.') ?>
</section>
