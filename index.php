<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_login();

$pdo = db();
$locationCount = (int) $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();
$qtyTotal = (int) $pdo->query('SELECT COALESCE(SUM(quantity),0) FROM asset_items')->fetchColumn();
$rowTotal = (int) $pdo->query('SELECT COUNT(*) FROM asset_items')->fetchColumn();

$typeCounts = [];
foreach (location_types() as $key => $_label) {
    $typeCounts[$key] = 0;
}
foreach ($pdo->query('SELECT type, COUNT(*) AS c FROM locations GROUP BY type') as $row) {
    $typeCounts[$row['type']] = (int) $row['c'];
}

$catCounts = [];
$maxCat = 1;
foreach (asset_categories() as $key => $_meta) {
    $catCounts[$key] = 0;
}
foreach ($pdo->query('SELECT category, COALESCE(SUM(quantity),0) AS q FROM asset_items GROUP BY category') as $row) {
    $catCounts[$row['category']] = (int) $row['q'];
    $maxCat = max($maxCat, (int) $row['q']);
}

$recent = $pdo->query(
    'SELECT l.*, COALESCE(SUM(a.quantity),0) AS asset_qty
     FROM locations l
     LEFT JOIN asset_items a ON a.location_id = l.id
     GROUP BY l.id
     ORDER BY l.updated_at DESC
     LIMIT 8'
)->fetchAll();

$pageTitle = t('dashboard');
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div>
        <h1><span class="mark"></span><?= e(t('welcome', ['name' => current_username()])) ?></h1>
        <p><?= e(t('overview')) ?></p>
    </div>
    <div class="row-actions">
        <a class="btn" href="<?= e(locations_url('branch', 'new')) ?>"><?= e(t('add_branch')) ?></a>
        <a class="btn btn-line" href="inventory.php"><?= e(t('inventory')) ?></a>
        <a class="btn btn-line" href="reports.php"><?= e(t('view_reports')) ?></a>
    </div>
</div>

<div class="grid-3">
    <div class="stat"><b><?= (int) $locationCount ?></b><span><?= e(t('total_locations')) ?></span></div>
    <div class="stat"><b><?= (int) $qtyTotal ?></b><span><?= e(t('total_items')) ?></span></div>
    <div class="stat"><b><?= (int) $rowTotal ?></b><span><?= e(t('total_rows')) ?></span></div>
</div>

<div class="layout-2">
    <div class="card">
        <h2><?= e(t('by_category')) ?></h2>
        <div class="bars">
            <?php foreach (asset_categories() as $key => $meta): ?>
                <?php $q = $catCounts[$key] ?? 0; $pct = (int) round(($q / $maxCat) * 100); ?>
                <div class="bar-row">
                    <span><?= e(t($meta['label'])) ?></span>
                    <div class="bar"><i style="width:<?= $pct ?>%"></i></div>
                    <strong><?= (int) $q ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div>
        <div class="card" style="margin-bottom:14px">
            <h2><?= e(t('by_place_type')) ?></h2>
            <div class="bars">
                <?php
                $maxType = max(1, ...array_values($typeCounts));
                foreach (location_types() as $key => $label):
                    $c = $typeCounts[$key];
                    $pct = (int) round(($c / $maxType) * 100);
                ?>
                    <div class="bar-row">
                        <span><a href="<?= e(locations_url($key)) ?>"><?= e(t('screen_' . $key)) ?></a></span>
                        <div class="bar"><i style="width:<?= $pct ?>%"></i></div>
                        <strong><?= (int) $c ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="card">
            <h2><?= e(t('quick_actions')) ?></h2>
            <p class="muted"><?= e(t('pick_place_hint')) ?></p>
            <div class="row-actions">
                <a class="btn btn-sm" href="<?= e(locations_url('branch')) ?>"><?= e(t('screen_branch')) ?></a>
                <a class="btn btn-sm" href="<?= e(locations_url('department')) ?>"><?= e(t('screen_department')) ?></a>
                <a class="btn btn-sm btn-line" href="inventory.php"><?= e(t('inventory')) ?></a>
            </div>
        </div>
    </div>
</div>

<div class="card" style="margin-top:14px">
    <h2><?= e(t('recent_updates')) ?></h2>
    <?php if (!$recent): ?>
        <p class="muted"><?= e(t('no_recent')) ?></p>
        <a class="btn" href="<?= e(locations_url('branch', 'new')) ?>"><?= e(t('add_branch')) ?></a>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th><?= e(t('code')) ?></th>
                        <th><?= e(t('location')) ?></th>
                        <th><?= e(t('type')) ?></th>
                        <th><?= e(t('city')) ?></th>
                        <th><?= e(t('asset_qty')) ?></th>
                        <th><?= e(t('updated')) ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($recent as $loc): ?>
                    <tr>
                        <td><?= e($loc['code']) ?></td>
                        <td><?= e(location_display_name($loc)) ?></td>
                        <td><?= e(t('type_' . $loc['type'])) ?></td>
                        <td><?= e($loc['city']) ?></td>
                        <td><?= (int) $loc['asset_qty'] ?></td>
                        <td><?= e($loc['updated_at']) ?></td>
                        <td><a class="btn btn-sm" href="inventory.php?location_id=<?= (int) $loc['id'] ?>"><?= e(t('enter_assets')) ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
