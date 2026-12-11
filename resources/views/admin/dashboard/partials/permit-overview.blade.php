@if ($recentPermits !== null)
    <div class="grid min-w-0 grid-cols-1 items-stretch gap-4 {{ $permitAnalytics !== null ? '@min-[54rem]:grid-cols-[minmax(0,2fr)_minmax(17rem,1fr)]' : '' }}">
        @include('admin.dashboard.partials.recent')

        @if ($permitAnalytics !== null)
            @include('admin.dashboard.partials.permit-analytics')
        @endif
    </div>
@endif
