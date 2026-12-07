<?php

namespace Piiizzzaaa\Glance\Http;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Number;

final class DashboardLocale
{
    public function __construct(private readonly Translator $translator) {}

    public function code(): string
    {
        return str_replace('_', '-', $this->translator->getLocale());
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

    public function date(string $date): string
    {
        return CarbonImmutable::parse($date)->locale($this->code())->isoFormat('D MMM');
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

    /**
     * @param  array<string, string>  $replace
     */
    private function translate(string $key, array $replace = []): string
    {
        $value = $this->translator->get($key, $replace);

        return $value === $key ? $this->translator->get($key, $replace, 'en') : $value;
    }
}
