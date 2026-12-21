<?php

namespace Piiizzzaaa\Glance\Http;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Piiizzzaaa\Glance\PageViews\Geography;

final class DashboardLocale
{
    public const LANGUAGES = ['en' => 'English', 'de' => 'Deutsch', 'es' => 'Español', 'fr' => 'Français'];

    private ?string $selected = null;

    public function __construct(private readonly Translator $translator) {}

    public function useRequest(Request $request): void
    {
        $requested = $request->query('lang');

        if (is_string($requested) && isset(self::LANGUAGES[$requested])) {
            $this->selected = $requested;

            if ($request->hasSession()) {
                $request->session()->put('glance.locale', $requested);
            }

            return;
        }

        $stored = $request->hasSession() ? $request->session()->get('glance.locale') : null;
        $this->selected = is_string($stored) && isset(self::LANGUAGES[$stored]) ? $stored : null;
    }

    public function code(): string
    {
        return $this->selected ?? str_replace('_', '-', $this->translator->getLocale());
    }

    public function language(): string
    {
        $language = strtolower(explode('-', $this->code(), 2)[0]);

        return isset(self::LANGUAGES[$language]) ? $language : 'en';
    }

    /**
     * @param  array<string, string>  $replace
     */
    public function text(string $key, array $replace = []): string
    {
        return $this->translate('glance::dashboard.'.$key, $replace);
    }

    public function label(string $label): string
    {
        return str_contains($label, '::') ? $this->translate($label) : $label;
    }

    public function date(string $date, string $format = 'D MMM'): string
    {
        return CarbonImmutable::parse($date)->locale($this->code())->isoFormat($format);
    }

    public function range(CarbonImmutable $from, CarbonImmutable $through, bool $withTime = false): string
    {
        if ($withTime) {
            return $this->date($from->toIso8601String(), 'L LT').' – '.$this->date($through->toIso8601String(), 'L LT');
        }

        $start = $this->date($from->toDateString(), 'L');

        return $from->isSameDay($through) ? $start : $start.' – '.$this->date($through->toDateString(), 'L');
    }

    /**
     * @param  array<string, string>  $customLabels
     */
    public function dimensionValue(string $value, array $customLabels, ?string $dimension = null): string
    {
        if (array_key_exists($value, $customLabels)) {
            return $this->label($customLabels[$value]);
        }

        if (in_array($dimension, ['language', 'locale'], true) && preg_match('/^[a-z]{2,3}$/D', $value) && extension_loaded('intl')) {
            $name = \Locale::getDisplayLanguage($value, $this->code());
            if ($name !== false && $name !== '' && $name !== $value) {
                return $name.' ('.$value.')';
            }
        }

        return match ($value) {
            'unknown', 'bot', 'desktop', 'mobile', 'tablet', 'campaign', 'direct', 'internal',
            'search', 'social', 'referral', 'doi', 'other' => $this->text('traffic_'.$value),
            default => $value,
        };
    }

    public function number(int|float $value, int $precision = 0): string
    {
        if (extension_loaded('intl')) {
            return Number::format($value, precision: $precision, locale: $this->code());
        }

        [$decimal, $group] = match (strtolower(explode('-', $this->code(), 2)[0])) {
            'de', 'es' => [',', '.'],
            'fr' => [',', "\u{202F}"],
            default => ['.', ','],
        };

        return number_format($value, $precision, $decimal, $group);
    }

    public function geography(string $value): string
    {
        if (in_array($value, Geography::REGIONS, true)) {
            return $this->text('geo_'.$value);
        }

        if ($value === 'unknown') {
            return $this->text('traffic_unknown');
        }

        if (preg_match('/^[A-Z]{2}$/D', $value) && extension_loaded('intl')) {
            $name = \Locale::getDisplayRegion('en_'.$value, $this->code());
            if ($name !== false && $name !== '' && $name !== $value) {
                return $name;
            }
        }

        return Geography::countries()[$value]['name'] ?? $value;
    }

    public function bytes(int|float|null $bytes): string
    {
        if ($bytes === null) {
            return '—';
        }

        return match (true) {
            $bytes < 1024 => $this->number($bytes).' B',
            $bytes < 1048576 => $this->number($bytes / 1024, 1).' KiB',
            $bytes < 1073741824 => $this->number($bytes / 1048576, 1).' MiB',
            default => $this->number($bytes / 1073741824, 1).' GiB',
        };
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function translate(string $key, array $replace = []): string
    {
        $value = $this->translator->get($key, $replace, $this->selected);

        return $value === $key ? $this->translator->get($key, $replace, 'en') : $value;
    }
}
