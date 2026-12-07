@extends('glance::layouts.dashboard', ['currentPage' => 'live'])

@section('content')
    <div class="live-report" data-live-url="{{ route('glance.live', ['ticker' => 1], absolute: false) }}" data-live-timezone="{{ config('app.timezone', 'UTC') }}"
        data-response-label="{{ $locale->text('live_response_time') }}" data-size-label="{{ $locale->text('live_html_size') }}">
        <section class="live-report-chart" aria-labelledby="live-page-views">
            @include('glance::partials.live-chart')
        </section>
        <section aria-labelledby="live-ticker-title">
            <h2 id="live-ticker-title">{{ $locale->text('live_ticker') }}</h2>
            <dl class="live-averages">
                <div>
                    <dt>{{ $locale->text('live_average_response_time') }}</dt>
                    <dd data-live-average-response>—</dd>
                </div>
                <div>
                    <dt>{{ $locale->text('live_average_html_size') }}</dt>
                    <dd data-live-average-size>—</dd>
                </div>
            </dl>
            <p data-live-empty hidden>{{ $locale->text('live_ticker_empty') }}</p>
            <ol class="live-ticker" data-live-ticker hidden></ol>
        </section>
    </div>
    <script src="{{ route('glance.live.script', absolute: false) }}" defer></script>
@endsection
