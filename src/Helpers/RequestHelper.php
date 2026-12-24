<?php

declare(strict_types=1);

namespace App\Helpers;

use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * RequestHelper: shared query parameter extraction for controllers.
 *
 * @package stopfen/steam-rest-api-php
 * @author @St0pfen
 * @version 1.0.0
 */
class RequestHelper
{
    /**
     * Read an integer query parameter clamped to [$min, $max].
     *
     * A bare `min()` only caps the upper end, so zero and negative values used
     * to be forwarded to the Steam API verbatim. Non-numeric input falls back
     * to $default.
     *
     * @param Request $request The HTTP request
     * @param string $key Query parameter name
     * @param int $default Value used when the parameter is absent or not numeric
     * @param int $min Smallest accepted value
     * @param int $max Largest accepted value
     * @return int Clamped integer
     */
    public static function clampedInt(Request $request, string $key, int $default, int $min, int $max): int
    {
        $raw = $request->getQueryParams()[$key] ?? $default;
        $value = is_numeric($raw) ? (int)$raw : $default;

        return max($min, min($value, $max));
    }

    /**
     * Read a query parameter that must be a positive integer (>= 1).
     *
     * Unlike clampedInt(), a present-but-invalid value is not silently
     * corrected to the minimum: the caller gets null and can answer 400,
     * so zero, negative or non-numeric `app_id`/`context_id` input is not
     * forwarded to the Steam API (issue #34).
     *
     * @param Request $request The HTTP request
     * @param string $key Query parameter name
     * @param int $default Value used when the parameter is absent
     * @return int|null The parsed value, the default when absent, or null when
     *                  the parameter is present but not a positive integer
     */
    public static function positiveInt(Request $request, string $key, int $default): ?int
    {
        $params = $request->getQueryParams();
        if (!array_key_exists($key, $params)) {
            return $default;
        }

        $raw = $params[$key];
        if (!is_numeric($raw)) {
            return null;
        }

        $value = (int)$raw;

        return $value >= 1 ? $value : null;
    }
}