@php
    $portions = app(\App\Services\CustomerVendorTrackingService::class)->forOrder($order);
    $stageIcons = ['review' => 'hourglass-split', 'accepted' => 'check-circle', 'preparing' => 'box-seam', 'ready' => 'check2-square', 'shipping' => 'truck', 'delivered' => 'bag-check'];
@endphp
<section class="care-tracking" aria-labelledby="care-tracking-title">
    <h2 id="care-tracking-title"><i class="bi bi-truck" aria-hidden="true"></i> {{ orderUiText('tracking_title') }}</h2>
    @forelse($portions as $portion)
        <div class="care-tracking__portion">
            @if(count($portions) > 1)
                <strong>{{ orderUiText('tracking_portion', ['number' => $loop->iteration]) }}</strong>
            @endif
            <p class="care-tracking__current">{{ orderUiText('tracking.'.($portion['stage'] ?? 'waiting')) }}</p>
            <ol class="care-tracking__steps">
                @foreach($portion['steps'] as $step)
                    <li @class(['is-complete' => $step['done'], 'is-current' => $step['current']]) @if($step['current']) aria-current="step" @endif>
                        <span class="care-tracking__icon"><i class="bi bi-{{ $stageIcons[$step['stage']] }}" aria-hidden="true"></i></span>
                        <strong>{{ orderUiText('tracking.'.$step['stage']) }}</strong>
                        @if($step['date'])
                            @php($date = \Illuminate\Support\Carbon::parse($step['date']))
                            <time datetime="{{ $date->toIso8601String() }}">{{ $date->format('Y/m/d · H:i') }}</time>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    @empty
        <p class="care-tracking__current">{{ orderUiText('tracking_unavailable') }}</p>
    @endforelse
</section>
