<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="page-heading">
    <div>
        <span class="eyebrow">DOCUMENTATION</span>
        <h1>Project README</h1>
        <p>The implementation blueprint for this system.</p>
    </div>
</div>
<div class="panel">
    <pre style="white-space:pre-wrap;font-family:'DM Sans',sans-serif;font-size:11px;line-height:1.7;color:#5f574f;"><?= esc($readme) ?></pre>
</div>
<?= $this->endSection() ?>
