<?php

declare(strict_types=1);

use AmuleStats\Formatter;
use AmuleStats\I18n;

/**
 * Expected variables:
 * @var array<string, mixed> $stats
 * @var list<array<string, mixed>> $pageFiles
 * @var int $totalFiltered
 * @var int $totalAll
 * @var int $page
 * @var int $perPage
 * @var int $totalPages
 * @var string $sort
 * @var string $dir
 * @var string $activeTab
 * @var bool $isFiltered
 * @var ?string $filterError
 * @var string $queryText
 * @var bool $useRegex
 * @var int $maxUploadedInView
 */

$s = $stats['summary'];
$pareto = $stats['pareto'];
$hl = $stats['highlights'];
$bd = $stats['breakdowns'];
$rk = $stats['rankings'];
$shareGlobal = $stats['share_of_global'];

$highlightName = static function (string $name) use ($queryText, $useRegex): string {
    $escaped = Formatter::escape($name);
    if ($queryText === '') {
        return $escaped;
    }
    if ($useRegex) {
        $pat = '/' . str_replace('/', '\/', $queryText) . '/iu';
        if (@preg_match($pat, '') !== false) {
            return (string) preg_replace($pat, '<mark class="hl">$0</mark>', $escaped);
        }
        return $escaped;
    }
    $terms = [];
    if (preg_match_all('/(-?)"([^"]+)"|(\S+)/u', $queryText, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            if ($m[2] !== '' && $m[1] !== '-') {
                $terms[] = $m[2];
            } elseif (isset($m[3]) && $m[3] !== '' && !str_starts_with($m[3], '-') && !in_array($m[3], ['|', 'OR'], true)) {
                $terms[] = $m[3];
            }
        }
    }
    if ($terms === []) {
        return $escaped;
    }
    $quoted = array_map(static fn (string $t): string => preg_quote(Formatter::escape($t), '/'), $terms);
    return (string) preg_replace('/(' . implode('|', $quoted) . ')/iu', '<mark class="hl">$1</mark>', $escaped);
};

$ratioBadgeClass = static function (float $ratio, int $transferred): string {
    if ($transferred <= 0) {
        return 'badge-ratio-0';
    }
    if ($ratio < 1.0) {
        return 'badge-ratio-low';
    }
    if ($ratio < 5.0) {
        return 'badge-ratio-good';
    }
    return 'badge-ratio-super';
};

$prioBadgeClass = static function (int $priority): string {
    return match ($priority) {
        6 => 'badge-prio-ps',
        3 => 'badge-prio-rel',
        default => 'badge-prio-auto',
    };
};

$sortHeader = static function (string $col, string $label, string $extraClass = '') use ($sort, $dir): string {
    $isSorted = $sort === $col;
    $arrow = $isSorted ? ($dir === 'asc' ? ' ▲' : ' ▼') : '';
    $cls = trim('sortable ' . $extraClass . ($isSorted ? ' sorted' : ''));
    return sprintf('<th class="%s" data-sort="%s">%s%s</th>', $cls, Formatter::escape($col), Formatter::escape($label), $arrow);
};
?>

<?php if ($filterError !== null): ?>
    <div class="error-banner">
        <strong><?= Formatter::escape(I18n::t('err.filter_title')) ?></strong> <?= Formatter::escape($filterError) ?>
    </div>
<?php endif; ?>

<?php if ($isFiltered && $shareGlobal !== null): ?>
    <div class="filter-banner">
        <div>
            <?= I18n::t('banner.active_html', [
                'shown' => Formatter::number($totalFiltered),
                'total' => Formatter::number($totalAll),
                'count_pct' => Formatter::percent($shareGlobal['count_pct']),
                'size' => Formatter::bytes($s['total_size']),
                'size_pct' => Formatter::percent($shareGlobal['size_pct']),
                'uploaded' => Formatter::bytes($s['total_transferred']),
                'up_pct' => Formatter::percent($shareGlobal['transferred_pct']),
            ]) ?>
        </div>
        <button type="button" class="btn btn-sm" data-reset-all><?= Formatter::escape(I18n::t('btn.clear_filters')) ?></button>
    </div>
<?php endif; ?>

<!-- KPI Grid -->
<section class="kpi-grid">
    <div class="kpi-card">
        <span class="kpi-label"><?= Formatter::escape(I18n::t('kpi.files')) ?></span>
        <span class="kpi-value"><?= Formatter::number($s['count']) ?></span>
        <span class="kpi-sub">
            <?= Formatter::escape(I18n::t('kpi.files_sub', [
                'active' => Formatter::number($s['shared_count']),
                'pct' => Formatter::percent($s['shared_pct']),
                'cold' => Formatter::number($s['unshared_count']),
            ])) ?>
        </span>
    </div>

    <div class="kpi-card">
        <span class="kpi-label"><?= Formatter::escape(I18n::t('kpi.library_size')) ?></span>
        <span class="kpi-value"><?= Formatter::bytes($s['total_size']) ?></span>
        <span class="kpi-sub">
            <?= Formatter::escape(I18n::t('kpi.size_sub', [
                'avg' => Formatter::bytes($s['avg_size']),
                'median' => Formatter::bytes($s['median_size']),
            ])) ?>
            <?php if ($s['large_files_count'] > 0): ?>
                <?= Formatter::escape(I18n::t('kpi.gt_4g', ['count' => Formatter::number($s['large_files_count'])])) ?>
            <?php endif; ?>
        </span>
    </div>

    <div class="kpi-card">
        <span class="kpi-label"><?= Formatter::escape(I18n::t('kpi.total_uploaded')) ?></span>
        <span class="kpi-value green"><?= Formatter::bytes($s['total_transferred']) ?></span>
        <span class="kpi-sub">
            <?= Formatter::escape(I18n::t('kpi.cold_space', ['size' => Formatter::bytes($s['unshared_size'])])) ?>
        </span>
    </div>

    <div class="kpi-card">
        <span class="kpi-label"><?= Formatter::escape(I18n::t('kpi.global_ratio')) ?></span>
        <span class="kpi-value accent"><?= Formatter::ratio($s['global_ratio']) ?></span>
        <span class="kpi-sub">
            <?= Formatter::escape(I18n::t('kpi.ratio_sub_1', [
                'avg' => Formatter::ratio($s['avg_ratio']),
                'median' => Formatter::ratio($s['median_ratio']),
            ])) ?><br>
            <?= Formatter::escape(I18n::t('kpi.ratio_sub_2', [
                'ge1' => Formatter::number($s['ratio_ge1_count']),
                'ge1_pct' => Formatter::percent($s['ratio_ge1_pct']),
                'ge5' => Formatter::number($s['ratio_ge5_count']),
            ])) ?>
        </span>
    </div>

    <div class="kpi-card">
        <span class="kpi-label"><?= Formatter::escape(I18n::t('kpi.requests_accept')) ?></span>
        <span class="kpi-value amber"><?= Formatter::percent($s['accept_rate']) ?></span>
        <span class="kpi-sub">
            <?= Formatter::escape(I18n::t('kpi.requests_sub_1', [
                'acc' => Formatter::number($s['total_accepted']),
                'req' => Formatter::number($s['total_requested']),
            ])) ?><br>
            <?= Formatter::escape(I18n::t('kpi.requests_sub_2', [
                'avg' => Formatter::bytes($s['avg_per_accept']),
            ])) ?>
        </span>
    </div>

    <div class="kpi-card">
        <span class="kpi-label"><?= Formatter::escape(I18n::t('kpi.pareto')) ?></span>
        <span class="kpi-value purple"><?= Formatter::percent($pareto['top10_pct']) ?></span>
        <span class="kpi-sub">
            <?= Formatter::escape(I18n::t('kpi.pareto_sub_1', ['top10' => Formatter::percent($pareto['top10_pct'])])) ?><br>
            <?= Formatter::escape(I18n::t('kpi.pareto_sub_2', [
                'f50' => Formatter::number($pareto['files_for_50_pct']),
                'gini' => Formatter::number($pareto['gini'], 2),
            ])) ?>
        </span>
    </div>
</section>

<!-- Tabs -->
<nav class="tabs" role="tablist">
    <button type="button" class="tab-btn <?= $activeTab === 'files' ? 'active' : '' ?>" data-tab="files">
        <?= Formatter::escape(I18n::t('tab.files', ['count' => Formatter::number($totalFiltered)])) ?>
    </button>
    <button type="button" class="tab-btn <?= $activeTab === 'analytics' ? 'active' : '' ?>" data-tab="analytics">
        <?= Formatter::escape(I18n::t('tab.analytics')) ?>
    </button>
    <button type="button" class="tab-btn <?= $activeTab === 'rankings' ? 'active' : '' ?>" data-tab="rankings">
        <?= Formatter::escape(I18n::t('tab.rankings')) ?>
    </button>
</nav>

<!-- TAB 1: FILE LIST -->
<div class="tab-panel <?= $activeTab === 'files' ? 'active' : '' ?>" data-tab-panel="files">
    <div class="card">
        <?php if ($totalFiltered === 0): ?>
            <div class="empty-state">
                <p><?= Formatter::escape(I18n::t('empty.no_matches')) ?></p>
                <button type="button" class="btn" data-reset-all><?= Formatter::escape(I18n::t('btn.reset_filters')) ?></button>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <?= $sortHeader('name', I18n::t('col.file')) ?>
                            <?= $sortHeader('size', I18n::t('col.size'), 'num') ?>
                            <?= $sortHeader('transferred', I18n::t('col.uploaded'), 'num') ?>
                            <?= $sortHeader('ratio', I18n::t('col.ratio'), 'num') ?>
                            <?= $sortHeader('requested', I18n::t('col.requests'), 'num') ?>
                            <?= $sortHeader('accept_rate', I18n::t('col.accept_pct'), 'num') ?>
                            <?= $sortHeader('priority', I18n::t('col.priority')) ?>
                            <?= $sortHeader('date', I18n::t('col.date'), 'num') ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pageFiles as $f): ?>
                            <?php
                            $detailId = 'detail-' . $f['index'];
                            $upPctOfMax = $maxUploadedInView > 0 ? min(100, ($f['transferred'] / $maxUploadedInView) * 100) : 0;
                            ?>
                            <tr class="file-row" data-detail-id="<?= $detailId ?>" title="<?= Formatter::escape(I18n::t('row.click_hint')) ?>">
                                <td class="file-name-cell">
                                    <div class="file-title"><?= $highlightName((string) $f['name']) ?></div>
                                    <div class="file-meta-line">
                                        <span class="badge badge-ext"><?= Formatter::escape((string) $f['extension_label']) ?></span>
                                        <span class="badge badge-cat"><?= Formatter::escape((string) $f['category_label']) ?></span>
                                        <?php if (!empty($f['alt_names'])): ?>
                                            <span><?= Formatter::escape(I18n::t('row.alt_names_badge', ['count' => count($f['alt_names'])])) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="num"><?= Formatter::bytes($f['size']) ?></td>
                                <td class="num">
                                    <strong><?= Formatter::bytes($f['transferred']) ?></strong>
                                    <?php if ($f['transferred'] > 0): ?>
                                        <div class="bar-track micro-bar">
                                            <div class="bar-fill" style="width: <?= number_format($upPctOfMax, 1, '.', '') ?>%"></div>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="num">
                                    <span class="badge <?= $ratioBadgeClass((float) $f['ratio'], (int) $f['transferred']) ?>">
                                        <?= Formatter::ratio((float) $f['ratio']) ?>
                                    </span>
                                </td>
                                <td class="num">
                                    <?= Formatter::number($f['accepted']) ?> / <?= Formatter::number($f['requested']) ?>
                                </td>
                                <td class="num">
                                    <?= $f['requested'] > 0 ? Formatter::percent((float) $f['accept_rate']) : '—' ?>
                                </td>
                                <td>
                                    <span class="badge <?= $prioBadgeClass((int) $f['priority']) ?>">
                                        <?= Formatter::escape((string) $f['priority_label']) ?>
                                    </span>
                                </td>
                                <td class="num"><?= Formatter::date((int) $f['date'], 'Y-m-d') ?></td>
                            </tr>
                            <tr class="detail-row" id="<?= $detailId ?>">
                                <td colspan="8">
                                    <div class="detail-box">
                                        <div class="detail-item">
                                            <strong><?= Formatter::escape(I18n::t('detail.hash_md4')) ?></strong>
                                            <code><?= Formatter::escape((string) $f['hash']) ?></code>
                                        </div>
                                        <?php if ($f['aich_hash'] !== ''): ?>
                                            <div class="detail-item">
                                                <strong><?= Formatter::escape(I18n::t('detail.hash_aich')) ?></strong>
                                                <code><?= Formatter::escape((string) $f['aich_hash']) ?></code>
                                            </div>
                                        <?php endif; ?>
                                        <div class="detail-item">
                                            <strong><?= Formatter::escape(I18n::t('detail.parts_exact')) ?></strong>
                                            <?= Formatter::escape(I18n::t('detail.parts_value', [
                                                'parts' => Formatter::number($f['part_count']),
                                                'bytes' => Formatter::number($f['size']),
                                            ])) ?>
                                        </div>
                                        <div class="detail-item">
                                            <strong><?= Formatter::escape(I18n::t('detail.efficiency')) ?></strong>
                                            <?= Formatter::escape(I18n::t('detail.efficiency_value', [
                                                'per_acc' => Formatter::bytes($f['avg_per_accept']),
                                                'per_req' => Formatter::bytes($f['avg_per_request']),
                                            ])) ?>
                                        </div>
                                        <div class="detail-item">
                                            <strong><?= Formatter::escape(I18n::t('detail.modified_date')) ?></strong>
                                            <?= Formatter::date((int) $f['date']) ?>
                                        </div>
                                        <div class="detail-item">
                                            <strong><?= Formatter::escape(I18n::t('detail.kad_publish')) ?></strong>
                                            <?= Formatter::date((int) $f['kad_publish_src']) ?>
                                        </div>
                                        <?php if (!empty($f['alt_names'])): ?>
                                            <div class="detail-item detail-full">
                                                <strong><?= Formatter::escape(I18n::t('detail.alt_names')) ?></strong>
                                                <?= Formatter::escape(implode(' · ', $f['alt_names'])) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($f['media'])): ?>
                                            <div class="detail-item detail-full">
                                                <strong><?= Formatter::escape(I18n::t('detail.media')) ?></strong>
                                                <?= Formatter::escape(json_encode($f['media'], JSON_UNESCAPED_UNICODE) ?: '') ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="detail-item detail-full">
                                            <strong><?= Formatter::escape(I18n::t('detail.ed2k_link')) ?></strong>
                                            <div class="ed2k-row">
                                                <input type="text" class="ed2k-input" readonly value="<?= Formatter::escape((string) $f['ed2k_link']) ?>">
                                                <button type="button" class="btn btn-sm" data-copy="<?= Formatter::escape((string) $f['ed2k_link']) ?>"><?= Formatter::escape(I18n::t('btn.copy_ed2k')) ?></button>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="pagination-bar">
                <div>
                    <?php
                    $from = ($page - 1) * $perPage + 1;
                    $to = min($totalFiltered, $page * $perPage);
                    ?>
                    <?= I18n::t('page.showing_html', [
                        'from' => Formatter::number($from),
                        'to' => Formatter::number($to),
                        'total' => Formatter::number($totalFiltered),
                    ]) ?>
                    <label>
                        <?= Formatter::escape(I18n::t('page.per_page')) ?>
                        <select data-per-page style="background: var(--bg-input); color: var(--text); border: 1px solid var(--border); border-radius: 6px; padding: 3px 6px;">
                            <?php foreach ([50, 100, 250, 500, 2000] as $opt): ?>
                                <option value="<?= $opt ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt === 2000 ? Formatter::escape(I18n::t('page.all_up_to')) : $opt ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <?php if ($totalPages > 1): ?>
                    <div class="page-buttons">
                        <button type="button" class="btn btn-sm" data-page="1" <?= $page <= 1 ? 'disabled' : '' ?>>«</button>
                        <button type="button" class="btn btn-sm" data-page="<?= max(1, $page - 1) ?>" <?= $page <= 1 ? 'disabled' : '' ?>><?= Formatter::escape(I18n::t('page.prev')) ?></button>
                        <span style="padding: 0 8px;"><?= I18n::t('page.of_html', ['page' => $page, 'total' => $totalPages]) ?></span>
                        <button type="button" class="btn btn-sm" data-page="<?= min($totalPages, $page + 1) ?>" <?= $page >= $totalPages ? 'disabled' : '' ?>><?= Formatter::escape(I18n::t('page.next')) ?></button>
                        <button type="button" class="btn btn-sm" data-page="<?= $totalPages ?>" <?= $page >= $totalPages ? 'disabled' : '' ?>>»</button>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- TAB 2: ANALYTICS & DISTRIBUTIONS -->
<div class="tab-panel <?= $activeTab === 'analytics' ? 'active' : '' ?>" data-tab-panel="analytics">
    <?php if ($s['count'] > 0): ?>
        <div class="highlights-grid">
            <?php if ($hl['most_uploaded']): ?>
                <div class="highlight-card">
                    <div class="hl-tag"><?= Formatter::escape(I18n::t('hl.most_uploaded')) ?></div>
                    <div class="hl-val"><?= Formatter::bytes($hl['most_uploaded']['transferred']) ?></div>
                    <div class="hl-name"><?= Formatter::escape($hl['most_uploaded']['name']) ?></div>
                </div>
            <?php endif; ?>
            <?php if ($hl['highest_ratio']): ?>
                <div class="highlight-card">
                    <div class="hl-tag"><?= Formatter::escape(I18n::t('hl.highest_ratio')) ?></div>
                    <div class="hl-val"><?= Formatter::ratio((float) $hl['highest_ratio']['ratio']) ?></div>
                    <div class="hl-name"><?= Formatter::escape($hl['highest_ratio']['name']) ?></div>
                </div>
            <?php endif; ?>
            <?php if ($hl['most_requested']): ?>
                <div class="highlight-card">
                    <div class="hl-tag"><?= Formatter::escape(I18n::t('hl.most_requested')) ?></div>
                    <div class="hl-val"><?= Formatter::escape(I18n::t('hl.requests_val', ['count' => Formatter::number($hl['most_requested']['requested'])])) ?></div>
                    <div class="hl-name"><?= Formatter::escape($hl['most_requested']['name']) ?></div>
                </div>
            <?php endif; ?>
            <?php if ($hl['largest']): ?>
                <div class="highlight-card">
                    <div class="hl-tag"><?= Formatter::escape(I18n::t('hl.largest')) ?></div>
                    <div class="hl-val"><?= Formatter::bytes($hl['largest']['size']) ?></div>
                    <div class="hl-name"><?= Formatter::escape($hl['largest']['name']) ?></div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Pareto Concentration -->
    <div class="card" style="margin-bottom: 16px;">
        <div class="card-header">
            <h3 class="card-title"><?= Formatter::escape(I18n::t('pareto.title')) ?></h3>
            <span class="card-subtitle"><?= Formatter::escape(I18n::t('pareto.subtitle')) ?></span>
        </div>
        <div class="pareto-grid">
            <div class="pareto-box">
                <div class="val"><?= Formatter::percent($pareto['top1_pct']) ?></div>
                <div class="lbl"><?= Formatter::escape(I18n::t('pareto.top1')) ?></div>
            </div>
            <div class="pareto-box">
                <div class="val"><?= Formatter::percent($pareto['top5_pct']) ?></div>
                <div class="lbl"><?= Formatter::escape(I18n::t('pareto.top5')) ?></div>
            </div>
            <div class="pareto-box">
                <div class="val"><?= Formatter::percent($pareto['top10_pct']) ?></div>
                <div class="lbl"><?= Formatter::escape(I18n::t('pareto.top10')) ?></div>
            </div>
            <div class="pareto-box">
                <div class="val"><?= Formatter::percent($pareto['top20_pct']) ?></div>
                <div class="lbl"><?= Formatter::escape(I18n::t('pareto.top20')) ?></div>
            </div>
            <div class="pareto-box">
                <div class="val"><?= Formatter::number($pareto['files_for_50_pct']) ?></div>
                <div class="lbl"><?= Formatter::escape(I18n::t('pareto.f50')) ?></div>
            </div>
            <div class="pareto-box">
                <div class="val"><?= Formatter::number($pareto['files_for_80_pct']) ?></div>
                <div class="lbl"><?= Formatter::escape(I18n::t('pareto.f80')) ?></div>
            </div>
            <div class="pareto-box">
                <div class="val"><?= Formatter::number($pareto['gini'], 3) ?></div>
                <div class="lbl"><?= Formatter::escape(I18n::t('pareto.gini')) ?></div>
            </div>
        </div>
    </div>

    <div class="section-grid">
        <!-- By Category -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= Formatter::escape(I18n::t('bd.by_category')) ?></h3>
                <span class="card-subtitle"><?= Formatter::escape(I18n::t('bd.click_category')) ?></span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th><?= Formatter::escape(I18n::t('facet.category')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.files_short')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.size')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.uploaded')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.ratio')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.uploaded_pct')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bd['category'] as $row): ?>
                            <tr>
                                <td>
                                    <span class="filter-trigger" data-set-filter="category" data-filter-value="<?= Formatter::escape((string) $row['key']) ?>">
                                        <?= Formatter::escape((string) $row['label']) ?>
                                    </span>
                                    <div class="bar-track">
                                        <div class="bar-fill" style="width: <?= number_format($row['upload_share'] * 100, 1, '.', '') ?>%"></div>
                                    </div>
                                </td>
                                <td class="num"><?= Formatter::number($row['count']) ?></td>
                                <td class="num"><?= Formatter::bytes($row['size']) ?></td>
                                <td class="num"><?= Formatter::bytes($row['transferred']) ?></td>
                                <td class="num"><?= Formatter::ratio((float) $row['ratio']) ?></td>
                                <td class="num"><?= Formatter::percent((float) $row['upload_share']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- By Extension (Top 15) -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= Formatter::escape(I18n::t('bd.top_extensions')) ?></h3>
                <span class="card-subtitle"><?= Formatter::escape(I18n::t('bd.click_extension')) ?></span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th><?= Formatter::escape(I18n::t('col.ext')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.files_short')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.size')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.uploaded')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.ratio')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.active')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($bd['extension'], 0, 15) as $row): ?>
                            <tr>
                                <td>
                                    <span class="filter-trigger badge badge-ext" data-set-filter="ext" data-filter-value="<?= Formatter::escape((string) $row['key']) ?>">
                                        <?= Formatter::escape((string) $row['label']) ?>
                                    </span>
                                </td>
                                <td class="num"><?= Formatter::number($row['count']) ?></td>
                                <td class="num"><?= Formatter::bytes($row['size']) ?></td>
                                <td class="num"><?= Formatter::bytes($row['transferred']) ?></td>
                                <td class="num"><?= Formatter::ratio((float) $row['ratio']) ?></td>
                                <td class="num"><?= Formatter::percent((float) $row['active_pct']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Ratio Buckets -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= Formatter::escape(I18n::t('bd.by_ratio')) ?></h3>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th><?= Formatter::escape(I18n::t('col.bucket')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('kpi.files')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.files_pct')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.size')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.uploaded')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bd['ratio_buckets'] as $b): ?>
                            <?php $pct = $s['count'] > 0 ? ($b['count'] / $s['count']) * 100 : 0; ?>
                            <tr>
                                <td>
                                    <?= Formatter::escape((string) $b['label']) ?>
                                    <div class="bar-track">
                                        <div class="bar-fill purple" style="width: <?= number_format($pct, 1, '.', '') ?>%"></div>
                                    </div>
                                </td>
                                <td class="num"><?= Formatter::number($b['count']) ?></td>
                                <td class="num"><?= Formatter::percent($pct / 100) ?></td>
                                <td class="num"><?= Formatter::bytes($b['size']) ?></td>
                                <td class="num"><?= Formatter::bytes($b['transferred']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Size Buckets -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= Formatter::escape(I18n::t('bd.by_size')) ?></h3>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th><?= Formatter::escape(I18n::t('col.size')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('kpi.files')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.space')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.uploaded')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.ratio')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bd['size_buckets'] as $b): ?>
                            <?php
                            $pct = $s['count'] > 0 ? ($b['count'] / $s['count']) * 100 : 0;
                            $bRatio = $b['size'] > 0 ? $b['transferred'] / $b['size'] : 0.0;
                            ?>
                            <tr>
                                <td>
                                    <?= Formatter::escape((string) $b['label']) ?>
                                    <div class="bar-track">
                                        <div class="bar-fill amber" style="width: <?= number_format($pct, 1, '.', '') ?>%"></div>
                                    </div>
                                </td>
                                <td class="num"><?= Formatter::number($b['count']) ?></td>
                                <td class="num"><?= Formatter::bytes($b['size']) ?></td>
                                <td class="num"><?= Formatter::bytes($b['transferred']) ?></td>
                                <td class="num"><?= Formatter::ratio($bRatio) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- By Year -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= Formatter::escape(I18n::t('bd.by_year')) ?></h3>
                <span class="card-subtitle"><?= Formatter::escape(I18n::t('bd.click_year')) ?></span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th><?= Formatter::escape(I18n::t('facet.year')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.files_short')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.size')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.uploaded')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.ratio')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_reverse($bd['year']) as $row): ?>
                            <tr>
                                <td>
                                    <?php if ($row['key'] !== '0'): ?>
                                        <span class="filter-trigger" data-set-filter="year" data-filter-value="<?= Formatter::escape((string) $row['key']) ?>">
                                            <?= Formatter::escape((string) $row['label']) ?>
                                        </span>
                                    <?php else: ?>
                                        <?= Formatter::escape((string) $row['label']) ?>
                                    <?php endif; ?>
                                    <div class="bar-track">
                                        <div class="bar-fill" style="width: <?= number_format($row['upload_share'] * 100, 1, '.', '') ?>%"></div>
                                    </div>
                                </td>
                                <td class="num"><?= Formatter::number($row['count']) ?></td>
                                <td class="num"><?= Formatter::bytes($row['size']) ?></td>
                                <td class="num"><?= Formatter::bytes($row['transferred']) ?></td>
                                <td class="num"><?= Formatter::ratio((float) $row['ratio']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- By Priority -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= Formatter::escape(I18n::t('bd.by_priority')) ?></h3>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th><?= Formatter::escape(I18n::t('col.priority')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.files_short')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.size')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.uploaded')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.ratio')) ?></th>
                            <th class="num"><?= Formatter::escape(I18n::t('col.requests')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bd['priority'] as $row): ?>
                            <tr>
                                <td>
                                    <span class="filter-trigger" data-set-filter="priority" data-filter-value="<?= Formatter::escape((string) $row['key']) ?>">
                                        <?= Formatter::escape((string) $row['label']) ?>
                                    </span>
                                </td>
                                <td class="num"><?= Formatter::number($row['count']) ?></td>
                                <td class="num"><?= Formatter::bytes($row['size']) ?></td>
                                <td class="num"><?= Formatter::bytes($row['transferred']) ?></td>
                                <td class="num"><?= Formatter::ratio((float) $row['ratio']) ?></td>
                                <td class="num"><?= Formatter::number($row['requested']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- TAB 3: TOP 10 RANKINGS -->
<div class="tab-panel <?= $activeTab === 'rankings' ? 'active' : '' ?>" data-tab-panel="rankings">
    <?php
    $renderRanking = static function (string $title, string $subtitle, array $items, string $metricCol, callable $metricFn): void {
        ?>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= Formatter::escape($title) ?></h3>
                <span class="card-subtitle"><?= Formatter::escape($subtitle) ?></span>
            </div>
            <?php if ($items === []): ?>
                <p style="color: var(--text-dim); margin: 8px 0;"><?= Formatter::escape(I18n::t('rk.empty')) ?></p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th><?= Formatter::escape(I18n::t('col.file')) ?></th>
                                <th class="num"><?= Formatter::escape(I18n::t('col.size')) ?></th>
                                <th class="num"><?= Formatter::escape($metricCol) ?></th>
                                <th class="num"><?= Formatter::escape(I18n::t('col.ratio')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $idx => $f): ?>
                                <tr>
                                    <td style="color: var(--text-dim);"><?= $idx + 1 ?></td>
                                    <td class="file-name-cell"><?= Formatter::escape((string) $f['name']) ?></td>
                                    <td class="num"><?= Formatter::bytes($f['size']) ?></td>
                                    <td class="num"><strong><?= Formatter::escape((string) $metricFn($f)) ?></strong></td>
                                    <td class="num"><?= Formatter::ratio((float) $f['ratio']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
    };
    ?>
    <div class="section-grid">
        <?php
        $renderRanking(
            I18n::t('rk.top_uploaded_title'),
            I18n::t('rk.top_uploaded_sub'),
            $rk['top_uploaded'],
            I18n::t('col.uploaded'),
            static fn (array $f): string => Formatter::bytes($f['transferred'])
        );
        $renderRanking(
            I18n::t('rk.top_ratio_title'),
            I18n::t('rk.top_ratio_sub'),
            $rk['top_ratio'],
            I18n::t('col.uploaded'),
            static fn (array $f): string => Formatter::bytes($f['transferred'])
        );
        $renderRanking(
            I18n::t('rk.top_requested_title'),
            I18n::t('rk.top_requested_sub'),
            $rk['top_requested'],
            I18n::t('col.requests'),
            static fn (array $f): string => Formatter::number($f['requested']) . ' (' . Formatter::percent((float) $f['accept_rate']) . ')'
        );
        $renderRanking(
            I18n::t('rk.top_underserved_title'),
            I18n::t('rk.top_underserved_sub'),
            $rk['top_underserved'],
            I18n::t('col.requests'),
            static fn (array $f): string => Formatter::number($f['requested'])
        );
        $renderRanking(
            I18n::t('rk.top_cold_title'),
            I18n::t('rk.top_cold_sub'),
            $rk['top_cold'],
            I18n::t('col.requests'),
            static fn (array $f): string => Formatter::number($f['requested'])
        );
        ?>
    </div>
</div>
