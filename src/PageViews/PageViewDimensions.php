<?php

namespace Piiizzzaaa\Glance\PageViews;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\AcceptHeader;

final class PageViewDimensions
{
    /** @return array<string, string> */
    public function dashboardLabels(): array
    {
        $labels = [];

        foreach (array_intersect(self::BUILT_IN, config('glance.page_view_dimensions', self::BUILT_IN)) as $dimension) {
            $labels[$dimension] = 'glance::dashboard.traffic_'.$dimension;
        }

        foreach ($this->definitions() as $dimension => $definition) {
            $labels[$dimension] = $definition['label'];
        }

        return $labels;
    }

    public const BUILT_IN = ['browser', 'os', 'device', 'referrer', 'source', 'language', 'locale'];

    private const SEARCH_HOSTS = [
        'google.com', 'google.de', 'google.fr', 'google.es', 'google.co.uk', 'google.ca',
        'bing.com', 'duckduckgo.com', 'search.yahoo.com', 'ecosia.org', 'brave.com', 'qwant.com', 'baidu.com',
    ];

    private const SOCIAL_HOSTS = [
        'facebook.com', 'instagram.com', 'linkedin.com', 'reddit.com', 't.co', 'tiktok.com', 'x.com', 'bsky.app',
    ];

    public const DOI_HOSTS = ['doi.org', 'dx.doi.org'];

    public const DOI_REFERRER = 'doi_referrer';

    /**
     * @return array<string, string>
     */
    public function server(Request $request): array
    {
        $enabled = array_fill_keys(config('glance.page_view_dimensions', self::BUILT_IN), true);
        $values = [];

        if (array_intersect_key($enabled, array_fill_keys(['browser', 'os', 'device'], true)) !== []) {
            $values = $this->agent($request);
        }

        if (isset($enabled['referrer']) || isset($enabled['source'])) {
            $host = $this->referrerHost($request);
            $ownHost = $this->normalizeHost($request->getHost());
            $external = $host !== null && $host !== $ownHost;

            if ($external && str_contains($host, '.') && preg_match('/[a-z]/', $host) && ! filter_var($host, FILTER_VALIDATE_IP)) {
                $values['referrer'] = $host;
            }

            $campaign = $request->query('utm_source');
            $campaign = is_string($campaign) ? trim($campaign) : '';
            $values['source'] = match (true) {
                strtolower($campaign) === 'doi' => 'doi',
                $campaign !== '' => 'campaign',
                $host === null => 'direct',
                ! $external => 'internal',
                in_array($host, self::DOI_HOSTS, true) => 'doi',
                $this->matchesHost($host, self::SEARCH_HOSTS) => 'search',
                $this->matchesHost($host, self::SOCIAL_HOSTS) => 'social',
                default => 'referral',
            };
        }

        if (isset($enabled['language'])) {
            $language = AcceptHeader::fromString(substr((string) $request->header('Accept-Language'), 0, 512))->first();
            $values['language'] = $this->language(($language?->getQuality() ?? 0) > 0 ? $language->getValue() : '');
        }

        if (isset($enabled['locale'])) {
            $values['locale'] = $this->language(app()->getLocale());
        }

        $geography = Geography::enabled() ? [Geography::DIMENSION => app(Geography::class)->country($request)] : [];

        return array_intersect_key($values, $enabled) + $geography + $this->custom(
            (array) $request->attributes->get('glance.dimensions', []),
            client: false,
        );
    }

    /**
     * @return array<string, array{label: string, values: array<string, string>, client?: bool}>
     */
    public function definitions(): array
    {
        return array_filter(
            array_diff_key(config('glance.custom_page_view_dimensions', []), array_fill_keys([...self::BUILT_IN, Geography::DIMENSION, self::DOI_REFERRER], true)),
            static fn ($key): bool => is_string($key) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $key) === 1,
            ARRAY_FILTER_USE_KEY,
        );
    }

    public function hasClientDimensions(): bool
    {
        foreach ($this->definitions() as $definition) {
            if ($definition['client'] ?? false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    public function custom(array $values, bool $client): array
    {
        $dimensions = [];

        foreach ($this->definitions() as $key => $definition) {
            $value = $values[$key] ?? null;

            if (($definition['client'] ?? false) === $client
                && is_string($value)
                && $value !== ''
                && strlen($value) <= 100
                && array_key_exists($value, $definition['values'])) {
                $dimensions[$key] = $value;
            }
        }

        return $dimensions;
    }

    /**
     * @return array{browser: string, os: string, device: string}
     */
    private function agent(Request $request): array
    {
        $ua = strtolower(substr((string) $request->userAgent(), 0, 1024));
        $platform = trim(strtolower((string) $request->header('Sec-CH-UA-Platform')), '" ');
        $bot = preg_match('/bot\b|crawler|spider|slurp|headlesschrome/', $ua) === 1;
        $os = match (true) {
            $bot => 'unknown',
            str_contains($ua, 'android') || $platform === 'android' => 'Android',
            str_contains($ua, 'cros ') || $platform === 'chrome os' => 'ChromeOS',
            preg_match('/iphone|ipad|ipod/', $ua) === 1 || $platform === 'ios' => 'iOS',
            str_contains($ua, 'windows') || $platform === 'windows' => 'Windows',
            str_contains($ua, 'macintosh') || $platform === 'macos' => 'macOS',
            str_contains($ua, 'linux') || $platform === 'linux' => 'Linux',
            default => 'unknown',
        };

        return [
            'browser' => match (true) {
                $bot => 'bot',
                preg_match('~(?:edg|edga|edgios|edge)/~', $ua) === 1 => 'Edge',
                preg_match('~(?:opr|opera|opios)/~', $ua) === 1 => 'Opera',
                str_contains($ua, 'samsungbrowser/') => 'Samsung Internet',
                preg_match('~(?:firefox|fxios)/~', $ua) === 1 => 'Firefox',
                preg_match('~(?:chrome|crios)/~', $ua) === 1 => 'Chrome',
                str_contains($ua, 'chromium/') => 'Chromium',
                str_contains($ua, 'safari/') => 'Safari',
                default => 'unknown',
            },
            'os' => $os,
            'device' => match (true) {
                $bot => 'bot',
                str_contains($ua, 'ipad') || str_contains($ua, 'tablet') => 'tablet',
                preg_match('/iphone|ipod|mobile/', $ua) === 1 || $request->header('Sec-CH-UA-Mobile') === '?1' => 'mobile',
                $os === 'Android' => 'tablet',
                in_array($os, ['ChromeOS', 'Windows', 'macOS', 'Linux'], true) => 'desktop',
                default => 'unknown',
            },
        ];
    }

    private function referrerHost(Request $request): ?string
    {
        $parts = parse_url(substr((string) $request->header('Referer'), 0, 2048));

        if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = $this->normalizeHost($parts['host'] ?? '');

        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ? $host : null;
    }

    private function normalizeHost(string $host): string
    {
        return preg_replace('/^www\./', '', strtolower(rtrim($host, '.')));
    }

    /**
     * @param  list<string>  $domains
     */
    private function matchesHost(string $host, array $domains): bool
    {
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    private function language(string $tag): string
    {
        return preg_match('/^([a-z]{2,3})(?:[-_]|$)/i', $tag, $matches)
            ? strtolower($matches[1]) : 'unknown';
    }
}
