@extends('glance::layouts.dashboard', ['currentPage' => 'coming-soon'])

@section('content')
    <section class="coming-soon" aria-labelledby="coming-soon">
        <div class="coming-soon-icon">
            @include('glance::partials.report-icon', ['name' => $pendingReport ?? 'events'])
        </div>
        <h2 id="coming-soon">{{ $locale->text('coming_soon') }}</h2>
    </section>
@endsection
