<?php
/** @var \App\Models\Service[] $services @var array $sizePrices @var ?\App\Models\Service $editing */
use App\Helpers\Ui;
use App\Helpers\VehicleHelper;
?>
<div class="grid grid-main">
    <section class="card">
        <h2>Services</h2>
        <p class="muted small">Hiding a service removes it from new transactions only. Past transactions keep the name and price they were billed at.</p>
        <?= Ui::table([
            ['label' => 'Service', 'render' => static fn ($s): string => '<strong>' . e($s->getName()) . '</strong><br><small class="muted">' . e($s->getDescription()) . '</small>'],
            ['label' => 'Price', 'class' => 'num', 'render' => static fn ($s): string => e($s->priceLabel())],
            ['label' => 'Minutes', 'class' => 'num', 'render' => static fn ($s): string => (string) $s->getDurationMin()],
            ['label' => 'Status', 'render' => static fn ($s): string => $s->isActive() ? Ui::chip('success', 'Offered') : Ui::chip('neutral', 'Hidden')],
            ['label' => '', 'class' => 'actions', 'render' => static fn ($s): string =>
                '<div class="table-actions"><a class="btn btn-ghost btn-sm" href="?page=services&amp;edit=' . $s->getId() . '">Edit</a>'
                . '<form method="post" action="?page=service_toggle" class="table-action-form">' . Ui::csrf() . '<input type="hidden" name="id" value="' . $s->getId() . '"><button class="btn btn-ghost btn-sm">' . ($s->isActive() ? 'Hide service' : 'Offer service') . '</button></form></div>'],
        ], $services) ?>
    </section>
    <section class="card">
        <h2><?= $editing ? 'Edit ' . e($editing->getName()) : 'Add a service' ?></h2>
        <form method="post" action="?page=service_save" class="stack" data-validate>
            <?= Ui::csrf() ?><input type="hidden" name="id" value="<?= $editing ? $editing->getId() : 0 ?>">
            <label class="field">Name <input name="name" required maxlength="100" value="<?= e($editing?->getName() ?? '') ?>"></label>
            <label class="field">Description <input name="description" maxlength="255" value="<?= e($editing?->getDescription() ?? '') ?>"></label>
            <?php if ($editing && $editing->isBySize()): ?>
                <p class="notice notice-info">This package is priced by vehicle size. Set the prices below.</p>
                <input type="hidden" name="price" value="<?= e((string) $editing->getPrice()) ?>">
            <?php else: ?>
                <label class="field">Price (₱) <input type="number" step="0.01" min="0.01" max="100000" name="price" required value="<?= e($editing ? (string) $editing->getPrice() : '') ?>"></label>
            <?php endif; ?>
            <label class="field">Minutes <input type="number" min="1" max="600" name="duration_min" required value="<?= e((string) ($editing?->getDurationMin() ?? 30)) ?>"></label>
            <div class="form-actions"><button class="btn btn-primary" type="submit"><?= $editing ? 'Save changes' : 'Add service' ?></button><?php if ($editing): ?><a class="btn btn-ghost" href="?page=services">Cancel</a><?php endif; ?></div>
        </form>
    </section>
</div>
<?php foreach ($services as $s): if (!$s->isBySize()) { continue; } ?>
<section class="card service-pricing-card">
    <div class="card-head"><div><h2><?= e($s->getName()) ?> · price by vehicle size</h2><p class="muted small">Set a separate price for each vehicle size.</p></div></div>
    <form method="post" action="?page=service_prices" class="stack" data-validate>
        <?= Ui::csrf() ?><input type="hidden" name="id" value="<?= $s->getId() ?>">
        <div class="form-grid">
            <?php foreach (array_keys(VehicleHelper::PRICING_MATRIX) as $key): ?>
                <label class="field"><?= e($key) ?> (₱)
                    <input type="number" step="0.01" min="0.01" max="100000" name="price[<?= e($key) ?>]" required value="<?= e(number_format((float) ($sizePrices[$s->getId()][$key] ?? 0), 2, '.', '')) ?>"></label>
            <?php endforeach; ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Save prices</button></div>
    </form>
</section>
<?php endforeach; ?>
