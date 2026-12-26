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
 * Excel report layout: a summary, then one block per location.
 *
 * @return array{0: array, 1: array, 2: array} rows, column widths, merged ranges
 */
function report_sheet(array $rows, string $filterLabel): array
{
    $categories = asset_categories();
    $cells = function (array $values, int $style, int $numberStyle = XLSX_PLAIN): array {
        $line = [];
        foreach ($values as $i => $value) {
            // The third column holds quantities and is centered.
            $line[] = [$value, $i === 2 && $numberStyle !== XLSX_PLAIN ? $numberStyle : $style];
        }
        return $line;
    };

    $places = [];
    foreach ($rows as $row) {
        $id = $row['location_id'];
        if (!isset($places[$id])) {
            $places[$id] = ['info' => $row, 'updated' => '', 'total' => 0, 'items' => []];
        }
        $places[$id]['updated'] = max($places[$id]['updated'], (string) $row['updated_at']);
        $places[$id]['total'] += (int) $row['quantity'];
        $places[$id]['items'][] = $row;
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

    $head = [t('category'), t('type_model'), t('quantity'), t('notes')];
    foreach ($optional as $field) {
        $head[] = t($field);
    }
    $widths = array_merge([26.7, 34.7, 11.7, 24.7], array_fill(0, count($optional), 18.7));
    $lastColumn = chr(64 + count($head));
    $merges = [];

    $sheet = [
        [[t('csv_title'), XLSX_TITLE]],
        [[t('csv_title_ar'), XLSX_PLAIN]],
        [[t('generated') . ': ' . date('Y-m-d H:i'), XLSX_PLAIN]],
    ];
    if ($filterLabel !== '') {
        $sheet[] = [[t('filters') . ': ' . $filterLabel, XLSX_PLAIN]];
    }
    $sheet[] = [];

    $sheet[] = $cells([t('code'), t('location'), t('quantity')], XLSX_HEAD, XLSX_HEAD_NUM);
    foreach ($places as $place) {
        $sheet[] = $cells(
            [(string) $place['info']['code'], location_display_name($place['info']), $place['total']],
            XLSX_CELL,
            XLSX_CELL_NUM
        );
    }
    $sheet[] = $cells(['', t('total'), array_sum(array_column($places, 'total'))], XLSX_TOTAL, XLSX_TOTAL_NUM);
    $sheet[] = [];

    foreach ($places as $place) {
        $info = $place['info'];
        $type = implode(' - ', array_filter([t('type_' . $info['location_type']), $info['city']]));
        $title = $info['code'] . ' — ' . location_display_name($info)
            . '   |   ' . $type
            . '   |   ' . t('updated') . ': ' . substr($place['updated'], 0, 10);

        $sheet[] = $cells(array_pad([$title], count($head), ''), XLSX_BAND);
        $merges[] = 'A' . count($sheet) . ':' . $lastColumn . count($sheet);
        $sheet[] = $cells($head, XLSX_HEAD, XLSX_HEAD_NUM);

        $previous = null;
        foreach ($place['items'] as $row) {
            $category = $row['category'];
            $label = isset($categories[$category]) ? t($categories[$category]['label']) : $category;
            $values = [
                $category === $previous ? '' : $label,
                (string) $row['type_model'],
                (int) $row['quantity'],
                (string) ($row['notes'] ?? ''),
            ];
            foreach ($optional as $field) {
                $values[] = $field === 'appendix'
                    ? format_appendix(parse_appendix($row['appendix'] ?? ''))
                    : (string) ($row[$field] ?? '');
            }
            $sheet[] = $cells($values, XLSX_CELL, XLSX_CELL_NUM);
            $previous = $category;
        }

        $sheet[] = $cells(
            array_pad([t('total'), '', $place['total']], count($head), ''),
            XLSX_TOTAL,
            XLSX_TOTAL_NUM
        );
        $sheet[] = [];
    }

    return [$sheet, $widths, $merges];
}

if ($export === 'xlsx') {
    require __DIR__ . '/includes/xlsx.php';
    $isFiltered = array_filter($queryBase) !== [];
    [$sheet, $widths, $merges] = report_sheet($rows, $isFiltered ? $filterLabel : '');
    $file = xlsx_build($sheet, $widths, $merges, is_rtl());

    $filename = 'UFUQ-IT-Assets-' . date('Ymd-His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($file));
    echo $file;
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
    <a class="btn" href="reports.php?<?= e(http_build_query($queryBase + ['export' => 'xlsx'])) ?>"><?= e(t('download_excel')) ?></a>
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
