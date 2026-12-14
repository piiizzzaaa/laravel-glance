<div class="table-scroll">
    <table class="measurement-table" aria-describedby="estimate-note">
        <thead>
            <tr>
                <th scope="col">{{ $locale->text('measurement') }}</th>
                <th scope="col">{{ $locale->text('samples') }}</th>
                <th scope="col">{{ $locale->text('median') }}</th>
                <th scope="col">{{ $locale->text('p95') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($eventMeasurements as $measurement)
                <tr>
                    <th scope="row">{{ $locale->label($measurement['label']) }}</th>
                    <td>{{ $locale->number($measurement['samples']) }}</td>
                    @foreach (['median', 'p95'] as $percentile)
                        <td>
                            @if ($measurement[$percentile] === null)
                                —
                            @else
                                ≤ {{ $locale->text('value_with_unit', [
                                    'value' => $locale->number(ceil($measurement[$percentile] * 100 / $measurement['divisor']) / 100, 2),
                                    'unit' => $measurement['unit'],
                                ]) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<p id="estimate-note">{{ $locale->text('estimate_note') }}</p>
