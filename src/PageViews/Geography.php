<?php

namespace Piiizzzaaa\Glance\PageViews;

use Illuminate\Http\Request;
use MaxMind\Db\Reader;
use RuntimeException;
use Throwable;

final class Geography
{
    public const DIMENSION = 'geo_country';

    public const REGIONS = ['africa', 'asia', 'europe', 'north-america', 'south-america', 'oceania'];

    public static function enabled(): bool
    {
        $path = config('glance.geoip_database');

        return is_string($path) && $path !== '';
    }

    public function country(Request $request): string
    {
        $ip = $request->ip();
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return 'unknown';
        }

        $reader = null;
        try {
            // An atomic database replacement must become visible in long-lived PHP processes.
            $reader = new Reader(config('glance.geoip_database'));
            $code = $reader->get($ip)['country']['iso_code'] ?? null;

            return is_string($code) && preg_match('/^[A-Z]{2}$/D', $code) ? $code : 'unknown';
        } catch (Throwable) {
            return 'unknown';
        } finally {
            $reader?->close();
        }
    }

    public static function countries(): array
    {
        static $countries;

        return $countries ??= json_decode(
            file_get_contents(__DIR__.'/../../resources/data/world-countries.json') ?: throw new RuntimeException('Glance world map is missing.'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /** @return list<string>|null */
    public static function codes(?string $filter): ?array
    {
        if ($filter === null) {
            return null;
        }

        if (! in_array($filter, self::REGIONS, true)) {
            return [$filter];
        }

        return array_keys(array_filter(
            self::countries(),
            static fn (array $country, string $code): bool => strlen($code) === 2 && $country['region'] === $filter,
            ARRAY_FILTER_USE_BOTH,
        ));
    }
}
