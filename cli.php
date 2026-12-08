#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use AmuleStats\Formatter;
use AmuleStats\I18n;
use AmuleStats\KnownMetParser;
use AmuleStats\StatsAnalyzer;

if (PHP_SAPI !== 'cli') {
    I18n::detectForCli(null);
    fwrite(STDERR, I18n::t('cli.only_cli') . "\n");
    exit(1);
}

$opts = getopt('f:l:q:rc:e:s:n:h', [
    'file:',
    'lang:',
    'filter:',
    'regex',
    'category:',
    'ext:',
    'priority:',
    'activity:',
    'year:',
    'min-ratio:',
    'min-uploaded:',
    'sort:',
    'asc',
    'desc',
    'limit:',
    'breakdowns',
    'top',
    'no-list',
    'json',
    'csv',
    'help',
]);

$opt = static function (array $opts, array $keys, mixed $default = null): mixed {
    foreach ($keys as $k) {
        if (array_key_exists($k, $opts)) {
            return is_array($opts[$k]) ? end($opts[$k]) : $opts[$k];
        }
    }
    return $default;
};

$flagLang = is_array($opts) ? (string) $opt($opts, ['l', 'lang'], '') : '';
$locale = I18n::detectForCli($flagLang !== '' ? $flagLang : null);

if ($opts === false || isset($opts['h']) || isset($opts['help'])) {
    echo <<<HELP
Usage: php cli.php [options]

Parses an eMule / aMule known.met file and displays advanced statistics
and a string-filterable file list.

Options:
  -f, --file <path>         Path to known.met (default: ./known.met or ~/.aMule/known.met)
  -l, --lang <es|en|fr|pt>  Output language (es, en, fr, pt)
  -q, --filter <text>       String filter (supports "phrase", -exclude, "a | b")
  -r, --regex               Treat --filter as a PCRE regular expression
  -c, --category <cat>      Filter by category (video, audio, document, archive, image, disc, program, other)
  -e, --ext <ext>           Filter by extension (mkv, avi, epub, mp3, ...)
      --priority <0-6>      Filter by priority (0=Low..5=Auto, 6=PowerShare)
      --activity <type>     shared | unshared | ratio_1 | ratio_5 | requested_no_upload | large | huge
      --year <YYYY>         Filter by file modification year
      --min-ratio <num>     Minimum share ratio (e.g. 1.5)
      --min-uploaded <MiB>  Minimum uploaded MiB (e.g. 100)
  -s, --sort <field>        Sort by: transferred (default), ratio, size, requested, accepted, accept_rate, name, date
      --asc / --desc        Sort direction (default: desc)
  -n, --limit <N>           Number of files to list (default: 25, 0 = all)
      --breakdowns          Show breakdowns by category, extension, ratio, and year
      --top                 Show Top 10 rankings (most uploaded, ratio, cold, high demand)
      --no-list             Omit the file list and print summary only
      --json                Export full output as JSON
      --csv                 Export filtered list as CSV
  -h, --help                Show this help message

Examples:
  php cli.php -q "documentary 1080p -x265"
  php cli.php -l en --breakdowns --top --no-list
  php cli.php -q "mkv | avi" --activity ratio_1 -s ratio -n 15

HELP;
    exit(0);
}

$filePath = resolveKnownMetPath((string) $opt($opts, ['f', 'file'], ''));

try {
    $parsed = (new KnownMetParser())->parse($filePath);
} catch (Throwable $e) {
    fwrite(STDERR, "Error: {$e->getMessage()}\n");
    exit(1);
}

$meta = $parsed['meta'];
$allFiles = $parsed['files'];

$filters = [
    'q' => (string) $opt($opts, ['q', 'filter'], ''),
    'regex' => isset($opts['r']) || isset($opts['regex']),
    'search_alt' => true,
    'category' => (string) $opt($opts, ['category', 'c'], ''),
    'ext' => (string) $opt($opts, ['ext', 'e'], ''),
    'priority' => (string) $opt($opts, ['priority'], ''),
    'activity' => (string) $opt($opts, ['activity'], 'all'),
    'year' => (string) $opt($opts, ['year'], ''),
    'min_ratio' => (string) $opt($opts, ['min-ratio'], ''),
    'min_uploaded_mb' => (string) $opt($opts, ['min-uploaded'], ''),
];

$sort = (string) $opt($opts, ['s', 'sort'], 'transferred');
$dir = isset($opts['asc']) ? 'asc' : 'desc';
$limit = (int) $opt($opts, ['n', 'limit'], 25);

$isFiltered = $filters['q'] !== ''
    || $filters['category'] !== ''
    || $filters['ext'] !== ''
    || $filters['priority'] !== ''
    || ($filters['activity'] !== '' && $filters['activity'] !== 'all')
    || $filters['year'] !== ''
    || $filters['min_ratio'] !== ''
    || $filters['min_uploaded_mb'] !== '';

$filteredResult = StatsAnalyzer::filter($allFiles, $filters);
if ($filteredResult['error'] !== null) {
    fwrite(STDERR, I18n::t('err.filter_title') . " {$filteredResult['error']}\n");
    exit(1);
}

$files = StatsAnalyzer::sort($filteredResult['files'], $sort, $dir);
$stats = StatsAnalyzer::analyze($files, $isFiltered ? $allFiles : null);

if (isset($opts['json'])) {
    echo json_encode([
        'locale' => $locale,
        'meta' => $meta,
        'filters' => $filters,
        'stats' => $stats,
        'files' => $limit > 0 ? array_slice($files, 0, $limit) : $files,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    exit(0);
}

if (isset($opts['csv'])) {
    $out = fopen('php://stdout', 'wb');
    if ($out !== false) {
        fputcsv($out, [
            I18n::t('csv.name'),
            I18n::t('csv.ext'),
            I18n::t('csv.category'),
            I18n::t('csv.size'),
            I18n::t('csv.uploaded'),
            I18n::t('csv.ratio'),
            I18n::t('csv.requests'),
            I18n::t('csv.accepted'),
            I18n::t('csv.priority'),
            I18n::t('csv.date'),
            I18n::t('csv.hash_md4'),
        ]);
        $rows = $limit > 0 ? array_slice($files, 0, $limit) : $files;
        foreach ($rows as $f) {
            fputcsv($out, [
                $f['name'],
                $f['extension_label'],
                $f['category_label'],
                $f['size'],
                $f['transferred'],
                round((float) $f['ratio'], 4),
                $f['requested'],
                $f['accepted'],
                $f['priority_label'],
                Formatter::date((int) $f['date']),
                $f['hash'],
            ]);
        }
        fclose($out);
    }
    exit(0);
}

// Terminal formatting helpers
$useColor = function_exists('posix_isatty') && @posix_isatty(STDOUT);
$c = static fn (string $code, string $text): string => $useColor ? "\033[{$code}m{$text}\033[0m" : $text;

$strLenU = static function (string $s): int {
    if (function_exists('mb_strwidth')) {
        return mb_strwidth($s, 'UTF-8');
    }
    $count = @preg_match_all('/./u', $s);
    return $count === false ? strlen($s) : $count;
};

$pad = static function (string $str, int $width, int $align = STR_PAD_RIGHT) use ($strLenU): string {
    $w = $strLenU($str);
    if ($w > $width) {
        if (function_exists('mb_strimwidth')) {
            $str = mb_strimwidth($str, 0, $width, '…', 'UTF-8');
        } else {
            $cut = max(0, $width - 1);
            $str = (string) preg_replace('/^(.{' . $cut . '}).+/u', '$1…', $str);
        }
        $w = $strLenU($str);
    }
    $spaces = str_repeat(' ', max(0, $width - $w));
    return $align === STR_PAD_LEFT ? ($spaces . $str) : ($str . $spaces);
};

$s = $stats['summary'];
$p = $stats['pareto'];
$uFiles = I18n::t('cli.unit_files');
$uReq = I18n::t('cli.unit_req');

echo $c('1;36', I18n::t('cli.header')) . "\n";
echo I18n::t('cli.file_line', [
    'path' => $meta['path'],
    'ver' => $meta['version_hex'],
    'size' => Formatter::bytes($meta['file_size']),
    'ms' => Formatter::number($meta['parse_time_ms'], 1),
]) . "\n";

if ($isFiltered && $stats['share_of_global'] !== null) {
    $sg = $stats['share_of_global'];
    echo $c('1;33', I18n::t('cli.filter_line', [
        'shown' => Formatter::number($s['count']),
        'total' => Formatter::number($sg['all_count']),
        'count_pct' => Formatter::percent($sg['count_pct']),
        'size_pct' => Formatter::percent($sg['size_pct']),
        'up_pct' => Formatter::percent($sg['transferred_pct']),
    ])) . "\n";
}

echo "\n" . $c('1', I18n::t('cli.sec_summary')) . "\n";
echo str_repeat('-', 80) . "\n";
echo sprintf(
    "  %s %s  %s %s (%s)\n",
    $pad(I18n::t('cli.lbl_files'), 17),
    $pad(Formatter::number($s['count']), 20),
    I18n::t('cli.lbl_active'),
    Formatter::number($s['shared_count']),
    Formatter::percent($s['shared_pct'])
);
echo sprintf(
    "  %s %s  %s %s / %s\n",
    $pad(I18n::t('cli.lbl_total_size'), 17),
    $pad(Formatter::bytes($s['total_size']), 20),
    I18n::t('cli.lbl_avg_med'),
    Formatter::bytes($s['avg_size']),
    Formatter::bytes($s['median_size'])
);
echo sprintf(
    "  %s %s  %s %s (%s %s)\n",
    $pad(I18n::t('cli.lbl_total_up'), 17),
    $c('1;32', $pad(Formatter::bytes($s['total_transferred']), 20)),
    I18n::t('cli.lbl_cold_space'),
    Formatter::bytes($s['unshared_size']),
    Formatter::number($s['unshared_count']),
    $uFiles
);
echo sprintf(
    "  %s %s  %s %s / %s\n",
    $pad(I18n::t('cli.lbl_global_ratio'), 17),
    $c('1;36', $pad(Formatter::ratio($s['global_ratio']), 20)),
    I18n::t('cli.lbl_avg_med'),
    Formatter::ratio($s['avg_ratio']),
    Formatter::ratio($s['median_ratio'])
);
echo sprintf(
    "  %s %s  %s %s (%s)\n",
    $pad(I18n::t('cli.lbl_ratio_ge1'), 17),
    $pad(Formatter::number($s['ratio_ge1_count']) . ' (' . Formatter::percent($s['ratio_ge1_pct']) . ')', 20),
    I18n::t('cli.lbl_ratio_ge5'),
    Formatter::number($s['ratio_ge5_count']),
    Formatter::percent($s['ratio_ge5_pct'])
);
echo sprintf(
    "  %s %s  %s %s (%s %s)\n",
    $pad(I18n::t('cli.lbl_requests'), 17),
    $pad(Formatter::number($s['total_accepted']) . ' / ' . Formatter::number($s['total_requested']), 20),
    I18n::t('cli.lbl_accept'),
    Formatter::percent($s['accept_rate']),
    Formatter::bytes($s['avg_per_accept']),
    I18n::t('cli.lbl_per_accept')
);
echo sprintf(
    "  %s %s  %s\n",
    $pad(I18n::t('cli.lbl_pareto'), 17),
    $pad('Top 10% = ' . Formatter::percent($p['top10_pct']), 20),
    I18n::t('cli.lbl_pareto_val', [
        'f50' => Formatter::number($p['files_for_50_pct']),
        'f80' => Formatter::number($p['files_for_80_pct']),
        'gini' => Formatter::number($p['gini'], 3),
    ])
);

if (isset($opts['breakdowns'])) {
    echo "\n" . $c('1', I18n::t('cli.sec_category')) . "\n";
    echo str_repeat('-', 80) . "\n";
    foreach ($stats['breakdowns']['category'] as $row) {
        echo sprintf(
            "  %s %s %s %s %s %s\n",
            $pad((string) $row['label'], 16),
            $pad(Formatter::number($row['count']) . ' ' . $uFiles, 12, STR_PAD_LEFT),
            $pad(Formatter::bytes($row['size']), 12, STR_PAD_LEFT),
            $pad(Formatter::bytes($row['transferred']), 12, STR_PAD_LEFT),
            $pad(Formatter::ratio((float) $row['ratio']), 9, STR_PAD_LEFT),
            $pad(Formatter::percent((float) $row['upload_share']), 9, STR_PAD_LEFT)
        );
    }

    echo "\n" . $c('1', I18n::t('cli.sec_ext')) . "\n";
    echo str_repeat('-', 80) . "\n";
    foreach (array_slice($stats['breakdowns']['extension'], 0, 10) as $row) {
        $extLabel = I18n::extensionOptionLabel((string) $row['key']);
        echo sprintf(
            "  %s %s %s %s %s %s\n",
            $pad($extLabel, 16),
            $pad(Formatter::number($row['count']) . ' ' . $uFiles, 12, STR_PAD_LEFT),
            $pad(Formatter::bytes($row['size']), 12, STR_PAD_LEFT),
            $pad(Formatter::bytes($row['transferred']), 12, STR_PAD_LEFT),
            $pad(Formatter::ratio((float) $row['ratio']), 9, STR_PAD_LEFT),
            $pad(Formatter::percent((float) $row['upload_share']), 9, STR_PAD_LEFT)
        );
    }

    echo "\n" . $c('1', I18n::t('cli.sec_ratio')) . "\n";
    echo str_repeat('-', 80) . "\n";
    foreach ($stats['breakdowns']['ratio_buckets'] as $b) {
        $pct = $s['count'] > 0 ? $b['count'] / $s['count'] : 0.0;
        echo sprintf(
            "  %s %s %s %s %s\n",
            $pad((string) $b['label'], 18),
            $pad(Formatter::number($b['count']) . ' ' . $uFiles, 12, STR_PAD_LEFT),
            $pad(Formatter::percent($pct), 9, STR_PAD_LEFT),
            $pad(Formatter::bytes($b['size']), 13, STR_PAD_LEFT),
            $pad(Formatter::bytes($b['transferred']), 13, STR_PAD_LEFT)
        );
    }
}

if (isset($opts['top'])) {
    $printTop = static function (string $title, array $items) use ($c, $pad, $uReq): void {
        echo "\n" . $c('1', $title) . "\n";
        echo str_repeat('-', 96) . "\n";
        foreach ($items as $i => $f) {
            echo sprintf(
                "  %2d. %s  %s  %s  %s  %s\n",
                $i + 1,
                $pad((string) $f['name'], 46),
                $pad(Formatter::bytes($f['size']), 10, STR_PAD_LEFT),
                $pad(Formatter::bytes($f['transferred']), 10, STR_PAD_LEFT),
                $pad(Formatter::ratio((float) $f['ratio']), 8, STR_PAD_LEFT),
                $pad(Formatter::number($f['requested']) . ' ' . $uReq, 9, STR_PAD_LEFT)
            );
        }
    };

    $printTop(I18n::t('cli.rk_uploaded'), $stats['rankings']['top_uploaded']);
    $printTop(I18n::t('cli.rk_ratio'), $stats['rankings']['top_ratio']);
    $printTop(I18n::t('cli.rk_underserved'), $stats['rankings']['top_underserved']);
    $printTop(I18n::t('cli.rk_cold'), $stats['rankings']['top_cold']);
}

if (!isset($opts['no-list'])) {
    $shown = $limit > 0 ? array_slice($files, 0, $limit) : $files;
    echo "\n" . $c('1', I18n::t('cli.sec_list', [
        'shown' => Formatter::number(count($shown)),
        'total' => Formatter::number(count($files)),
        'sort' => $sort,
        'dir' => $dir,
    ])) . "\n";
    echo str_repeat('-', 108) . "\n";
    echo sprintf(
        "  %s  %s  %s  %s  %s  %s\n",
        $pad(I18n::t('cli.col_file'), 52),
        $pad(I18n::t('cli.col_size'), 11, STR_PAD_LEFT),
        $pad(I18n::t('cli.col_uploaded'), 11, STR_PAD_LEFT),
        $pad(I18n::t('cli.col_ratio'), 8, STR_PAD_LEFT),
        $pad(I18n::t('cli.col_acc_req'), 11, STR_PAD_LEFT),
        $pad(I18n::t('cli.col_date'), 10, STR_PAD_LEFT)
    );
    echo str_repeat('-', 108) . "\n";

    foreach ($shown as $f) {
        echo sprintf(
            "  %s  %s  %s  %s  %s  %s\n",
            $pad((string) $f['name'], 52),
            $pad(Formatter::bytes($f['size']), 11, STR_PAD_LEFT),
            $pad(Formatter::bytes($f['transferred']), 11, STR_PAD_LEFT),
            $pad(Formatter::ratio((float) $f['ratio']), 8, STR_PAD_LEFT),
            $pad($f['accepted'] . '/' . $f['requested'], 11, STR_PAD_LEFT),
            $pad(Formatter::date((int) $f['date'], 'Y-m-d'), 10, STR_PAD_LEFT)
        );
    }
}
