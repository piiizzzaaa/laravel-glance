<section id="doi-referrers" aria-labelledby="doi-referrers-heading">
    <h2 id="doi-referrers-heading">{{ $locale->text('doi_referrers') }}</h2>
    @if ($doiReferrers['total'] > 0)
        @php
            $counts = $doiReferrers['domains'];
            $domains = array_diff_key($counts, ['unknown' => true, 'other' => true]);
            $rows = [];
            foreach (array_slice($domains, 0, 25, true) as $domain => $count) {
                $rows[] = ['label' => $domain, 'count' => $count];
            }
            $other = ($counts['other'] ?? 0) + array_sum(array_slice($domains, 25));
            if ($other > 0) {
                $rows[] = ['label' => $locale->text('traffic_other'), 'count' => $other];
            }
            $rows[] = ['label' => $locale->text('doi_referrer_unknown'), 'count' => $counts['unknown'] ?? 0];
            $untracked = $doiReferrers['total'] - array_sum($counts);
            if ($untracked > 0) {
                $rows[] = ['label' => $locale->text('doi_referrer_untracked'), 'count' => $untracked];
            }
        @endphp
        <p class="report-context">{{ $locale->text('doi_referrer_scope') }}</p>
        <ul class="ranked-chart traffic-ranking">
            @foreach ($rows as $row)
                @php($share = 100 * $row['count'] / $doiReferrers['total'])
                <li>
                    <div class="ranked-row">
                        <span class="ranked-name">{{ $row['label'] }}</span>
                        <span class="traffic-ranking-value">{{ $locale->number($row['count']) }}
                            <small>{{ $locale->number($share, 1) }}&nbsp;%</small>
                        </span>
                    </div>
                    <div class="ranked-track" aria-hidden="true"><span style="width: {{ $share }}%"></span></div>
                </li>
            @endforeach
        </ul>
    @else
        <p>{{ $locale->text('no_route_views') }}</p>
    @endif
</section>
