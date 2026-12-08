#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use AmuleStats\Formatter;
use AmuleStats\I18n;
use AmuleStats\KnownMetParser;
use AmuleStats\StatsAnalyzer;

/**
 * Build a synthetic binary known.met file (header 0x0F) for testing and demos.
 *
 * @param list<array<string, mixed>> $records
 */
function buildSyntheticKnownMet(array $records): string
{
    $bin = chr(KnownMetParser::MET_HEADER_I64TAGS) . pack('V', count($records));

    foreach ($records as $idx => $rec) {
        $date = (int) ($rec['date'] ?? strtotime('2025-06-15 12:00:00'));
        $hashRaw = hex2bin((string) $rec['hash']);
        if ($hashRaw === false || strlen($hashRaw) !== 16) {
            $hashRaw = md5('synthetic-' . $idx, true);
        }

        $size = (int) $rec['size'];
        $partCount = max(1, (int) ceil($size / 9728000));
        // Cap synthetic part hashes for compact demo files
        $storedParts = min($partCount, 4);

        $bin .= pack('V', $date);
        $bin .= $hashRaw;
        $bin .= pack('v', $storedParts);
        for ($p = 0; $p < $storedParts; $p++) {
            $bin .= md5("part-{$idx}-{$p}", true);
        }

        $tags = [];
        $addStrTag = static function (int $id, string $val) use (&$tags): void {
            $tags[] = chr(KnownMetParser::TAGTYPE_STRING)
                . pack('v', 1)
                . chr($id)
                . pack('v', strlen($val))
                . $val;
        };
        $addU32Tag = static function (int $id, int $val) use (&$tags): void {
            $tags[] = chr(KnownMetParser::TAGTYPE_UINT32)
                . pack('v', 1)
                . chr($id)
                . pack('V', $val & 0xFFFFFFFF);
        };

        $addStrTag(KnownMetParser::FT_FILENAME, (string) $rec['name']);
        foreach (($rec['alt_names'] ?? []) as $alt) {
            $addStrTag(KnownMetParser::FT_FILENAME, (string) $alt);
        }

        $sizeLo = $size & 0xFFFFFFFF;
        $sizeHi = ($size >> 32) & 0xFFFFFFFF;
        $addU32Tag(KnownMetParser::FT_FILESIZE, $sizeLo);
        if ($sizeHi > 0) {
            $addU32Tag(KnownMetParser::FT_FILESIZE_HI, $sizeHi);
        }

        $up = (int) ($rec['transferred'] ?? 0);
        $addU32Tag(KnownMetParser::FT_ATTRANSFERRED, $up & 0xFFFFFFFF);
        $addU32Tag(KnownMetParser::FT_ATTRANSFERREDHI, ($up >> 32) & 0xFFFFFFFF);
        $addU32Tag(KnownMetParser::FT_ATREQUESTED, (int) ($rec['requested'] ?? 0));
        $addU32Tag(KnownMetParser::FT_ATACCEPTED, (int) ($rec['accepted'] ?? 0));
        $addU32Tag(KnownMetParser::FT_ULPRIORITY, (int) ($rec['priority'] ?? 5));

        if (!empty($rec['aich_hash'])) {
            $addStrTag(KnownMetParser::FT_AICH_HASH, (string) $rec['aich_hash']);
        }
        if (!empty($rec['kad_publish_src'])) {
            $addU32Tag(KnownMetParser::FT_KADLASTPUBLISHSRC, (int) $rec['kad_publish_src']);
        }

        $bin .= pack('V', count($tags));
        $bin .= implode('', $tags);
    }

    return $bin;
}

/**
 * @return list<array<string, mixed>>
 */
function sampleRecords(): array
{
    return [
        [
            'name' => 'Ubuntu-24.04.2-desktop-amd64.iso',
            'hash' => '0123456789ABCDEF0123456789ABCDEF',
            'aich_hash' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',
            'size' => 6120000000, // > 4 GiB (tests FT_FILESIZE_HI)
            'transferred' => 14200000000, // > 4 GiB (tests FT_ATTRANSFERREDHI)
            'requested' => 420,
            'accepted' => 410,
            'priority' => 6, // PowerShare
            'date' => strtotime('2025-02-20 10:00:00'),
            'kad_publish_src' => strtotime('2026-01-10 18:30:00'),
            'alt_names' => ['ubuntu-24.04-lts.iso'],
        ],
        [
            'name' => 'Big Buck Bunny 1080p Documentary [x264].mkv',
            'hash' => '11111111111111111111111111111111',
            'size' => 740000000,
            'transferred' => 2960000000,
            'requested' => 210,
            'accepted' => 205,
            'priority' => 5,
            'date' => strtotime('2024-07-11 08:15:00'),
        ],
        [
            'name' => 'Sintel 1080p Documentary [x265].mkv',
            'hash' => '22222222222222222222222222222222',
            'size' => 510000000,
            'transferred' => 255000000,
            'requested' => 95,
            'accepted' => 90,
            'priority' => 5,
            'date' => strtotime('2025-01-05 14:00:00'),
        ],
        [
            'name' => 'Édition Spéciale - Película Clásica Coleção.avi',
            'hash' => '33333333333333333333333333333333',
            'size' => 1450000000,
            'transferred' => 0, // Cold file
            'requested' => 12,
            'accepted' => 0,
            'priority' => 4,
            'date' => strtotime('2023-11-22 20:00:00'),
        ],
        [
            'name' => 'Public Domain Classics - Volume 1.epub',
            'hash' => '44444444444444444444444444444444',
            'size' => 2400000,
            'transferred' => 36000000, // 15x ratio
            'requested' => 64,
            'accepted' => 63,
            'priority' => 5,
            'date' => strtotime('2022-04-01 09:00:00'),
        ],
        [
            'name' => 'GNU Manual Reference Guide.pdf',
            'hash' => '55555555555555555555555555555555',
            'size' => 8500000,
            'transferred' => 17000000, // 2x ratio
            'requested' => 18,
            'accepted' => 18,
            'priority' => 5,
            'date' => strtotime('2024-03-18 16:45:00'),
        ],
        [
            'name' => 'Creative Commons Ambient Album.flac',
            'hash' => '66666666666666666666666666666666',
            'size' => 320000000,
            'transferred' => 640000000,
            'requested' => 40,
            'accepted' => 39,
            'priority' => 2,
            'date' => strtotime('2025-08-03 11:20:00'),
        ],
        [
            'name' => 'Retro Homebrew Archive.rar',
            'hash' => '77777777777777777777777777777777',
            'size' => 1800000000,
            'transferred' => 0, // Large cold file
            'requested' => 0,
            'accepted' => 0,
            'priority' => 5,
            'date' => strtotime('2026-02-01 12:00:00'),
        ],
    ];
}

// Optional --generate <path> mode to create a synthetic demo known.met
if (isset($argv[1]) && $argv[1] === '--generate') {
    $target = $argv[2] ?? '/tmp/demo-known.met';
    $bytes = buildSyntheticKnownMet(sampleRecords());
    if (file_put_contents($target, $bytes) === false) {
        fwrite(STDERR, "Failed to write synthetic known.met to {$target}\n");
        exit(1);
    }
    echo "Generated synthetic known.met at {$target} (" . strlen($bytes) . " bytes, " . count(sampleRecords()) . " records)\n";
    exit(0);
}

$passed = 0;
$failed = 0;

$assert = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
};

// 1. I18n tests
I18n::setLocale('en');
$assert(I18n::detectForWeb(null, null, null) === 'en', 'Default web fallback locale is en');
$assert(I18n::detectForWeb(null, null, 'pt-PT,pt;q=0.9,en;q=0.8') === 'pt', 'Accept-Language pt-PT detects pt');
$assert(I18n::detectForWeb(null, null, 'fr-FR,fr;q=0.9') === 'fr', 'Accept-Language fr-FR detects fr');
$assert(I18n::detectForWeb('es', 'pt', 'en-US') === 'es', 'Query lang overrides cookie and Accept-Language');

I18n::setLocale('en');
$assert(Formatter::number(1234.56, 2) === '1,234.56', 'English number formatting');
I18n::setLocale('es');
$assert(Formatter::number(1234.56, 2) === '1.234,56', 'Spanish number formatting');
I18n::setLocale('fr');
$assert(Formatter::number(1234.56, 2) === '1 234,56', 'French number formatting');
$assert(Formatter::percent(0.5) === '50,0 %', 'French percent spacing');
I18n::setLocale('pt');
$assert(I18n::htmlLang() === 'pt-PT', 'Portuguese html lang is pt-PT');
$assert(I18n::t('col.file') === 'Ficheiro', 'European Portuguese uses Ficheiro');

// Translation key & placeholder parity across all 4 locales
$locales = ['en', 'es', 'fr', 'pt'];
$catalogs = [];
foreach ($locales as $loc) {
    $catalogs[$loc] = require dirname(__DIR__) . "/lang/{$loc}.php";
}
$baseKeys = array_keys($catalogs['en']);
foreach ($locales as $loc) {
    $keys = array_keys($catalogs[$loc]);
    $assert(array_diff($baseKeys, $keys) === [] && array_diff($keys, $baseKeys) === [], "Locale {$loc} key parity with en");
    foreach ($baseKeys as $k) {
        preg_match_all('/:([a-z0-9_]+)/', $catalogs['en'][$k], $m1);
        preg_match_all('/:([a-z0-9_]+)/', $catalogs[$loc][$k], $m2);
        $p1 = array_values(array_unique($m1[1]));
        $p2 = array_values(array_unique($m2[1]));
        sort($p1);
        sort($p2);
        if ($p1 !== $p2) {
            $assert(false, "Placeholder mismatch in {$loc}/{$k}");
        }
    }
}

// 2. Binary known.met parser tests
I18n::setLocale('en');
$tmpMet = sys_get_temp_dir() . '/amule_stats_test_' . getmypid() . '.met';
file_put_contents($tmpMet, buildSyntheticKnownMet(sampleRecords()));

try {
    $parsed = (new KnownMetParser())->parse($tmpMet);
    $meta = $parsed['meta'];
    $files = $parsed['files'];

    $assert($meta['parsed_records'] === 8, 'Parsed all 8 synthetic records');
    $assert($meta['trailing_bytes'] === 0, 'Zero trailing bytes after parsing');
    $assert($files[0]['size'] === 6120000000, '64-bit file size (FT_FILESIZE + FT_FILESIZE_HI)');
    $assert($files[0]['transferred'] === 14200000000, '64-bit uploaded bytes (FT_ATTRANSFERRED + FT_ATTRANSFERREDHI)');
    $assert($files[0]['priority'] === 6 && $files[0]['priority_label'] === 'PowerShare', 'PowerShare priority parsed');
    $assert($files[0]['alt_names'] === ['ubuntu-24.04-lts.iso'], 'Alternate filename parsed');
    $assert($files[0]['aich_hash'] === 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', 'AICH hash parsed');
    $assert(str_starts_with($files[0]['ed2k_link'], 'ed2k://|file|'), 'eD2K link generated');

    // 3. String filter & faceted filter tests
    $r1 = StatsAnalyzer::filter($files, ['q' => 'documentary 1080p -x265']);
    $assert(count($r1['files']) === 1 && str_contains($r1['files'][0]['name'], 'Big Buck Bunny'), 'Multi-term AND + exclusion filter');

    $r2 = StatsAnalyzer::filter($files, ['q' => '"public domain" | flac']);
    $assert(count($r2['files']) === 2, 'Quoted phrase + OR filter');

    $r3 = StatsAnalyzer::filter($files, ['q' => 'edition pelicula colecao']);
    $assert(count($r3['files']) === 1, 'Accent- and uppercase-accent-insensitive filter');

    $r4 = StatsAnalyzer::filter($files, ['q' => '\.(epub|pdf)$', 'regex' => true]);
    $assert(count($r4['files']) === 2, 'Anchored regex filter matches filename end');

    $r5 = StatsAnalyzer::filter($files, ['q' => '[invalid', 'regex' => true]);
    $assert($r5['error'] !== null && $r5['files'] === [], 'Invalid regex returns error gracefully');

    $r6 = StatsAnalyzer::filter($files, ['q' => 'ubuntu-24.04-lts']);
    $assert(count($r6['files']) === 1, 'Search matches alternate filename');

    $r7 = StatsAnalyzer::filter($files, ['activity' => 'huge']);
    $assert(count($r7['files']) === 1, 'Activity huge (>= 4 GiB) filter');

    $r8 = StatsAnalyzer::filter($files, ['category' => 'document']);
    $assert(count($r8['files']) === 2, 'Canonical category filter');

    // 4. Analytics tests
    $stats = StatsAnalyzer::analyze($files);
    $assert($stats['summary']['count'] === 8, 'Summary count');
    $assert($stats['summary']['shared_count'] === 6, 'Summary active shared count');
    $assert($stats['summary']['unshared_count'] === 2, 'Summary cold count');
    $assert($stats['summary']['large_files_count'] === 1, 'Summary >4 GiB count');
    $assert($stats['pareto']['gini'] > 0.0 && $stats['pareto']['gini'] <= 1.0, 'Gini index within (0, 1]');
    $assert(count($stats['rankings']['top_cold']) === 2, 'Top cold ranking contains both unshared files');
    $assert($stats['rankings']['top_cold'][0]['name'] === 'Retro Homebrew Archive.rar', 'Largest cold file ranked first');
    $assert(count($stats['rankings']['top_underserved']) === 2, 'High-demand ratio<1x ranking populated');
} finally {
    @unlink($tmpMet);
}

// 5. Security router HTTP checks (router.php)
$port = 18879;
$root = dirname(__DIR__);
$demoPath = sys_get_temp_dir() . '/amule_stats_router_' . getmypid() . '.met';
file_put_contents($demoPath, buildSyntheticKnownMet(sampleRecords()));

$cmd = sprintf(
    'KNOWN_MET_PATH=%s php -S 127.0.0.1:%d %s >/dev/null 2>&1 & echo $!',
    escapeshellarg($demoPath),
    $port,
    escapeshellarg($root . '/router.php')
);
$pid = (int) trim((string) shell_exec($cmd));
usleep(450000);

$httpStatus = static function (string $path) use ($port): int {
    $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 3]]);
    @file_get_contents("http://127.0.0.1:{$port}{$path}", false, $ctx);
    if (!isset($http_response_header[0])) {
        return 0;
    }
    if (preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) {
        return (int) $m[1];
    }
    return 0;
};

try {
    $assert($httpStatus('/') === 200, 'router.php allows / (200)');
    $assert($httpStatus('/assets/style.css') === 200, 'router.php allows /assets/style.css (200)');
    $assert($httpStatus('/known.met') === 403, 'router.php blocks /known.met (403)');
    $assert($httpStatus('/.gitignore') === 403, 'router.php blocks /.gitignore (403)');
    $assert($httpStatus('/.htaccess') === 403, 'router.php blocks /.htaccess (403)');
    $assert($httpStatus('/src/KnownMetParser.php') === 403, 'router.php blocks /src/* (403)');
    $assert($httpStatus('/lang/en.php') === 403, 'router.php blocks /lang/* (403)');
    $assert($httpStatus('/cli.php') === 403, 'router.php blocks /cli.php (403)');
    $assert($httpStatus('/router.php') === 403, 'router.php blocks /router.php (403)');
} finally {
    if ($pid > 0) {
        @exec("kill {$pid} 2>/dev/null");
    }
    @unlink($demoPath);
}

echo "Tests finished: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
