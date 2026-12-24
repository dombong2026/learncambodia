@props(['panel', 'title', 'items', 'icon'])
<section data-dashboard-admin-summary="{{ $panel }}" class="premium-card learning-dashboard-panel flex min-w-0 flex-col p-6 sm:p-7" aria-label="{{ $title }}">
    <div class="flex items-start justify-between gap-3">
        <h3 class="text-lg font-black leading-6 text-[#0d2d5b] dark:text-[#fce0a7]">{{ $title }}</h3>
        <span class="premium-corner-icon" aria-hidden="true"><x-workspace-icon :name="$icon" /></span>
    </div>
    <ul class="mt-6 flex flex-1 flex-col gap-3">
        @foreach($items as $item)
            <li>
                @if($item['url'])
                    <a data-dashboard-admin-stat href="{{ $item['url'] }}" class="platform-hover-surface flex min-w-0 items-center gap-3 rounded-2xl border border-[#e6ecf3] bg-[#f5f7fa] p-3 transition dark:border-[#294665] dark:bg-[#193658]">
                @else
                    <div data-dashboard-admin-stat class="flex min-w-0 items-center gap-3 rounded-2xl border border-[#e6ecf3] bg-[#f5f7fa] p-3 dark:border-[#294665] dark:bg-[#193658]">
                @endif
                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-blue-100 text-blue-700 dark:bg-[#254669] dark:text-blue-200" aria-hidden="true"><x-workspace-icon :name="$item['icon']" class="h-5 w-5" /></span>
                    <span data-dashboard-admin-stat-label class="min-w-0 flex-1 break-words text-xs font-bold leading-5 text-[#203552] dark:text-[#e7effb]">{{ $item['label'] }}</span>
                    <strong data-dashboard-admin-stat-value class="shrink-0 text-xl font-black tabular-nums text-[#0d2d5b] dark:text-white" title="{{ number_format($item['value']) }}">{{ \App\Support\DashboardNumber::compact($item['value']) }}</strong>
                @if($item['url'])
                    </a>
                @else
                    </div>
                @endif
            </li>
        @endforeach
    </ul>
</section>
