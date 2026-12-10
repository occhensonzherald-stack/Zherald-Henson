<?php
/** @var array $c @var array $vehicles @var array $history */
use App\Helpers\DateFormatter;
use App\Helpers\Ui;
use App\Helpers\VehicleHelper;

$cid = (int) $c['id'];
?>
<div class="row" style="margin-bottom:14px"><a class="btn btn-ghost" href="?page=customers">&larr; Customers</a></div>
<div class="grid grid-2">
    <section class="card">
        <h2>Customer details</h2>
        <form method="post" action="?page=customer_save" class="stack" data-validate>
            <?= Ui::csrf() ?><input type="hidden" name="id" value="<?= $cid ?>">
            <label class="field">Full name <input name="full_name" maxlength="100" required value="<?= e($c['full_name']) ?>"></label>
            <label class="field">Contact number <input name="phone" inputmode="tel" required value="<?= e($c['phone']) ?>"></label>
            <label class="field">Email <input type="email" name="email" maxlength="100" value="<?= e((string) $c['email']) ?>"></label>
            <label class="field">Address <input name="address" maxlength="255" value="<?= e((string) $c['address']) ?>"></label>
            <button class="btn btn-primary">Save customer</button>
        </form>
    </section>
    <section class="card">
        <h2>Vehicles (<?= count($vehicles) ?>)</h2>
        <?php foreach ($vehicles as $v): ?>
        <form method="post" action="?page=vehicle_save" class="vehicle-edit" data-validate>
            <?= Ui::csrf() ?><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><input type="hidden" name="customer_id" value="<?= $cid ?>">
            <div class="form-grid">
                <label class="field">Type <select name="vehicle_type"><?php foreach (VehicleHelper::VEHICLE_TYPES as $t): ?><option<?= $v['vehicle_type'] === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
                <label class="field">Motorcycle class <select name="motorcycle_class"><option value="">—</option><?php foreach (VehicleHelper::MOTORCYCLE_CLASSES as $m): ?><option<?= ($v['motorcycle_class'] ?? '') === $m ? ' selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?></select></label>
                <label class="field">Brand <input name="brand" maxlength="50" required value="<?= e((string) $v['brand']) ?>"></label>
                <label class="field">Plate number <input name="plate_number" maxlength="15" required value="<?= e((string) $v['plate_number']) ?>"></label>
                <label class="field">Color <input name="color" maxlength="30" value="<?= e((string) $v['color']) ?>"></label>
            </div>
            <button class="btn btn-ghost btn-sm">Save vehicle</button>
        </form>
        <hr>
        <?php endforeach; ?>
        <?php if (!$vehicles): ?><?= Ui::empty('No vehicles yet. They are added when a transaction is created.') ?><?php endif; ?>
        <p class="muted small">Changing a customer or vehicle never rewrites past transactions. Each keeps its own saved copy.</p>
    </section>
</div>
<section class="card">
    <h2>Transaction history</h2>
    <?= Ui::table([
        ['label' => 'Transaction', 'render' => static fn (array $r): string => '<a href="?page=view&id=' . (int) $r['id'] . '">' . e($r['txn_no']) . '</a>'],
        ['label' => 'Date', 'render' => static fn (array $r): string => e(DateFormatter::dateTime((string) $r['submitted_at']))],
        ['label' => 'Vehicle', 'render' => static fn (array $r): string => e($r['vehicle_label'])],
        ['label' => 'Status', 'render' => static fn (array $r): string => Ui::txnStatus($r['status'])],
        ['label' => 'Payment', 'render' => static fn (array $r): string => Ui::payStatus($r['payment_status'])],
        ['label' => 'Total', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['total'])],
        ['label' => 'Balance', 'class' => 'num', 'render' => static fn (array $r): string => Ui::money($r['balance'])],
    ], $history, 'No transactions yet.') ?>
</section>
