<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="page-heading">
    <div>
        <span class="eyebrow">CATALOG</span>
        <h1>Services</h1>
        <p>The salon's active service catalog, with the 20% deposit shown for each treatment.</p>
    </div>
    <span class="heading-actions">
        <span class="heading-count"><?= esc($pager->getTotal()) ?> service<?= $pager->getTotal() === 1 ? '' : 's' ?></span>
        <?php if ($canManage): ?>
            <a class="primary-btn" href="<?= site_url('services/new') ?>"><?= icon('plus') ?> Add service</a>
        <?php endif ?>
    </span>
</div>

<?php if ($services === []): ?>
    <div class="panel">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('scissors') ?></span>
            <strong>No active services</strong>
            <p>Run the seeder or add services to build the catalog.</p>
        </div>
    </div>
<?php else: ?>
    <div class="services-grid">
        <?php foreach ($services as $service): ?>
            <article class="service-card<?= (int) $service['is_active'] === 1 ? '' : ' is-inactive' ?>" aria-label="<?= esc($service['name']) ?> service details">
                <div class="service-card-image">
                    <span class="service-monogram" aria-hidden="true"><?= esc(strtoupper(substr($service['name'], 0, 1))) ?></span>
                    <?php if (! (int) $service['is_active']): ?>
                        <span class="service-inactive status expired">Inactive</span>
                    <?php endif ?>
                    <span class="service-duration"><?= icon('clock') ?> <?= esc($service['duration_minutes']) ?> min</span>
                </div>
                <div class="service-card-info">
                    <h3><?= esc($service['name']) ?></h3>
                    <p><?= esc($service['description'] ?: 'A considered salon treatment.') ?></p>
                </div>
                <div class="service-card-bottom">
                    <span class="service-price">₱<?= esc(number_format((float) $service['price'], 2)) ?></span>
                    <span class="service-deposit">₱<?= esc(number_format((float) $service['price'] * 0.2, 2)) ?> deposit</span>
                </div>
                <?php if ($canManage): ?>
                    <div class="service-card-actions">
                        <a class="action-btn" href="<?= site_url('services/' . $service['id'] . '/edit') ?>">Edit</a>
                        <form class="action-form" method="post" action="<?= site_url('services/' . $service['id'] . '/toggle') ?>">
                            <?= csrf_field() ?>
                            <button class="action-btn <?= (int) $service['is_active'] === 1 ? 'cancel' : 'check' ?>" type="submit">
                                <?= (int) $service['is_active'] === 1 ? 'Deactivate' : 'Reactivate' ?>
                            </button>
                        </form>
                    </div>
                <?php endif ?>
            </article>
        <?php endforeach ?>
    </div>

    <?php if ($pager->getPageCount() > 1): ?>
        <nav class="pager" aria-label="Service pages">
            <?= $pager->links() ?>
        </nav>
    <?php endif ?>
<?php endif ?>
<?= $this->endSection() ?>
