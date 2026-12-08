<?php

declare(strict_types=1);

require_once __DIR__ . '/I18n.php';
require_once __DIR__ . '/KnownMetParser.php';
require_once __DIR__ . '/Formatter.php';
require_once __DIR__ . '/StatsAnalyzer.php';

/**
 * Resolve the default known.met path.
 */
function resolveKnownMetPath(?string $override = null): string
{
    if ($override !== null && trim($override) !== '') {
        return $override;
    }

    $envPath = getenv('KNOWN_MET_PATH');
    if (is_string($envPath) && trim($envPath) !== '') {
        return $envPath;
    }

    $candidates = [
        dirname(__DIR__) . '/known.met',
        (getenv('HOME') ?: '') . '/.aMule/known.met',
        (getenv('HOME') ?: '') . '/.eMule/config/known.met',
    ];

    foreach ($candidates as $candidate) {
        if ($candidate !== '' && is_file($candidate) && is_readable($candidate)) {
            return $candidate;
        }
    }

    return dirname(__DIR__) . '/known.met';
}
