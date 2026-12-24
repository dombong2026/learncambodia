<section class="sm-panel" aria-label="Content calendar">
    <div class="sm-heading"><h2>Content calendar</h2><span>Cambodia time · scheduled and published posts</span></div>
    @php($calendarParams = array_filter(['destination'=>$destination,'calendar'=>$calendar['mode']]))
    <div class="sm-calendar-nav">
        @if($calendar['previous']->year >= 2000)<a class="sm-button" href="{{ route('admin.social-media.calendar',$calendarParams + ['calendar_date'=>$calendar['previous']->toDateString()]) }}">Previous</a>@endif
        <strong>{{ $calendar['mode'] === 'month' ? $calendar['start']->format('F Y') : $calendar['start']->format('d M').' – '.$calendar['end']->copy()->subDay()->format('d M Y') }}</strong>
        @if($calendar['next']->year <= 2099)<a class="sm-button" href="{{ route('admin.social-media.calendar',$calendarParams + ['calendar_date'=>$calendar['next']->toDateString()]) }}">Next</a>@endif
        @foreach(['month'=>'Month','week'=>'Week'] as $mode=>$label)
            <a class="sm-button" @if($calendar['mode']===$mode) aria-current="page" @endif href="{{ route('admin.social-media.calendar',array_replace($calendarParams,['calendar'=>$mode,'calendar_date'=>$calendar['anchor']->toDateString()])) }}">{{ $label }}</a>
        @endforeach
        <a class="sm-link" href="{{ route('admin.social-media.calendar',$calendarParams) }}">Today</a>
    </div>
    <form method="get" action="{{ route('admin.social-media.calendar') }}" class="sm-form sm-calendar-filter" aria-label="Filter calendar destinations">
        <input type="hidden" name="calendar" value="{{ $calendar['mode'] }}">
        <input type="hidden" name="calendar_date" value="{{ $calendar['anchor']->toDateString() }}">
        <label>Calendar destination<select name="destination"><option value="">All destinations</option>@foreach($pages as $page)<option value="{{ $page->id }}" @selected($destination === $page->id)>{{ $page->name }} · {{ $page->destinationLabel() }}</option>@endforeach</select></label>
        <div><button type="submit" class="sm-button">Filter calendar</button></div>
    </form>
    @if($calendar['truncated'])<p class="sm-notice">Showing the first 500 events in this period. Use a week view for a shorter range.</p>@endif
    <div class="sm-calendar-grid">
        @for($i=1;$i<$calendar['start']->dayOfWeekIso;$i++)<div class="sm-calendar-spacer" aria-hidden="true"></div>@endfor
        @foreach($calendar['days'] as $day)
            <div class="sm-calendar-day" @if($day['date']->isToday()) data-today @endif>
                <strong>{{ $day['date']->format('D d') }}</strong>
                @foreach($day['posts'] as $event)
                    <a class="sm-calendar-event" href="{{ route('admin.social-media.posts.review',$event) }}">
                        <small>{{ ($event->status==='published' ? $event->published_at : $event->scheduled_at)->copy()->timezone(config('social-publishing.timezone'))->format('H:i') }} · {{ ucfirst($event->status) }}</small>
                        <span>{{ $event->page->name }}: {{ \Illuminate\Support\Str::limit($event->body,65) }}</span>
                    </a>
                @endforeach
            </div>
        @endforeach
    </div>
</section>
