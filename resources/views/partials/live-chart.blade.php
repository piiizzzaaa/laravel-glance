<h2 class="report-heading" id="live-page-views">
    @include('glance::partials.report-icon', ['name' => 'live'])
    {{ $locale->text('live_page_views') }}
</h2>
<p class="metric" data-live-total>—</p>
<div class="live-chart" data-live-chart aria-hidden="true" hidden></div>
<div class="live-chart-scale" data-live-chart-scale hidden aria-hidden="true">
    <span>−59 s</span><span>−30 s</span><span>{{ $locale->text('live_now') }}</span>
</div>
<p role="status" data-live-status hidden>{{ $locale->text('live_unavailable') }}</p>
