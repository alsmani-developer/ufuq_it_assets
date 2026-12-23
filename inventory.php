<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_login();
csrf_verify();

$pdo = db();
$categories = asset_categories();
$types = location_types();

$allPlaces = $pdo->query('SELECT id, code, name_en, name_ar, type, city FROM locations ORDER BY type, code')->fetchAll();
$placesByType = [];
foreach ($types as $typeKey => $_label) {
    $placesByType[$typeKey] = [];
}
foreach ($allPlaces as $place) {
    $placesByType[$place['type']][] = [
        'id' => (int) $place['id'],
        'label' => $place['code'] . ' — ' . location_display_name($place)
            . ($place['city'] !== '' ? ' (' . $place['city'] . ')' : ''),
    ];
}

$locationId = (int) get_param('location_id', post('location_id', 0));
$location = null;
if ($locationId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM locations WHERE id = ?');
    $stmt->execute([$locationId]);
    $location = $stmt->fetch() ?: null;
}
$placeType = $location['type'] ?? (string) get_param('place_type', 'branch');
if (!isset($types[$placeType])) {
    $placeType = 'branch';
}

function render_place_picker(string $placeType, ?array $location, array $placesByType): void
{
    $selectedId = $location['id'] ?? '';
    ?>
    <div class="card" style="margin-bottom:16px">
        <h2><?= e(t('pick_place')) ?></h2>
        <p class="muted"><?= e(t('pick_place_hint')) ?></p>
        <div class="filters" style="margin-bottom:0">
            <div class="field">
                <label><?= e(t('choose_type')) ?></label>
                <select data-place-type>
                    <?php foreach (location_types() as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $placeType === $key ? 'selected' : '' ?>><?= e(t('screen_' . $key)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field grow">
                <label><?= e(t('choose_place')) ?></label>
                <select data-place-list
                        data-selected="<?= e((string) $selectedId) ?>"
                        data-empty="<?= e(t('choose_place')) ?>"
                        data-places="<?= e(json_encode($placesByType, JSON_UNESCAPED_UNICODE)) ?>">
                    <option value=""><?= e(t('choose_place')) ?></option>
                </select>
            </div>
            <?php
            $addLabels = [];
            foreach (location_types() as $key => $_label) {
                $addLabels[$key] = t('add_' . $key);
            }
            ?>
            <a class="btn btn-line" data-add-place data-add-labels="<?= e(json_encode($addLabels, JSON_UNESCAPED_UNICODE)) ?>" href="<?= e(locations_url($placeType, 'new')) ?>"><?= e(t('add_' . $placeType)) ?></a>
        </div>
        <?php if (empty($placesByType[$placeType])): ?>
            <p class="muted" style="margin-top:12px"><?= e(t('no_places_of_type')) ?>
                <a href="<?= e(locations_url($placeType, 'new')) ?>"><?= e(t('add_first')) ?></a>
            </p>
        <?php endif; ?>
    </div>
    <?php
}

if (!$location) {
    $pageTitle = t('inventory');
    $extraJs = true;
    require __DIR__ . '/includes/header.php';
    echo '<div class="page-head"><div><h1><span class="mark"></span>' . e(t('inventory')) . '</h1>';
    echo '<p>' . e(t('pick_place_hint')) . '</p></div></div>';
    render_place_picker($placeType, null, $placesByType);
    require __DIR__ . '/includes/footer.php';
    exit;
}

function row_is_filled(string $category, array $row): bool
{
    $type = trim((string) ($row['type_model'] ?? ''));
    $qty = (int) ($row['quantity'] ?? 0);
    $ports = trim((string) ($row['ports'] ?? ''));
    $ip = trim((string) ($row['gateway_ip'] ?? ''));
    $user = trim((string) ($row['gateway_user'] ?? ''));
    $pass = trim((string) ($row['gateway_password'] ?? ''));
    $notes = trim((string) ($row['notes'] ?? ''));
    $appendix = parse_appendix($row['appendix'] ?? []);
    if ($category === 'internet') {
        return $type !== '' || $ip !== '' || $user !== '' || $pass !== '' || $notes !== '';
    }
    return $type !== '' || $qty > 0 || $ports !== '' || $notes !== '' || $appendix !== [];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM asset_items WHERE location_id = ?')->execute([$locationId]);
        $insert = $pdo->prepare(
            'INSERT INTO asset_items
                (location_id, category, type_model, quantity, ports, gateway_ip, gateway_user, gateway_password, appendix, notes)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        );
        $posted = $_POST['items'] ?? [];
        if (!is_array($posted)) {
            $posted = [];
        }
        foreach ($categories as $cat => $meta) {
            $rows = $posted[$cat] ?? [];
            if (!is_array($rows)) {
                continue;
            }
            foreach ($rows as $row) {
                if (!is_array($row) || !row_is_filled($cat, $row)) {
                    continue;
                }
                $type = trim((string) ($row['type_model'] ?? ''));
                $qty = (int) ($row['quantity'] ?? 0);
                if ($cat === 'internet' && $qty <= 0) {
                    $qty = 1;
                }
                $ports = ($row['ports'] ?? '') === '' ? null : (int) $row['ports'];
                $appendix = implode(',', parse_appendix($row['appendix'] ?? []));
                $insert->execute([
                    $locationId,
                    $cat,
                    $type,
                    $qty,
                    $ports,
                    trim((string) ($row['gateway_ip'] ?? '')) ?: null,
                    trim((string) ($row['gateway_user'] ?? '')) ?: null,
                    (string) ($row['gateway_password'] ?? '') ?: null,
                    $appendix !== '' ? $appendix : null,
                    trim((string) ($row['notes'] ?? '')) ?: null,
                ]);
            }
        }
        $pdo->prepare('UPDATE locations SET updated_at = NOW() WHERE id = ?')->execute([$locationId]);
        $pdo->commit();
        flash_set('ok', t('saved'));
        redirect('inventory.php?location_id=' . $locationId);
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash_set('err', $e->getMessage());
        redirect('inventory.php?location_id=' . $locationId);
    }
}

$existing = [];
foreach (array_keys($categories) as $cat) {
    $existing[$cat] = [];
}
$itemsStmt = $pdo->prepare('SELECT * FROM asset_items WHERE location_id = ? ORDER BY id');
$itemsStmt->execute([$locationId]);
foreach ($itemsStmt as $item) {
    $existing[$item['category']][] = $item;
}

function blank_item(): array
{
    return [
        'type_model' => '',
        'quantity' => '',
        'ports' => '',
        'gateway_ip' => '',
        'gateway_user' => '',
        'gateway_password' => '',
        'appendix' => '',
        'notes' => '',
    ];
}

function render_item_row(string $cat, array $meta, array $item, $index): void
{
    $name = 'items[' . $cat . '][' . $index . ']';
    $fields = $meta['fields'];
    echo '<tr>';
    if (in_array('type_model', $fields, true)) {
        echo '<td><input name="' . e($name) . '[type_model]" value="' . e($item['type_model'] ?? '') . '" placeholder="' . e(t('type_model')) . '"></td>';
    }
    if (in_array('quantity', $fields, true)) {
        echo '<td style="width:90px"><input name="' . e($name) . '[quantity]" type="number" min="0" value="' . e((string) ($item['quantity'] ?? '')) . '"></td>';
    }
    if (in_array('ports', $fields, true)) {
        echo '<td style="width:90px"><input name="' . e($name) . '[ports]" type="number" min="0" value="' . e((string) ($item['ports'] ?? '')) . '"></td>';
    }
    if (in_array('gateway_ip', $fields, true)) {
        echo '<td><input name="' . e($name) . '[gateway_ip]" value="' . e($item['gateway_ip'] ?? '') . '" placeholder="192.168.1.1"></td>';
    }
    if (in_array('gateway_user', $fields, true)) {
        echo '<td><input name="' . e($name) . '[gateway_user]" value="' . e($item['gateway_user'] ?? '') . '"></td>';
    }
    if (in_array('gateway_password', $fields, true)) {
        echo '<td><input name="' . e($name) . '[gateway_password]" value="' . e($item['gateway_password'] ?? '') . '"></td>';
    }
    if (in_array('appendix', $fields, true)) {
        $selected = parse_appendix($item['appendix'] ?? '');
        echo '<td><div class="checks">';
        foreach (appendix_options() as $key => $label) {
            $checked = in_array($key, $selected, true) ? ' checked' : '';
            echo '<label><input type="checkbox" name="' . e($name) . '[appendix][]" value="' . e($key) . '"' . $checked . '> ' . e(t($label)) . '</label>';
        }
        echo '</div></td>';
    }
    if (in_array('notes', $fields, true)) {
        echo '<td><input name="' . e($name) . '[notes]" value="' . e($item['notes'] ?? '') . '"></td>';
    }
    echo '<td style="width:70px"><button type="button" class="btn btn-sm btn-line" data-remove-row>' . e(t('remove')) . '</button></td>';
    echo '</tr>';
}

function render_head(array $fields): void
{
    echo '<tr>';
    if (in_array('type_model', $fields, true)) echo '<th>' . e(t('type_model')) . '</th>';
    if (in_array('quantity', $fields, true)) echo '<th>' . e(t('quantity')) . '</th>';
    if (in_array('ports', $fields, true)) echo '<th>' . e(t('ports')) . '</th>';
    if (in_array('gateway_ip', $fields, true)) echo '<th>' . e(t('gateway_ip')) . '</th>';
    if (in_array('gateway_user', $fields, true)) echo '<th>' . e(t('gateway_user')) . '</th>';
    if (in_array('gateway_password', $fields, true)) echo '<th>' . e(t('gateway_password')) . '</th>';
    if (in_array('appendix', $fields, true)) echo '<th>' . e(t('appendix')) . '</th>';
    if (in_array('notes', $fields, true)) echo '<th>' . e(t('notes')) . '</th>';
    echo '<th></th></tr>';
}

$pageTitle = t('inventory');
$extraJs = true;
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div>
        <h1><span class="mark"></span><?= e(t('inventory_for', ['name' => location_display_name($location)])) ?></h1>
        <p><?= e($location['code']) ?> · <?= e(t('type_' . $location['type'])) ?> · <?= e($location['city']) ?> — <?= e(t('inventory_hint')) ?></p>
    </div>
    <a class="btn btn-line" href="<?= e(locations_url($placeType)) ?>"><?= e(t('screen_' . $placeType)) ?></a>
</div>
<?php render_place_picker($placeType, $location, $placesByType); ?>

<noscript><p class="flash flash-err"><?= e(t('need_js')) ?></p></noscript>

<form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="location_id" value="<?= (int) $locationId ?>">

    <?php foreach ($categories as $cat => $meta): ?>
        <?php
        $rows = $existing[$cat];
        if (!$rows) {
            $rows = [blank_item()];
        }
        $count = 0;
        foreach ($existing[$cat] as $existingRow) {
            $count += (int) ($existingRow['quantity'] ?? 0);
        }
        ?>
        <details class="section" open>
            <summary>
                <span><?= e(t($meta['label'])) ?></span>
                <span class="muted"><?= (int) $count ?></span>
            </summary>
            <div class="body">
                <div class="table-wrap">
                    <table class="data">
                        <thead><?php render_head($meta['fields']); ?></thead>
                        <tbody data-body="<?= e($cat) ?>">
                            <?php foreach ($rows as $i => $item): ?>
                                <?php render_item_row($cat, $meta, $item, $i); ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div style="margin-top:8px">
                    <button type="button" class="btn btn-sm btn-line" data-add-row="<?= e($cat) ?>"><?= e(t('add_row')) ?></button>
                </div>
                <template id="tpl-<?= e($cat) ?>">
                    <?php render_item_row($cat, $meta, blank_item(), '__i__'); ?>
                </template>
            </div>
        </details>
    <?php endforeach; ?>

    <div class="sticky-save">
        <span class="muted"><?= e(t('inventory_hint')) ?></span>
        <button class="btn" type="submit"><?= e(t('save_inventory')) ?></button>
    </div>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
