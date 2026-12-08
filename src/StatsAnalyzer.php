<?php

declare(strict_types=1);

namespace AmuleStats;

final class StatsAnalyzer
{
    /**
     * Filter files using string query (multi-term, quotes, exclusions -term, OR |, or regex)
     * plus optional faceted filters (category, extension, priority, activity, year, thresholds).
     *
     * @param list<array<string, mixed>> $files
     * @param array<string, mixed> $filters
     * @return array{files: list<array<string, mixed>>, error: ?string}
     */
    public static function filter(array $files, array $filters): array
    {
        $query = trim((string) ($filters['q'] ?? ''));
        $useRegex = !empty($filters['regex']);
        $searchAlt = !isset($filters['search_alt']) || (bool) $filters['search_alt'];
        $category = (string) ($filters['category'] ?? '');
        $ext = strtolower(trim((string) ($filters['ext'] ?? '')));
        $priority = isset($filters['priority']) && $filters['priority'] !== '' ? (int) $filters['priority'] : null;
        $activity = (string) ($filters['activity'] ?? 'all');
        $year = (string) ($filters['year'] ?? '');
        $minSizeMb = isset($filters['min_size_mb']) && $filters['min_size_mb'] !== '' ? (float) $filters['min_size_mb'] : null;
        $maxSizeMb = isset($filters['max_size_mb']) && $filters['max_size_mb'] !== '' ? (float) $filters['max_size_mb'] : null;
        $minRatio = isset($filters['min_ratio']) && $filters['min_ratio'] !== '' ? (float) $filters['min_ratio'] : null;
        $minUploadedMb = isset($filters['min_uploaded_mb']) && $filters['min_uploaded_mb'] !== '' ? (float) $filters['min_uploaded_mb'] : null;

        $error = null;
        $regexPattern = null;
        $orGroups = [];

        if ($query !== '') {
            if ($useRegex) {
                $candidate = '/' . str_replace('/', '\/', $query) . '/iu';
                if (@preg_match($candidate, '') === false) {
                    $error = I18n::t('err.invalid_regex', ['query' => $query]);
                    return ['files' => [], 'error' => $error];
                }
                $regexPattern = $candidate;
            } else {
                $orGroups = self::parseQueryGroups($query);
            }
        }

        $minSizeBytes = $minSizeMb !== null ? (int) round($minSizeMb * 1048576) : null;
        $maxSizeBytes = $maxSizeMb !== null ? (int) round($maxSizeMb * 1048576) : null;
        $minUploadedBytes = $minUploadedMb !== null ? (int) round($minUploadedMb * 1048576) : null;

        $result = [];

        $categoryNorm = $category !== '' ? self::normalizeForSearch($category) : '';

        foreach ($files as $file) {
            if ($categoryNorm !== '') {
                $matchCat = $file['category'] === $categoryNorm
                    || self::normalizeForSearch((string) $file['category_label']) === $categoryNorm;
                if (!$matchCat) {
                    continue;
                }
            }
            if ($ext !== '' && $file['extension'] !== $ext) {
                continue;
            }
            if ($priority !== null && $file['priority'] !== $priority) {
                continue;
            }
            if ($year !== '') {
                $fileYear = $file['date'] > 0 ? date('Y', $file['date']) : '0';
                if ($fileYear !== $year) {
                    continue;
                }
            }

            if ($activity !== '' && $activity !== 'all') {
                $matchActivity = match ($activity) {
                    'shared' => $file['transferred'] > 0,
                    'unshared' => $file['transferred'] === 0,
                    'requested_no_upload' => $file['requested'] > 0 && $file['transferred'] === 0,
                    'ratio_1' => $file['ratio'] >= 1.0,
                    'ratio_5' => $file['ratio'] >= 5.0,
                    'large' => $file['size'] >= 1073741824,
                    'huge' => $file['size'] >= 4294967296,
                    default => true,
                };
                if (!$matchActivity) {
                    continue;
                }
            }

            if ($minSizeBytes !== null && $file['size'] < $minSizeBytes) {
                continue;
            }
            if ($maxSizeBytes !== null && $file['size'] > $maxSizeBytes) {
                continue;
            }
            if ($minRatio !== null && $file['ratio'] < $minRatio) {
                continue;
            }
            if ($minUploadedBytes !== null && $file['transferred'] < $minUploadedBytes) {
                continue;
            }

            if ($query !== '') {
                if ($regexPattern !== null) {
                    $matched = preg_match($regexPattern, (string) $file['name']) === 1
                        || preg_match($regexPattern, (string) $file['hash']) === 1;
                    if (!$matched && $searchAlt && !empty($file['alt_names'])) {
                        foreach ($file['alt_names'] as $altName) {
                            if (preg_match($regexPattern, (string) $altName) === 1) {
                                $matched = true;
                                break;
                            }
                        }
                    }
                    if (!$matched) {
                        continue;
                    }
                } else {
                    $haystackRaw = (string) $file['name'];
                    if ($searchAlt && !empty($file['alt_names'])) {
                        $haystackRaw .= ' ' . implode(' ', $file['alt_names']);
                    }
                    $haystackRaw .= ' ' . $file['hash'];

                    $haystackNorm = self::normalizeForSearch($haystackRaw);
                    if (!self::matchesGroups($haystackNorm, $orGroups)) {
                        continue;
                    }
                }
            }

            $result[] = $file;
        }

        return ['files' => $result, 'error' => $error];
    }

    /**
     * Sort files by the given column and direction.
     *
     * @param list<array<string, mixed>> $files
     * @return list<array<string, mixed>>
     */
    public static function sort(array $files, string $sortBy = 'transferred', string $direction = 'desc'): array
    {
        $dir = strtolower($direction) === 'asc' ? 1 : -1;

        usort($files, static function (array $a, array $b) use ($sortBy, $dir): int {
            $cmp = match ($sortBy) {
                'name' => strnatcasecmp((string) $a['name'], (string) $b['name']),
                'size' => $a['size'] <=> $b['size'],
                'transferred' => $a['transferred'] <=> $b['transferred'],
                'ratio' => $a['ratio'] <=> $b['ratio'],
                'requested' => $a['requested'] <=> $b['requested'],
                'accepted' => $a['accepted'] <=> $b['accepted'],
                'accept_rate' => $a['accept_rate'] <=> $b['accept_rate'],
                'avg_per_accept' => $a['avg_per_accept'] <=> $b['avg_per_accept'],
                'date' => $a['date'] <=> $b['date'],
                'kad_publish_src' => $a['kad_publish_src'] <=> $b['kad_publish_src'],
                'priority' => $a['priority'] <=> $b['priority'],
                'extension' => strcmp((string) $a['extension_label'], (string) $b['extension_label']),
                'category' => strcmp((string) $a['category_label'], (string) $b['category_label']),
                default => $a['transferred'] <=> $b['transferred'],
            };

            if ($cmp === 0) {
                $cmp = $b['transferred'] <=> $a['transferred'];
            }
            if ($cmp === 0) {
                $cmp = strnatcasecmp((string) $a['name'], (string) $b['name']);
            }

            return $cmp * $dir;
        });

        return $files;
    }

    /**
     * Compute rich statistics for a list of files (plus optional global comparison).
     *
     * @param list<array<string, mixed>> $files
     * @param list<array<string, mixed>>|null $allFiles
     * @return array<string, mixed>
     */
    public static function analyze(array $files, ?array $allFiles = null): array
    {
        $count = count($files);
        $totalSize = 0;
        $totalTransferred = 0;
        $totalRequested = 0;
        $totalAccepted = 0;
        $sharedCount = 0;
        $unsharedCount = 0;
        $unsharedSize = 0;
        $ratioGe1Count = 0;
        $ratioGe5Count = 0;
        $largeFilesCount = 0;
        $altNamesCount = 0;
        $kadPublishedCount = 0;

        $sizes = [];
        $ratios = [];
        $uploads = [];

        $byCategory = [];
        $byExtension = [];
        $byPriority = [];
        $byYear = [];

        $ratioBuckets = [
            'zero' => ['label' => I18n::t('ratio_bucket.zero'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '0_025' => ['label' => I18n::t('ratio_bucket.0_025'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '025_05' => ['label' => I18n::t('ratio_bucket.025_05'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '05_1' => ['label' => I18n::t('ratio_bucket.05_1'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '1_2' => ['label' => I18n::t('ratio_bucket.1_2'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '2_5' => ['label' => I18n::t('ratio_bucket.2_5'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '5_10' => ['label' => I18n::t('ratio_bucket.5_10'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '10p' => ['label' => I18n::t('ratio_bucket.10p'), 'count' => 0, 'size' => 0, 'transferred' => 0],
        ];

        $sizeBuckets = [
            'lt_10m' => ['label' => I18n::t('size_bucket.lt_10m'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '10m_100m' => ['label' => I18n::t('size_bucket.10m_100m'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '100m_500m' => ['label' => I18n::t('size_bucket.100m_500m'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '500m_1g' => ['label' => I18n::t('size_bucket.500m_1g'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            '1g_4g' => ['label' => I18n::t('size_bucket.1g_4g'), 'count' => 0, 'size' => 0, 'transferred' => 0],
            'gt_4g' => ['label' => I18n::t('size_bucket.gt_4g'), 'count' => 0, 'size' => 0, 'transferred' => 0],
        ];

        $largestFile = null;
        $mostUploadedFile = null;
        $highestRatioFile = null;
        $mostRequestedFile = null;

        foreach ($files as $f) {
            $size = (int) $f['size'];
            $up = (int) $f['transferred'];
            $req = (int) $f['requested'];
            $acc = (int) $f['accepted'];
            $ratio = (float) $f['ratio'];

            $totalSize += $size;
            $totalTransferred += $up;
            $totalRequested += $req;
            $totalAccepted += $acc;

            $sizes[] = $size;
            $ratios[] = $ratio;
            $uploads[] = $up;

            if ($up > 0) {
                $sharedCount++;
            } else {
                $unsharedCount++;
                $unsharedSize += $size;
            }
            if ($ratio >= 1.0) {
                $ratioGe1Count++;
            }
            if ($ratio >= 5.0) {
                $ratioGe5Count++;
            }
            if ($size >= 4294967296) {
                $largeFilesCount++;
            }
            if (!empty($f['alt_names'])) {
                $altNamesCount++;
            }
            if ((int) $f['kad_publish_src'] > 0) {
                $kadPublishedCount++;
            }

            if ($largestFile === null || $size > $largestFile['size']) {
                $largestFile = $f;
            }
            if ($mostUploadedFile === null || $up > $mostUploadedFile['transferred']) {
                $mostUploadedFile = $f;
            }
            if ($highestRatioFile === null || $ratio > $highestRatioFile['ratio']) {
                $highestRatioFile = $f;
            }
            if ($mostRequestedFile === null || $req > $mostRequestedFile['requested']) {
                $mostRequestedFile = $f;
            }

            // Category aggregation
            $cat = (string) $f['category'];
            self::accumulateGroup($byCategory, $cat, (string) $f['category_label'], $size, $up, $req, $acc);

            // Extension aggregation
            $ext = (string) $f['extension'];
            self::accumulateGroup($byExtension, $ext, (string) $f['extension_label'], $size, $up, $req, $acc);

            // Priority aggregation
            $prioKey = (string) $f['priority'];
            self::accumulateGroup($byPriority, $prioKey, (string) $f['priority_label'], $size, $up, $req, $acc);

            // Year aggregation
            $yrKey = $f['date'] > 0 ? date('Y', (int) $f['date']) : '0';
            $yrLabel = $f['date'] > 0 ? $yrKey : I18n::t('year.none');
            self::accumulateGroup($byYear, $yrKey, $yrLabel, $size, $up, $req, $acc);

            // Ratio buckets
            $rb = match (true) {
                $up === 0 => 'zero',
                $ratio < 0.25 => '0_025',
                $ratio < 0.5 => '025_05',
                $ratio < 1.0 => '05_1',
                $ratio < 2.0 => '1_2',
                $ratio < 5.0 => '2_5',
                $ratio < 10.0 => '5_10',
                default => '10p',
            };
            $ratioBuckets[$rb]['count']++;
            $ratioBuckets[$rb]['size'] += $size;
            $ratioBuckets[$rb]['transferred'] += $up;

            // Size buckets
            $sb = match (true) {
                $size < 10485760 => 'lt_10m',
                $size < 104857600 => '10m_100m',
                $size < 524288000 => '100m_500m',
                $size < 1073741824 => '500m_1g',
                $size < 4294967296 => '1g_4g',
                default => 'gt_4g',
            };
            $sizeBuckets[$sb]['count']++;
            $sizeBuckets[$sb]['size'] += $size;
            $sizeBuckets[$sb]['transferred'] += $up;
        }

        // Finalize group stats
        $byCategory = self::finalizeGroups($byCategory, $totalTransferred, 'transferred');
        $byExtension = self::finalizeGroups($byExtension, $totalTransferred, 'transferred');
        $byPriority = self::finalizeGroups($byPriority, $totalTransferred, 'transferred');
        $byYear = self::finalizeGroups($byYear, $totalTransferred, 'key_asc');

        // Medians & averages
        $avgSize = $count > 0 ? $totalSize / $count : 0.0;
        $medianSize = self::median($sizes);
        $globalRatio = $totalSize > 0 ? $totalTransferred / $totalSize : 0.0;
        $avgRatio = $count > 0 ? array_sum($ratios) / $count : 0.0;
        $medianRatio = self::median($ratios);
        $acceptRate = $totalRequested > 0 ? $totalAccepted / $totalRequested : 0.0;
        $avgPerAccept = $totalAccepted > 0 ? $totalTransferred / $totalAccepted : 0.0;
        $avgPerRequest = $totalRequested > 0 ? $totalTransferred / $totalRequested : 0.0;

        // Pareto concentration & Gini coefficient
        $pareto = self::computePareto($uploads, $totalTransferred);

        // Rankings (Top 10 lists)
        $topUploaded = array_slice(self::sort($files, 'transferred', 'desc'), 0, 10);
        $topRatio = array_slice(self::sort($files, 'ratio', 'desc'), 0, 10);
        $topRequested = array_slice(self::sort($files, 'requested', 'desc'), 0, 10);

        $coldFiles = array_values(array_filter($files, static fn (array $f): bool => $f['transferred'] === 0));
        $topCold = array_slice(self::sort($coldFiles, 'size', 'desc'), 0, 10);

        $underServed = array_values(array_filter(
            $files,
            static fn (array $f): bool => $f['requested'] > 0 && $f['ratio'] < 1.0
        ));
        $topUnderServed = array_slice(self::sort($underServed, 'requested', 'desc'), 0, 10);

        // Global share comparison (when filtering)
        $shareOfGlobal = null;
        if ($allFiles !== null) {
            $allCount = count($allFiles);
            $allSize = 0;
            $allUp = 0;
            $allReq = 0;
            foreach ($allFiles as $af) {
                $allSize += (int) $af['size'];
                $allUp += (int) $af['transferred'];
                $allReq += (int) $af['requested'];
            }
            $shareOfGlobal = [
                'all_count' => $allCount,
                'count_pct' => $allCount > 0 ? $count / $allCount : 0.0,
                'size_pct' => $allSize > 0 ? $totalSize / $allSize : 0.0,
                'transferred_pct' => $allUp > 0 ? $totalTransferred / $allUp : 0.0,
                'requested_pct' => $allReq > 0 ? $totalRequested / $allReq : 0.0,
            ];
        }

        return [
            'summary' => [
                'count' => $count,
                'total_size' => $totalSize,
                'total_transferred' => $totalTransferred,
                'total_requested' => $totalRequested,
                'total_accepted' => $totalAccepted,
                'global_ratio' => $globalRatio,
                'avg_ratio' => $avgRatio,
                'median_ratio' => $medianRatio,
                'avg_size' => $avgSize,
                'median_size' => $medianSize,
                'accept_rate' => $acceptRate,
                'avg_per_accept' => $avgPerAccept,
                'avg_per_request' => $avgPerRequest,
                'shared_count' => $sharedCount,
                'shared_pct' => $count > 0 ? $sharedCount / $count : 0.0,
                'unshared_count' => $unsharedCount,
                'unshared_pct' => $count > 0 ? $unsharedCount / $count : 0.0,
                'unshared_size' => $unsharedSize,
                'ratio_ge1_count' => $ratioGe1Count,
                'ratio_ge1_pct' => $count > 0 ? $ratioGe1Count / $count : 0.0,
                'ratio_ge5_count' => $ratioGe5Count,
                'ratio_ge5_pct' => $count > 0 ? $ratioGe5Count / $count : 0.0,
                'large_files_count' => $largeFilesCount,
                'alt_names_count' => $altNamesCount,
                'kad_published_count' => $kadPublishedCount,
            ],
            'share_of_global' => $shareOfGlobal,
            'pareto' => $pareto,
            'highlights' => [
                'largest' => $largestFile,
                'most_uploaded' => $mostUploadedFile,
                'highest_ratio' => $highestRatioFile,
                'most_requested' => $mostRequestedFile,
            ],
            'breakdowns' => [
                'category' => $byCategory,
                'extension' => $byExtension,
                'priority' => $byPriority,
                'year' => $byYear,
                'ratio_buckets' => $ratioBuckets,
                'size_buckets' => $sizeBuckets,
            ],
            'rankings' => [
                'top_uploaded' => $topUploaded,
                'top_ratio' => $topRatio,
                'top_requested' => $topRequested,
                'top_cold' => $topCold,
                'top_underserved' => $topUnderServed,
            ],
        ];
    }

    /**
     * Extract available filter facets (categories, extensions, years, priorities) from full dataset.
     *
     * @param list<array<string, mixed>> $files
     * @return array<string, mixed>
     */
    public static function extractFacets(array $files): array
    {
        $categories = [];
        $extensions = [];
        $priorities = [];
        $years = [];

        foreach ($files as $f) {
            $categories[$f['category']] = ($categories[$f['category']] ?? 0) + 1;
            $extensions[$f['extension']] = ($extensions[$f['extension']] ?? 0) + 1;
            $priorities[$f['priority']] = [
                'label' => $f['priority_label'],
                'count' => ($priorities[$f['priority']]['count'] ?? 0) + 1,
            ];
            if ($f['date'] > 0) {
                $yr = date('Y', (int) $f['date']);
                $years[$yr] = ($years[$yr] ?? 0) + 1;
            }
        }

        arsort($categories);
        arsort($extensions);
        krsort($years);
        ksort($priorities);

        return [
            'categories' => $categories,
            'extensions' => $extensions,
            'priorities' => $priorities,
            'years' => $years,
        ];
    }

    /**
     * Parse search string into OR-separated groups of AND/NOT terms.
     * Supports quoted phrases ("one piece"), exclusions (-720p), and OR separator (| or OR).
     *
     * @return list<array{include: list<string>, exclude: list<string>}>
     */
    private static function parseQueryGroups(string $query): array
    {
        // Split by top-level OR / | outside quotes
        $rawGroups = preg_split('/\s+(?:\||OR)\s+/u', $query) ?: [$query];
        $groups = [];

        foreach ($rawGroups as $rawGroup) {
            $include = [];
            $exclude = [];

            if (preg_match_all('/(-?)"([^"]+)"|(\S+)/u', trim($rawGroup), $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    if ($m[2] !== '') {
                        $term = self::normalizeForSearch($m[2]);
                        if ($term === '') {
                            continue;
                        }
                        if ($m[1] === '-') {
                            $exclude[] = $term;
                        } else {
                            $include[] = $term;
                        }
                    } elseif (isset($m[3]) && $m[3] !== '') {
                        $tok = $m[3];
                        if (str_starts_with($tok, '-') && strlen($tok) > 1) {
                            $term = self::normalizeForSearch(substr($tok, 1));
                            if ($term !== '') {
                                $exclude[] = $term;
                            }
                        } else {
                            $term = self::normalizeForSearch($tok);
                            if ($term !== '') {
                                $include[] = $term;
                            }
                        }
                    }
                }
            }

            if ($include !== [] || $exclude !== []) {
                $groups[] = ['include' => $include, 'exclude' => $exclude];
            }
        }

        return $groups;
    }

    /**
     * @param list<array{include: list<string>, exclude: list<string>}> $groups
     */
    private static function matchesGroups(string $haystackNorm, array $groups): bool
    {
        if ($groups === []) {
            return true;
        }

        foreach ($groups as $group) {
            $ok = true;
            foreach ($group['include'] as $term) {
                if (!str_contains($haystackNorm, $term)) {
                    $ok = false;
                    break;
                }
            }
            if (!$ok) {
                continue;
            }
            foreach ($group['exclude'] as $term) {
                if (str_contains($haystackNorm, $term)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeForSearch(string $text): string
    {
        $lower = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        return strtr($lower, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'Á' => 'a', 'À' => 'a', 'Ä' => 'a', 'Â' => 'a', 'Ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'É' => 'e', 'È' => 'e', 'Ë' => 'e', 'Ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'Í' => 'i', 'Ì' => 'i', 'Ï' => 'i', 'Î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'Ó' => 'o', 'Ò' => 'o', 'Ö' => 'o', 'Ô' => 'o', 'Õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'Ú' => 'u', 'Ù' => 'u', 'Ü' => 'u', 'Û' => 'u',
            'ñ' => 'n', 'Ñ' => 'n', 'ç' => 'c', 'Ç' => 'c',
            'œ' => 'oe', 'Œ' => 'oe',
        ]);
    }

    /**
     * @param array<string, array<string, mixed>> $map
     */
    private static function accumulateGroup(array &$map, string $key, string $label, int $size, int $up, int $req, int $acc): void
    {
        if (!isset($map[$key])) {
            $map[$key] = [
                'key' => $key,
                'label' => $label,
                'count' => 0,
                'shared_count' => 0,
                'size' => 0,
                'transferred' => 0,
                'requested' => 0,
                'accepted' => 0,
            ];
        }
        $map[$key]['count']++;
        if ($up > 0) {
            $map[$key]['shared_count']++;
        }
        $map[$key]['size'] += $size;
        $map[$key]['transferred'] += $up;
        $map[$key]['requested'] += $req;
        $map[$key]['accepted'] += $acc;
    }

    /**
     * @param array<string, array<string, mixed>> $map
     * @return list<array<string, mixed>>
     */
    private static function finalizeGroups(array $map, int $totalTransferred, string $order): array
    {
        foreach ($map as &$g) {
            $g['ratio'] = $g['size'] > 0 ? $g['transferred'] / $g['size'] : 0.0;
            $g['accept_rate'] = $g['requested'] > 0 ? $g['accepted'] / $g['requested'] : 0.0;
            $g['upload_share'] = $totalTransferred > 0 ? $g['transferred'] / $totalTransferred : 0.0;
            $g['active_pct'] = $g['count'] > 0 ? $g['shared_count'] / $g['count'] : 0.0;
        }
        unset($g);

        if ($order === 'key_asc') {
            ksort($map);
            return array_values($map);
        }

        uasort($map, static fn (array $a, array $b): int => $b['transferred'] <=> $a['transferred']);
        return array_values($map);
    }

    /**
     * @param list<int|float> $values
     */
    private static function median(array $values): float
    {
        $n = count($values);
        if ($n === 0) {
            return 0.0;
        }
        sort($values);
        $mid = intdiv($n, 2);
        if ($n % 2 === 1) {
            return (float) $values[$mid];
        }
        return ($values[$mid - 1] + $values[$mid]) / 2.0;
    }

    /**
     * @param list<int> $uploads
     * @return array<string, float|int>
     */
    private static function computePareto(array $uploads, int $totalTransferred): array
    {
        $n = count($uploads);
        if ($n === 0 || $totalTransferred <= 0) {
            return [
                'top1_pct' => 0.0,
                'top5_pct' => 0.0,
                'top10_pct' => 0.0,
                'top20_pct' => 0.0,
                'files_for_50_pct' => 0,
                'files_for_80_pct' => 0,
                'gini' => 0.0,
            ];
        }

        rsort($uploads);

        $shareOfTop = static function (float $fraction) use ($uploads, $n, $totalTransferred): float {
            $k = max(1, (int) ceil($n * $fraction));
            $sum = 0;
            for ($i = 0; $i < $k && $i < $n; $i++) {
                $sum += $uploads[$i];
            }
            return $sum / $totalTransferred;
        };

        $cum = 0;
        $filesFor50 = 0;
        $filesFor80 = 0;
        foreach ($uploads as $idx => $val) {
            $cum += $val;
            if ($filesFor50 === 0 && $cum >= $totalTransferred * 0.5) {
                $filesFor50 = $idx + 1;
            }
            if ($filesFor80 === 0 && $cum >= $totalTransferred * 0.8) {
                $filesFor80 = $idx + 1;
                break;
            }
        }

        // Gini coefficient (ascending order)
        $asc = array_reverse($uploads);
        $weightedSum = 0.0;
        foreach ($asc as $i => $val) {
            $weightedSum += ($i + 1) * $val;
        }
        $gini = (2.0 * $weightedSum) / ($n * $totalTransferred) - (($n + 1.0) / $n);

        return [
            'top1_pct' => $shareOfTop(0.01),
            'top5_pct' => $shareOfTop(0.05),
            'top10_pct' => $shareOfTop(0.10),
            'top20_pct' => $shareOfTop(0.20),
            'files_for_50_pct' => $filesFor50,
            'files_for_80_pct' => $filesFor80,
            'gini' => max(0.0, min(1.0, $gini)),
        ];
    }
}
