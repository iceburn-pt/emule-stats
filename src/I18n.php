<?php

declare(strict_types=1);

namespace AmuleStats;

final class I18n
{
    public const SUPPORTED = [
        'es' => ['name' => 'Español', 'short' => 'ES', 'html' => 'es', 'dec' => ',', 'thou' => '.', 'pct_space' => ''],
        'en' => ['name' => 'English', 'short' => 'EN', 'html' => 'en', 'dec' => '.', 'thou' => ',', 'pct_space' => ''],
        'fr' => ['name' => 'Français', 'short' => 'FR', 'html' => 'fr', 'dec' => ',', 'thou' => ' ', 'pct_space' => ' '],
        'pt' => ['name' => 'Português (PT)', 'short' => 'PT', 'html' => 'pt-PT', 'dec' => ',', 'thou' => '.', 'pct_space' => ''],
    ];

    private static string $locale = 'en';

    /** @var array<string, array<string, string>> */
    private static array $catalogs = [];

    public static function setLocale(string $locale): string
    {
        $normalized = self::normalizeLocale($locale) ?? 'en';
        self::$locale = $normalized;
        self::loadCatalog($normalized);
        return $normalized;
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function htmlLang(): string
    {
        return self::SUPPORTED[self::$locale]['html'] ?? 'en';
    }

    public static function decimalSep(): string
    {
        return self::SUPPORTED[self::$locale]['dec'] ?? '.';
    }

    public static function thousandsSep(): string
    {
        return self::SUPPORTED[self::$locale]['thou'] ?? ',';
    }

    public static function percentSpace(): string
    {
        return self::SUPPORTED[self::$locale]['pct_space'] ?? '';
    }

    public static function normalizeLocale(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        $clean = strtolower(trim($raw));
        // Handle POSIX locales like pt_PT.UTF-8, fr_FR.UTF-8, en-US
        $clean = (string) preg_replace('/\..*$/', '', $clean);
        $clean = str_replace('_', '-', $clean);
        $primary = explode('-', $clean)[0];

        return array_key_exists($primary, self::SUPPORTED) ? $primary : null;
    }

    public static function detectForWeb(?string $queryLang, ?string $cookieLang, ?string $acceptLang): string
    {
        if (($l = self::normalizeLocale($queryLang)) !== null) {
            return self::setLocale($l);
        }
        if (($l = self::normalizeLocale($cookieLang)) !== null) {
            return self::setLocale($l);
        }
        if ($acceptLang !== null && trim($acceptLang) !== '') {
            $parts = explode(',', $acceptLang);
            $ranked = [];
            foreach ($parts as $idx => $part) {
                $segs = explode(';', trim($part));
                $tag = trim($segs[0]);
                $q = 1.0;
                if (isset($segs[1]) && preg_match('/q=([0-9.]+)/', $segs[1], $m)) {
                    $q = (float) $m[1];
                }
                $ranked[] = ['tag' => $tag, 'q' => $q, 'idx' => $idx];
            }
            usort($ranked, static fn (array $a, array $b): int => ($b['q'] <=> $a['q']) ?: ($a['idx'] <=> $b['idx']));
            foreach ($ranked as $entry) {
                if (($l = self::normalizeLocale($entry['tag'])) !== null) {
                    return self::setLocale($l);
                }
            }
        }

        return self::setLocale('en');
    }

    public static function detectForCli(?string $flagLang): string
    {
        if (($l = self::normalizeLocale($flagLang)) !== null) {
            return self::setLocale($l);
        }
        foreach (['AMULE_STATS_LANG', 'LC_ALL', 'LC_MESSAGES', 'LANG'] as $env) {
            $val = getenv($env);
            if (is_string($val) && ($l = self::normalizeLocale($val)) !== null) {
                return self::setLocale($l);
            }
        }
        return self::setLocale('en');
    }

    /**
     * Translate a key with optional :placeholder substitutions.
     *
     * @param array<string, string|int|float> $params
     */
    public static function t(string $key, array $params = []): string
    {
        self::loadCatalog(self::$locale);
        $text = self::$catalogs[self::$locale][$key] ?? null;

        if ($text === null && self::$locale !== 'en') {
            self::loadCatalog('en');
            $text = self::$catalogs['en'][$key] ?? null;
        }
        if ($text === null) {
            $text = $key;
        }

        if ($params !== []) {
            $replace = [];
            foreach ($params as $k => $v) {
                $replace[':' . $k] = (string) $v;
            }
            $text = strtr($text, $replace);
        }

        return $text;
    }

    public static function categoryLabel(string $categoryKey): string
    {
        return self::t('cat.' . $categoryKey);
    }

    public static function priorityLabel(int $priority): string
    {
        $key = 'prio.' . $priority;
        self::loadCatalog(self::$locale);
        if (isset(self::$catalogs[self::$locale][$key])) {
            return self::$catalogs[self::$locale][$key];
        }
        return self::t('prio.other', ['id' => $priority]);
    }

    public static function extensionLabel(string $ext): string
    {
        if ($ext === KnownMetParser::NO_EXTENSION) {
            return self::t('ext.none');
        }
        return $ext;
    }

    public static function extensionOptionLabel(string $ext): string
    {
        if ($ext === KnownMetParser::NO_EXTENSION) {
            return self::t('ext.none');
        }
        return '.' . $ext;
    }

    private static function loadCatalog(string $locale): void
    {
        if (isset(self::$catalogs[$locale])) {
            return;
        }
        $path = dirname(__DIR__) . '/lang/' . $locale . '.php';
        if (is_file($path)) {
            $loaded = require $path;
            self::$catalogs[$locale] = is_array($loaded) ? $loaded : [];
        } else {
            self::$catalogs[$locale] = [];
        }
    }
}
