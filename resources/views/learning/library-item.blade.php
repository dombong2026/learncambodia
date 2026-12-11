@extends('layouts.public')
@section('title', $item->title.' · Digital Library')
@push('public_styles')
    <link rel="stylesheet" href="{{ asset('css/student-library.css?v=1') }}">
    <link rel="stylesheet" href="{{ asset('css/library-premium-reader.css') }}?v=2">
@endpush

@section('content')
@php($locale = ['lang' => app()->getLocale()])
<div class="lc-library">
    <div class="lc-lib-frame lc-lib-section">
        <nav class="lc-lib-actions lc-lib-detail-nav" aria-label="Library navigation">
            <a class="lc-lib-button" href="{{ route('learning.library', $locale) }}">Back to Library</a>
            @if($student)<a class="lc-lib-button" href="{{ route('account.library.index', $locale) }}">My Library</a>@endif
        </nav>
        @if(session('status')) <p class="lc-lib-message" role="status">{{ session('status') }}</p> @endif
        @foreach($errors->all() as $message) <p class="lc-lib-message lc-lib-error" role="alert">{{ $message }}</p> @endforeach
        <article class="lc-lib-details lc-book-details">
            <aside class="lc-book-side">
                <x-student-library-cover :item="$item"/>
                @if($canAccess && $item->readable())<a class="lc-lib-button lc-lib-button--primary lc-book-read" href="{{ route('library.reader', [$item] + $locale) }}">Read now</a>@endif
                <dl class="lc-book-meta">
                    @if($item->page_count)<div><dt>Pages</dt><dd>{{ $item->page_count }}</dd></div>@endif
                    @if($item->audioTracks->isNotEmpty())<div><dt>Audio lessons</dt><dd>{{ $item->audioTracks->pluck('lesson')->unique()->count() }}</dd></div>@endif
                    <div><dt>Format</dt><dd>{{ $item->format() }}</dd></div>
                    <div><dt>Access</dt><dd>{{ \App\Models\LibraryItem::ACCESS[$item->access] }}</dd></div>
                    @if($item->language)<div><dt>Language</dt><dd>{{ $item->language }}</dd></div>@endif
                </dl>
            </aside>
            <div class="lc-book-info">
                <div class="lc-lib-meta">
                    <span>{{ $item->format() }}</span>
                    <span>{{ \App\Models\LibraryItem::KINDS[$item->kind] }}</span>
                    <span>{{ \App\Models\LibraryItem::ACCESS[$item->access] }}</span>
                </div>
                <h1>{{ $item->title }}</h1>
                @if($item->author)<p class="lc-lib-by">{{ $item->author }}</p>@endif
                @if($item->topic)<p class="lc-lib-by"><a class="lc-book-topic" href="{{ route('learning.library', ['topic' => $item->topic] + $locale) }}#collection">{{ $item->topic }}</a></p>@endif
                @if($item->description)<h2 class="lc-book-heading">About this document</h2><p class="lc-lib-description">{{ $item->description }}</p>@endif
                @if($loan)
                    <p class="lc-lib-message">Due <time datetime="{{ $loan->due_at->toIso8601String() }}">{{ $loan->due_at->format('j M Y, H:i T') }}</time></p>
                @elseif($item->access === 'loan')
                    <p class="lc-lib-by">{{ $available > 0 ? $available.' '.Str::plural('copy', $available).' available' : 'All copies are checked out' }} · {{ $item->loan_days }}-day loan</p>
                @endif

                <div class="lc-lib-actions">
                    @if($canAccess && $item->canDownload())
                        <a class="lc-lib-button {{ $item->readable() ? '' : 'lc-lib-button--primary' }}" href="{{ route('library.download', $item) }}">Download {{ $item->format() }}</a>
                    @endif
                    @if($student)
                        @if($item->access === 'loan' && !$loan && $available > 0)
                            <form action="{{ route('account.library.borrow', $item) }}" method="post">@csrf
                                <button class="lc-lib-button lc-lib-button--primary">Borrow for {{ $item->loan_days }} days</button>
                            </form>
                        @endif
                        @if($loan)
                            <form action="{{ route('account.library.return', $loan) }}" method="post">@csrf @method('PATCH')
                                <button class="lc-lib-button">Return item</button>
                            </form>
                        @endif
                        <form action="{{ route($saved ? 'account.library.unsave' : 'account.library.save', $item) }}" method="post">@csrf
                            @if($saved) @method('DELETE') @endif
                            <button class="lc-lib-button">{{ $saved ? 'Remove from saved' : 'Save to My Library' }}</button>
                        </form>
                    @elseif(!auth()->check())
                        <a class="lc-lib-button" href="{{ \App\Support\ReadingReturn::authUrl(request(), 'login') }}">
                            {{ $item->access === 'loan' ? 'Sign in to borrow' : ($item->access === 'students' ? 'Sign in to access' : 'Sign in to save') }}
                        </a>
                    @elseif($item->access !== 'open')
                        <p class="lc-lib-by">Available to active student accounts.</p>
                    @endif
                </div>
                @if($canAccess && $item->format() === 'PDF')
                    <p class="lc-book-reading-note"><x-workspace-icon name="book-open"/> Your last page and personal page bookmarks can be saved in this browser. Reopen the reader to continue.</p>
                @endif
                @if($item->format() === 'PDF')
                    <h2 class="lc-book-heading">What's inside</h2>
                    <div class="lc-book-contents">
                        @forelse($item->reader_sections ?? [] as $section)
                            <div>
                                @if($canAccess)
                                    <a class="lc-book-topic" href="{{ route('library.reader', [$item, 'page' => $section['page']] + $locale) }}">{{ $section['title'] }}</a>
                                @else
                                    <span>{{ $section['title'] }}</span>
                                @endif
                                <small>Page {{ $section['page'] }}</small>
                            </div>
                        @empty
                            @if($item->audioTracks->isEmpty())<p>Read the document online and navigate using the page controls or available PDF bookmarks.</p>@endif
                        @endforelse
                        @foreach($item->audioTracks->groupBy('lesson') as $lesson => $tracks)
                            <div><span>Lesson {{ str_pad($lesson, 2, '0', STR_PAD_LEFT) }}</span><small>{{ $tracks->count() }} {{ Str::plural('track', $tracks->count()) }}</small></div>
                        @endforeach
                    </div>
                @endif
            </div>
        </article>
    </div>
</div>
@endsection
