@php
    $countries = [];
    foreach (\Piiizzzaaa\Glance\PageViews\Geography::countries() as $code => $shape) {
        if (strlen($code) === 2) {
            $countries[$code] = $locale->geography($code);
        }
    }
    if (preg_match('/^[A-Z]{2}$/D', $filters->geography ?? '')) {
        $countries[$filters->geography] ??= $locale->geography($filters->geography);
    }
    if (class_exists(\Collator::class)) {
        (new \Collator($locale->code()))->asort($countries);
    } else {
        natcasesort($countries);
    }
@endphp
<section class="filter-section" aria-labelledby="geo-filter-heading">
    <h3 id="geo-filter-heading">{{ $locale->text('geo_filter') }}</h3>
    <form class="trend-filter geo-filter" data-filter-form action="{{ route($pageRoute, $pageParameters) }}" method="get">
        @foreach ($pageContext + array_diff_key($filters->query(), ['geo' => true]) as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <select name="geo" aria-labelledby="geo-filter-heading">
            <option value="" @selected($filters->geography === null)>{{ $locale->text('geo_all') }}</option>
            <optgroup label="{{ $locale->text('geo_regions') }}">
                @foreach (\Piiizzzaaa\Glance\PageViews\Geography::REGIONS as $region)
                    <option value="{{ $region }}" @selected($filters->geography === $region)>{{ $locale->geography($region) }}</option>
                @endforeach
            </optgroup>
            <optgroup label="{{ $locale->text('geo_countries') }}">
                @foreach ($countries as $code => $label)
                    <option value="{{ $code }}" @selected($filters->geography === $code)>{{ $label }}</option>
                @endforeach
            </optgroup>
            <option value="unknown" @selected($filters->geography === 'unknown')>{{ $locale->text('traffic_unknown') }}</option>
        </select>
        @include('glance::partials.filter-countdown')
        <noscript><button type="submit">{{ $locale->text('apply') }}</button></noscript>
    </form>
</section>
