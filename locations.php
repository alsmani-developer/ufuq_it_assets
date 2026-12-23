<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_login();
csrf_verify();

$pdo = db();
$action = (string) get_param('action', 'list');
$id = (int) get_param('id', 0);
$types = location_types();
$scopeType = (string) get_param('type', 'branch');
if (!isset($types[$scopeType])) {
    $scopeType = 'branch';
}
if ($action === 'list' && !isset($_GET['type'])) {
    redirect(locations_url('branch'));
}

function location_from_post(): array
{
    return [
        'code' => strtoupper(trim((string) post('code'))),
        'name_en' => trim((string) post('name_en')),
        'name_ar' => trim((string) post('name_ar')),
        'type' => (string) post('type', 'branch'),
        'city' => trim((string) post('city')),
        'address' => trim((string) post('address')),
        'notes' => trim((string) post('notes')),
    ];
}

function location_valid(array $data): bool
{
    return $data['code'] !== ''
        && $data['name_en'] !== ''
        && $data['name_ar'] !== ''
        && isset(location_types()[$data['type']]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $postAction = (string) post('action');
    $postType = (string) post('type', $scopeType);
    if (!isset($types[$postType])) {
        $postType = 'branch';
    }
    if ($postAction === 'delete') {
        $delId = (int) post('id');
        $pdo->prepare('DELETE FROM locations WHERE id = ?')->execute([$delId]);
        flash_set('ok', t('deleted'));
        redirect(locations_url($postType));
    }

    $data = location_from_post();
    $editId = (int) post('id');
    if (!location_valid($data)) {
        flash_set('err', t('required_fields'));
        redirect($editId
            ? locations_url($data['type'] ?: $postType, 'edit', $editId)
            : locations_url($postType, 'new'));
    }

    $dup = $pdo->prepare('SELECT id FROM locations WHERE code = ? AND id <> ? LIMIT 1');
    $dup->execute([$data['code'], $editId]);
    if ($dup->fetch()) {
        flash_set('err', t('code_taken'));
        redirect($editId
            ? locations_url($data['type'], 'edit', $editId)
            : locations_url($data['type'], 'new'));
    }

    if ($editId > 0) {
        $sql = 'UPDATE locations SET code=?, name_en=?, name_ar=?, type=?, city=?, address=?, notes=? WHERE id=?';
        $pdo->prepare($sql)->execute([
            $data['code'], $data['name_en'], $data['name_ar'], $data['type'],
            $data['city'], $data['address'], $data['notes'], $editId,
        ]);
        $savedId = $editId;
    } else {
        $sql = 'INSERT INTO locations (code, name_en, name_ar, type, city, address, notes) VALUES (?,?,?,?,?,?,?)';
        $pdo->prepare($sql)->execute([
            $data['code'], $data['name_en'], $data['name_ar'], $data['type'],
            $data['city'], $data['address'], $data['notes'],
        ]);
        $savedId = (int) $pdo->lastInsertId();
    }
    flash_set('ok', t('saved'));
    redirect('inventory.php?location_id=' . $savedId);
}

if ($action === 'new' || $action === 'edit') {
    $location = [
        'id' => 0, 'code' => '', 'name_en' => '', 'name_ar' => '',
        'type' => $scopeType, 'city' => '', 'address' => '', 'notes' => '',
    ];
    if ($action === 'edit') {
        $stmt = $pdo->prepare('SELECT * FROM locations WHERE id = ?');
        $stmt->execute([$id]);
        $found = $stmt->fetch();
        if (!$found) {
            redirect(locations_url($scopeType));
        }
        $location = $found;
        $scopeType = $location['type'];
    }
    $pageTitle = t(($action === 'edit' ? 'edit_' : 'add_') . $scopeType);
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="page-head">
        <div>
            <h1><span class="mark"></span><?= e($pageTitle) ?></h1>
        </div>
        <a class="btn btn-line" href="<?= e(locations_url($scopeType)) ?>"><?= e(t('cancel')) ?></a>
    </div>
    <div class="card">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $location['id'] ?>">
            <?php if ($action === 'new'): ?>
                <input type="hidden" name="type" value="<?= e($scopeType) ?>">
            <?php endif; ?>
            <div class="form-grid">
                <div class="field">
                    <label><?= e(t('code')) ?></label>
                    <input name="code" value="<?= e($location['code']) ?>" required maxlength="32">
                </div>
                <div class="field">
                    <label><?= e(t('type')) ?></label>
                    <?php if ($action === 'new'): ?>
                        <input value="<?= e(t('type_' . $scopeType)) ?>" disabled>
                    <?php else: ?>
                        <select name="type">
                            <?php foreach ($types as $key => $label): ?>
                                <option value="<?= e($key) ?>" <?= $location['type'] === $key ? 'selected' : '' ?>><?= e(t($label)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="field">
                    <label><?= e(t('name_en')) ?></label>
                    <input name="name_en" value="<?= e($location['name_en']) ?>" required>
                </div>
                <div class="field">
                    <label><?= e(t('name_ar')) ?></label>
                    <input name="name_ar" value="<?= e($location['name_ar']) ?>" required>
                </div>
                <div class="field">
                    <label><?= e(t('city')) ?></label>
                    <input name="city" value="<?= e($location['city']) ?>">
                </div>
                <div class="field full">
                    <label><?= e(t('address')) ?></label>
                    <input name="address" value="<?= e($location['address']) ?>">
                </div>
                <div class="field full">
                    <label><?= e(t('notes')) ?></label>
                    <textarea name="notes"><?= e($location['notes']) ?></textarea>
                </div>
            </div>
            <div style="margin-top:16px">
                <button class="btn" type="submit"><?= e(t('save')) ?></button>
            </div>
        </form>
    </div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$q = trim((string) get_param('q'));
$filterCity = (string) get_param('city');

$sql = 'SELECT l.*, COALESCE(SUM(a.quantity),0) AS asset_qty, COUNT(a.id) AS asset_rows
        FROM locations l
        LEFT JOIN asset_items a ON a.location_id = l.id
        WHERE l.type = ?';
$params = [$scopeType];
if ($q !== '') {
    $sql .= ' AND (l.code LIKE ? OR l.name_en LIKE ? OR l.name_ar LIKE ? OR l.city LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($filterCity !== '') {
    $sql .= ' AND l.city = ?';
    $params[] = $filterCity;
}
$sql .= ' GROUP BY l.id ORDER BY l.code';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$locations = $stmt->fetchAll();

$cityStmt = $pdo->prepare("SELECT DISTINCT city FROM locations WHERE type = ? AND city <> '' ORDER BY city");
$cityStmt->execute([$scopeType]);
$cities = $cityStmt->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = t('screen_' . $scopeType);
$extraJs = true;
require __DIR__ . '/includes/header.php';
?>
<nav class="type-tabs">
    <?php foreach ($types as $key => $_label): ?>
        <a class="<?= $scopeType === $key ? 'is-on' : '' ?>" href="<?= e(locations_url($key)) ?>"><?= e(t('screen_' . $key)) ?></a>
    <?php endforeach; ?>
</nav>

<div class="page-head">
    <div>
        <h1><span class="mark"></span><?= e(t('screen_' . $scopeType)) ?></h1>
        <p><?= e(t('hint_' . $scopeType)) ?></p>
    </div>
    <a class="btn" href="<?= e(locations_url($scopeType, 'new')) ?>"><?= e(t('add_' . $scopeType)) ?></a>
</div>

<form class="filters card" method="get">
    <input type="hidden" name="type" value="<?= e($scopeType) ?>">
    <div class="field grow">
        <label><?= e(t('search')) ?></label>
        <input name="q" value="<?= e($q) ?>" placeholder="<?= e(t('code')) ?> / <?= e(t('city')) ?>">
    </div>
    <div class="field">
        <label><?= e(t('city')) ?></label>
        <select name="city">
            <option value=""><?= e(t('all_cities')) ?></option>
            <?php foreach ($cities as $city): ?>
                <option value="<?= e($city) ?>" <?= $filterCity === $city ? 'selected' : '' ?>><?= e($city) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button class="btn" type="submit"><?= e(t('filter')) ?></button>
    <a class="btn btn-line" href="<?= e(locations_url($scopeType)) ?>"><?= e(t('reset')) ?></a>
</form>

<div class="card">
    <?php if (!$locations): ?>
        <p class="muted"><?= e(t('empty_type')) ?></p>
        <a class="btn" href="<?= e(locations_url($scopeType, 'new')) ?>"><?= e(t('add_' . $scopeType)) ?></a>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th><?= e(t('code')) ?></th>
                        <th><?= e(t('name_en')) ?></th>
                        <th><?= e(t('name_ar')) ?></th>
                        <th><?= e(t('city')) ?></th>
                        <th><?= e(t('asset_qty')) ?></th>
                        <th><?= e(t('updated')) ?></th>
                        <th><?= e(t('actions')) ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($locations as $loc): ?>
                    <tr>
                        <td><?= e($loc['code']) ?></td>
                        <td><?= e($loc['name_en']) ?></td>
                        <td><?= e($loc['name_ar']) ?></td>
                        <td><?= e($loc['city']) ?></td>
                        <td><?= (int) $loc['asset_qty'] ?></td>
                        <td><?= e($loc['updated_at']) ?></td>
                        <td>
                            <div class="row-actions">
                                <a class="btn btn-sm" href="inventory.php?location_id=<?= (int) $loc['id'] ?>"><?= e(t('inventory')) ?></a>
                                <a class="btn btn-sm btn-line" href="<?= e(locations_url($scopeType, 'edit', (int) $loc['id'])) ?>"><?= e(t('edit_' . $scopeType)) ?></a>
                                <form method="post" data-confirm="<?= e(t('confirm_delete')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="type" value="<?= e($scopeType) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $loc['id'] ?>">
                                    <button class="btn btn-sm btn-danger" type="submit"><?= e(t('delete')) ?></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
