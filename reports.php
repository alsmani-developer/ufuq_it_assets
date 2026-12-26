<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_login();

$pdo = db();
$categories = asset_categories();
$types = location_types();

$filterType = (string) get_param('type');
$filterLocation = (int) get_param('location_id');
$filterCity = (string) get_param('city');
$filterCategory = (string) get_param('category');
$export = (string) get_param('export');
$printMode = (string) get_param('print') === '1';

$sql = 'SELECT a.*, l.code, l.name_en, l.name_ar, l.type AS location_type, l.city
        FROM asset_items a
        INNER JOIN locations l ON l.id = a.location_id
        WHERE 1=1';
$params = [];
if ($filterType !== '' && isset($types[$filterType])) {
    $sql .= ' AND l.type = ?';
    $params[] = $filterType;
}
if ($filterLocation > 0) {
    $sql .= ' AND l.id = ?';
    $params[] = $filterLocation;
}
if ($filterCity !== '') {
    $sql .= ' AND l.city = ?';
    $params[] = $filterCity;
}
if ($filterCategory !== '' && isset($categories[$filterCategory])) {
    $sql .= ' AND a.category = ?';
    $params[] = $filterCategory;
}
$sql .= ' ORDER BY l.code, a.category, a.id';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$locations = $pdo->query('SELECT id, code, name_en, name_ar FROM locations ORDER BY code')->fetchAll();
$cities = $pdo->query("SELECT DISTINCT city FROM locations WHERE city <> '' ORDER BY city")->fetchAll(PDO::FETCH_COLUMN);

$filterParts = [];
$filterParts[] = ($filterType !== '' && isset($types[$filterType])) ? t('type_' . $filterType) : t('all_types');
if ($filterLocation > 0) {
    foreach ($locations as $loc) {
        if ((int) $loc['id'] === $filterLocation) {
            $filterParts[] = $loc['code'] . ' ' . location_display_name($loc);
            break;
        }
    }
} else {
    $filterParts[] = t('all_locations');
}
$filterParts[] = $filterCity !== '' ? $filterCity : t('all_cities');
$filterParts[] = ($filterCategory !== '' && isset($categories[$filterCategory])) ? t($categories[$filterCategory]['label']) : t('all_categories');
$filterLabel = implode(' · ', $filterParts);

$queryBase = [
    'type' => $filterType,
    'location_id' => $filterLocation ?: '',
    'city' => $filterCity,
    'category' => $filterCategory,
];

$headers = [
    t('code'),
    t('location'),
    t('type'),
    t('city'),
    t('category'),
    t('type_model'),
    t('quantity'),
    t('ports'),
    t('gateway_ip'),
    t('gateway_user'),
    t('gateway_password'),
    t('appendix'),
    t('notes'),
    t('updated'),
];

function report_line(array $row): array
{
    $cats = asset_categories();
    $catLabel = isset($cats[$row['category']]) ? t($cats[$row['category']]['label']) : $row['category'];
    return [
        $row['code'],
        location_display_name($row),
        t('type_' . $row['location_type']),
        $row['city'],
        $catLabel,
        $row['type_model'],
        $row['quantity'],
        $row['ports'] ?? '',
        $row['gateway_ip'] ?? '',
        $row['gateway_user'] ?? '',
        $row['gateway_password'] ?? '',
        format_appendix(parse_appendix($row['appendix'] ?? '')),
        $row['notes'] ?? '',
        $row['updated_at'],
    ];
}

/**
 * Readable export layout: a summary, then one block per location.
 */
function csv_report_lines(array $rows, string $filterLabel): array
{
    $categories = asset_categories();

    $places = [];
    foreach ($rows as $row) {
        $id = $row['location_id'];
        if (!isset($places[$id])) {
            $places[$id] = ['info' => $row, 'updated' => '', 'total' => 0, 'items' => []];
        }
        $places[$id]['updated'] = max($places[$id]['updated'], (string) $row['updated_at']);
        $places[$id]['total'] += (int) $row['quantity'];
        $places[$id]['items'][$row['category']][] = $row;
    }

    // Optional columns appear only when at least one row has a value.
    $optional = [];
    foreach (['ports', 'gateway_ip', 'gateway_user', 'gateway_password', 'appendix'] as $field) {
        foreach ($rows as $row) {
            if ((string) ($row[$field] ?? '') !== '') {
                $optional[] = $field;
                break;
            }
        }
    }

    $lines = [
        [t('csv_title')],
        [t('csv_title_ar')],
        // One cell each, so Excel does not show a narrow date column as ####.
        [t('generated') . ': ' . date('Y-m-d H:i')],
        [t('filters') . ': ' . $filterLabel],
        [],
    ];

    if (count($places) > 1) {
        $lines[] = [t('code'), t('location'), t('total_items')];
        foreach ($places as $place) {
            $lines[] = [$place['info']['code'], location_display_name($place['info']), $place['total']];
        }
        $lines[] = ['', t('total_items'), array_sum(array_column($places, 'total'))];
        $lines[] = [];
    }

    foreach ($places as $place) {
        $info = $place['info'];
        $lines[] = [
            $info['code'] . ' — ' . location_display_name($info),
            implode(' · ', array_filter([t('type_' . $info['location_type']), $info['city']])),
            t('updated') . ': ' . substr($place['updated'], 0, 10),
        ];

        $head = [t('category'), t('type_model'), t('quantity'), t('notes')];
        foreach ($optional as $field) {
            $head[] = t($field);
        }
        $lines[] = $head;

        // Follow the same category order as the inventory screen.
        $order = array_unique(array_merge(array_keys($categories), array_keys($place['items'])));
        foreach ($order as $category) {
            foreach ($place['items'][$category] ?? [] as $i => $row) {
                $label = isset($categories[$category]) ? t($categories[$category]['label']) : $category;
                $line = [$i === 0 ? $label : '', $row['type_model'], $row['quantity'], $row['notes'] ?? ''];
                foreach ($optional as $field) {
                    $line[] = $field === 'appendix'
                        ? format_appendix(parse_appendix($row['appendix'] ?? ''))
                        : ($row[$field] ?? '');
                }
                $lines[] = $line;
            }
        }

        $lines[] = [t('total_items'), '', $place['total']];
        $lines[] = [];
    }

    return $lines;
}

if ($export === 'csv') {
    // Excel splits UTF-16LE tab-separated files into columns on any regional
    // setting, and keeps Arabic text readable.
    $buffer = fopen('php://temp', 'w+');
    foreach (csv_report_lines($rows, $filterLabel) as $line) {
        fputcsv($buffer, $line, "\t", '"', '');
    }
    rewind($buffer);
    $csv = "\xFF\xFE" . mb_convert_encoding(stream_get_contents($buffer), 'UTF-16LE', 'UTF-8');
    fclose($buffer);

    $filename = 'UFUQ-IT-Assets-' . date('Ymd-His') . '.csv';
    header('Content-Type: text/csv; charset=utf-16le');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($csv));
    echo $csv;
    exit;
}

$pageTitle = t('reports_title');
$printPage = $printMode;
require __DIR__ . '/includes/header.php';

if ($printMode):
?>
<div class="print-head">
    <img src="assets/img/logo.jpg" alt="UFUQ">
    <div>
        <h1 style="margin:0">UFUQ / أفق</h1>
        <strong><?= e(t('csv_title')) ?></strong><br>
        <span><?= e(t('csv_title_ar')) ?></span>
        <div class="print-meta">
            <?= e(t('generated')) ?>: <?= e(date('Y-m-d H:i')) ?><br>
            <?= e(t('filters')) ?>: <?= e($filterLabel) ?>
        </div>
    </div>
</div>
<p class="no-print"><button class="btn" type="button" onclick="window.print()"><?= e(t('print_report')) ?></button>
    <a class="btn btn-line" href="reports.php?<?= e(http_build_query($queryBase)) ?>"><?= e(t('cancel')) ?></a>
</p>
<?php else: ?>
<div class="page-head">
    <div>
        <h1><span class="mark"></span><?= e(t('reports_title')) ?></h1>
        <p><?= e(t('reports_hint')) ?></p>
    </div>
</div>
<form class="filters card" method="get">
    <div class="field">
        <label><?= e(t('type')) ?></label>
        <select name="type">
            <option value=""><?= e(t('all_types')) ?></option>
            <?php foreach ($types as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= $filterType === $key ? 'selected' : '' ?>><?= e(t($label)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field grow">
        <label><?= e(t('location')) ?></label>
        <select name="location_id">
            <option value=""><?= e(t('all_locations')) ?></option>
            <?php foreach ($locations as $loc): ?>
                <option value="<?= (int) $loc['id'] ?>" <?= $filterLocation === (int) $loc['id'] ? 'selected' : '' ?>>
                    <?= e($loc['code']) ?> — <?= e(location_display_name($loc)) ?>
                </option>
            <?php endforeach; ?>
        </select>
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
    <div class="field">
        <label><?= e(t('category')) ?></label>
        <select name="category">
            <option value=""><?= e(t('all_categories')) ?></option>
            <?php foreach ($categories as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= $filterCategory === $key ? 'selected' : '' ?>><?= e(t($meta['label'])) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button class="btn" type="submit"><?= e(t('apply')) ?></button>
    <a class="btn btn-line" href="reports.php"><?= e(t('reset')) ?></a>
    <a class="btn" href="reports.php?<?= e(http_build_query($queryBase + ['export' => 'csv'])) ?>"><?= e(t('download_csv')) ?></a>
    <a class="btn btn-line" href="reports.php?<?= e(http_build_query($queryBase + ['print' => '1'])) ?>"><?= e(t('print_report')) ?></a>
</form>
<?php endif; ?>

<div class="card">
    <h2><?= e(t('preview')) ?> <span class="muted"><?= count($rows) ?></span></h2>
    <?php if (!$rows): ?>
        <p class="muted"><?= e(t('no_data')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <?php foreach ($headers as $h): ?>
                            <th><?= e($h) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <?php foreach (report_line($row) as $cell): ?>
                            <td><?= e((string) $cell) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
