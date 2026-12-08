<?php

declare(strict_types=1);

namespace AmuleStats;

final class Formatter
{
    public static function bytes(int|float $bytes, int $precision = 2): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB'];
        $power = (int) floor(log((float) $bytes, 1024));
        $power = min($power, count($units) - 1);
        $value = $bytes / (1024 ** $power);

        $dec = I18n::decimalSep();
        $thou = I18n::thousandsSep();

        if ($power === 0) {
            return number_format($value, 0, $dec, $thou) . ' B';
        }

        return number_format($value, $precision, $dec, $thou) . ' ' . $units[$power];
    }

    public static function number(int|float $value, int $decimals = 0): string
    {
        return number_format((float) $value, $decimals, I18n::decimalSep(), I18n::thousandsSep());
    }

    public static function ratio(float $ratio): string
    {
        $dec = I18n::decimalSep();
        $thou = I18n::thousandsSep();

        if ($ratio >= 100) {
            return number_format($ratio, 0, $dec, $thou) . 'x';
        }
        if ($ratio >= 10) {
            return number_format($ratio, 1, $dec, $thou) . 'x';
        }
        return number_format($ratio, 2, $dec, $thou) . 'x';
    }

    public static function percent(float $fraction, int $decimals = 1): string
    {
        return number_format($fraction * 100, $decimals, I18n::decimalSep(), I18n::thousandsSep())
            . I18n::percentSpace() . '%';
    }

    public static function date(int $timestamp, string $format = 'Y-m-d H:i'): string
    {
        if ($timestamp <= 0) {
            return '—';
        }
        return date($format, $timestamp);
    }

    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
