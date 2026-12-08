<?php

declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use AmuleStats\Formatter;
use AmuleStats\I18n;
use AmuleStats\KnownMetParser;
use AmuleStats\StatsAnalyzer;

// Detect & persist locale (?lang= -> cookie -> Accept-Language -> en)
$queryLang = isset($_GET['lang']) ? (string) $_GET['lang'] : null;
$cookieLang = isset($_COOKIE['amule_stats_lang']) ? (string) $_COOKIE['amule_stats_lang'] : null;
$acceptLang = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? (string) $_SERVER['HTTP_ACCEPT_LANGUAGE'] : null;
$locale = I18n::detectForWeb($queryLang, $cookieLang, $acceptLang);

if ($queryLang !== null && I18n::normalizeLocale($queryLang) !== null && !headers_sent()) {
    setcookie('amule_stats_lang', $locale, [
        'expires' => time() + 86400 * 365,
        'path' => '/',
        'samesite' => 'Lax',
    ]);
}

$knownMetPath = resolveKnownMetPath();

$parseError = null;
$meta = null;
$allFiles = [];

try {
    $parser = new KnownMetParser();
    $parsed = $parser->parse($knownMetPath);
    $meta = $parsed['meta'];
    $allFiles = $parsed['files'];
} catch (Throwable $e) {
    $parseError = $e->getMessage();
}

// Read query parameters
$filters = [
    'q' => (string) ($_GET['q'] ?? ''),
    'regex' => !empty($_GET['regex']),
    'search_alt' => true,
    'category' => (string) ($_GET['category'] ?? ''),
    'ext' => (string) ($_GET['ext'] ?? ''),
    'priority' => (string) ($_GET['priority'] ?? ''),
    'activity' => (string) ($_GET['activity'] ?? 'all'),
    'year' => (string) ($_GET['year'] ?? ''),
    'min_size_mb' => (string) ($_GET['min_size_mb'] ?? ''),
    'max_size_mb' => (string) ($_GET['max_size_mb'] ?? ''),
    'min_ratio' => (string) ($_GET['min_ratio'] ?? ''),
    'min_uploaded_mb' => (string) ($_GET['min_uploaded_mb'] ?? ''),
];

$sort = (string) ($_GET['sort'] ?? 'transferred');
$dir = strtolower((string) ($_GET['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 100);
if (!in_array($perPage, [50, 100, 250, 500, 2000], true)) {
    $perPage = 100;
}
$activeTab = (string) ($_GET['tab'] ?? 'files');
if (!in_array($activeTab, ['files', 'analytics', 'rankings'], true)) {
    $activeTab = 'files';
}

$isFiltered = $filters['q'] !== ''
    || $filters['category'] !== ''
    || $filters['ext'] !== ''
    || $filters['priority'] !== ''
    || ($filters['activity'] !== '' && $filters['activity'] !== 'all')
    || $filters['year'] !== ''
    || $filters['min_size_mb'] !== ''
    || $filters['max_size_mb'] !== ''
    || $filters['min_ratio'] !== ''
    || $filters['min_uploaded_mb'] !== '';

$facets = StatsAnalyzer::extractFacets($allFiles);
$filteredResult = StatsAnalyzer::filter($allFiles, $filters);
$filterError = $filteredResult['error'];
$filteredFiles = StatsAnalyzer::sort($filteredResult['files'], $sort, $dir);

$stats = StatsAnalyzer::analyze($filteredFiles, $isFiltered ? $allFiles : null);

// Handle exports
$export = (string) ($_GET['export'] ?? '');
if ($parseError === null && $export === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="amule-stats-' . date('Ymd-His') . '.json"');
    echo json_encode([
        'locale' => $locale,
        'meta' => $meta,
        'filters' => $filters,
        'stats' => $stats,
        'files' => $filteredFiles,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($parseError === null && $export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="amule-stats-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'wb');
    if ($out !== false) {
        // UTF-8 BOM for Excel compatibility
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            I18n::t('csv.name'),
            I18n::t('csv.ext'),
            I18n::t('csv.category'),
            I18n::t('csv.size'),
            I18n::t('csv.uploaded'),
            I18n::t('csv.ratio'),
            I18n::t('csv.requests'),
            I18n::t('csv.accepted'),
            I18n::t('csv.accept_rate'),
            I18n::t('csv.priority'),
            I18n::t('csv.date'),
            I18n::t('csv.hash_md4'),
            I18n::t('csv.hash_aich'),
            I18n::t('csv.ed2k'),
        ]);
        foreach ($filteredFiles as $f) {
            fputcsv($out, [
                $f['name'],
                $f['extension_label'],
                $f['category_label'],
                $f['size'],
                $f['transferred'],
                round((float) $f['ratio'], 4),
                $f['requested'],
                $f['accepted'],
                round((float) $f['accept_rate'], 4),
                $f['priority_label'],
                Formatter::date((int) $f['date']),
                $f['hash'],
                $f['aich_hash'],
                $f['ed2k_link'],
            ]);
        }
        fclose($out);
    }
    exit;
}

// Pagination
$totalAll = count($allFiles);
$totalFiltered = count($filteredFiles);
$totalPages = max(1, (int) ceil($totalFiltered / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$pageFiles = array_slice($filteredFiles, $offset, $perPage);

$maxUploadedInView = 0;
foreach ($pageFiles as $pf) {
    if ($pf['transferred'] > $maxUploadedInView) {
        $maxUploadedInView = (int) $pf['transferred'];
    }
}

$queryText = $filters['q'];
$useRegex = (bool) $filters['regex'];

// Partial HTML response for live AJAX filtering
if (!empty($_GET['partial'])) {
    header('Content-Type: text/html; charset=utf-8');
    if ($parseError !== null) {
        echo '<div class="error-banner">' . Formatter::escape($parseError) . '</div>';
    } else {
        require __DIR__ . '/templates/dashboard_content.php';
    }
    exit;
}

$activityOptions = [
    'all' => I18n::t('activity.all'),
    'shared' => I18n::t('activity.shared'),
    'unshared' => I18n::t('activity.unshared'),
    'ratio_1' => I18n::t('activity.ratio_1'),
    'ratio_5' => I18n::t('activity.ratio_5'),
    'requested_no_upload' => I18n::t('activity.requested_no_upload'),
    'large' => I18n::t('activity.large'),
    'huge' => I18n::t('activity.huge'),
];

$baseParams = $_GET;
unset($baseParams['partial'], $baseParams['export']);
?>
<!DOCTYPE html>
<html lang="<?= Formatter::escape(I18n::htmlLang()) ?>" data-copied-text="<?= Formatter::escape(I18n::t('btn.copied')) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Formatter::escape(I18n::t('app.page_title')) ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="container">
    <header class="topbar">
        <div class="brand">
            <div class="brand-icon">μ</div>
            <div>
                <h1><?= Formatter::escape(I18n::t('app.title')) ?></h1>
                <?php if ($meta !== null): ?>
                    <div class="brand-meta">
                        <span><strong>known.met</strong> (<?= Formatter::escape($meta['version_hex']) ?>)</span>
                        <span><?= Formatter::escape(I18n::t('meta.files', ['count' => Formatter::number($meta['parsed_records'])])) ?></span>
                        <span><?= Formatter::bytes($meta['file_size']) ?></span>
                        <span><?= Formatter::escape(I18n::t('meta.updated', ['date' => Formatter::date($meta['modified_at'])])) ?></span>
                        <span><?= Formatter::escape(I18n::t('meta.read_in', ['ms' => Formatter::number($meta['parse_time_ms'], 1)])) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="topbar-actions">
            <div class="lang-switcher" role="group" aria-label="<?= Formatter::escape(I18n::t('lang.label')) ?>">
                <?php foreach (I18n::SUPPORTED as $code => $info): ?>
                    <?php
                    $langParams = $baseParams;
                    $langParams['lang'] = $code;
                    $langHref = '?' . http_build_query($langParams);
                    ?>
                    <a
                        class="lang-btn <?= $locale === $code ? 'active' : '' ?>"
                        href="<?= Formatter::escape($langHref) ?>"
                        data-lang-switch="<?= Formatter::escape($code) ?>"
                        title="<?= Formatter::escape($info['name']) ?>"
                    ><?= Formatter::escape($info['short']) ?></a>
                <?php endforeach; ?>
            </div>
            <a id="export-csv-link" class="btn" href="?export=csv&amp;lang=<?= Formatter::escape($locale) ?>"><?= Formatter::escape(I18n::t('btn.export_csv')) ?></a>
            <a id="export-json-link" class="btn" href="?export=json&amp;lang=<?= Formatter::escape($locale) ?>"><?= Formatter::escape(I18n::t('btn.export_json')) ?></a>
            <a class="btn btn-ghost" href="?lang=<?= Formatter::escape($locale) ?>"><?= Formatter::escape(I18n::t('btn.reload')) ?></a>
        </div>
    </header>

    <?php if ($parseError !== null): ?>
        <div class="error-banner">
            <strong><?= Formatter::escape(I18n::t('err.read_failed_title')) ?></strong> <?= Formatter::escape($parseError) ?><br>
            <small><?= Formatter::escape(I18n::t('err.read_failed_hint', ['path' => $knownMetPath])) ?></small>
        </div>
    <?php else: ?>
        <form id="filter-form" class="filter-panel" method="get" action="">
            <input type="hidden" name="lang" value="<?= Formatter::escape($locale) ?>">
            <input type="hidden" name="sort" value="<?= Formatter::escape($sort) ?>">
            <input type="hidden" name="dir" value="<?= Formatter::escape($dir) ?>">
            <input type="hidden" name="page" value="<?= $page ?>">
            <input type="hidden" name="per_page" value="<?= $perPage ?>">
            <input type="hidden" name="activity" value="<?= Formatter::escape($filters['activity']) ?>">

            <div class="search-row">
                <div class="search-box">
                    <span class="search-icon">🔍</span>
                    <input
                        id="q-input"
                        type="text"
                        name="q"
                        value="<?= Formatter::escape($filters['q']) ?>"
                        placeholder="<?= Formatter::escape(I18n::t('search.placeholder')) ?>"
                        autocomplete="off"
                    >
                    <button type="button" id="clear-q-btn" class="search-clear" title="<?= Formatter::escape(I18n::t('search.clear_title')) ?>">✕</button>
                </div>

                <label class="checkbox-pill" title="<?= Formatter::escape(I18n::t('search.regex_title')) ?>">
                    <input type="checkbox" name="regex" value="1" <?= $filters['regex'] ? 'checked' : '' ?>>
                    <?= Formatter::escape(I18n::t('search.regex_label')) ?>
                </label>

                <button type="submit" class="btn btn-primary"><?= Formatter::escape(I18n::t('btn.filter')) ?></button>
                <button type="button" id="reset-filters-btn" class="btn btn-ghost"><?= Formatter::escape(I18n::t('btn.clear')) ?></button>
            </div>

            <div class="search-hint">
                <?= I18n::t('search.hint_html') ?>
            </div>

            <div class="chips-row">
                <?php foreach ($activityOptions as $val => $label): ?>
                    <button
                        type="button"
                        class="chip <?= $filters['activity'] === $val ? 'active' : '' ?>"
                        data-activity="<?= Formatter::escape($val) ?>"
                    ><?= Formatter::escape($label) ?></button>
                <?php endforeach; ?>
            </div>

            <div class="facets-row">
                <div class="field">
                    <label for="f-category"><?= Formatter::escape(I18n::t('facet.category')) ?></label>
                    <select id="f-category" name="category">
                        <option value=""><?= Formatter::escape(I18n::t('facet.all_f')) ?></option>
                        <?php foreach ($facets['categories'] as $cat => $cnt): ?>
                            <option value="<?= Formatter::escape($cat) ?>" <?= $filters['category'] === $cat ? 'selected' : '' ?>>
                                <?= Formatter::escape(I18n::categoryLabel($cat)) ?> (<?= Formatter::number($cnt) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="f-ext"><?= Formatter::escape(I18n::t('facet.ext')) ?></label>
                    <select id="f-ext" name="ext">
                        <option value=""><?= Formatter::escape(I18n::t('facet.all_f')) ?></option>
                        <?php foreach ($facets['extensions'] as $ext => $cnt): ?>
                            <option value="<?= Formatter::escape($ext) ?>" <?= $filters['ext'] === $ext ? 'selected' : '' ?>>
                                <?= Formatter::escape(I18n::extensionOptionLabel($ext)) ?> (<?= Formatter::number($cnt) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="f-priority"><?= Formatter::escape(I18n::t('facet.priority')) ?></label>
                    <select id="f-priority" name="priority">
                        <option value=""><?= Formatter::escape(I18n::t('facet.all_f')) ?></option>
                        <?php foreach ($facets['priorities'] as $prioId => $info): ?>
                            <option value="<?= $prioId ?>" <?= $filters['priority'] === (string) $prioId ? 'selected' : '' ?>>
                                <?= Formatter::escape($info['label']) ?> (<?= Formatter::number($info['count']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="f-year"><?= Formatter::escape(I18n::t('facet.year')) ?></label>
                    <select id="f-year" name="year">
                        <option value=""><?= Formatter::escape(I18n::t('facet.all_m')) ?></option>
                        <?php foreach ($facets['years'] as $yr => $cnt): ?>
                            <option value="<?= Formatter::escape((string) $yr) ?>" <?= $filters['year'] === (string) $yr ? 'selected' : '' ?>>
                                <?= Formatter::escape((string) $yr) ?> (<?= Formatter::number($cnt) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="f-min-ratio"><?= Formatter::escape(I18n::t('facet.min_ratio')) ?></label>
                    <input id="f-min-ratio" type="number" step="0.1" min="0" name="min_ratio" value="<?= Formatter::escape($filters['min_ratio']) ?>" placeholder="<?= Formatter::escape(I18n::t('facet.min_ratio_placeholder')) ?>">
                </div>

                <div class="field">
                    <label for="f-min-up"><?= Formatter::escape(I18n::t('facet.min_uploaded')) ?></label>
                    <input id="f-min-up" type="number" step="10" min="0" name="min_uploaded_mb" value="<?= Formatter::escape($filters['min_uploaded_mb']) ?>" placeholder="<?= Formatter::escape(I18n::t('facet.min_uploaded_placeholder')) ?>">
                </div>
            </div>
        </form>

        <main id="dashboard-content">
            <?php require __DIR__ . '/templates/dashboard_content.php'; ?>
        </main>
    <?php endif; ?>
</div>

<script src="assets/app.js"></script>
</body>
</html>
