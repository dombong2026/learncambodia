@extends('layouts.workspace')
@section('title', __('enrollment.title'))
@section('heading', __('enrollment.title'))
@section('heading_action')
    <a href="{{ route('account.saved-courses.index', ['lang' => app()->getLocale()]) }}" class="learning-manager-control">{{ __('saved_courses.title') }}</a>
    <a href="{{ route('account.courses.index', ['lang' => app()->getLocale()]) }}" class="learning-manager-control learning-manager-primary">{{ __('enrollment.browse') }}</a>
@endsection
@section('content')
@if(isset($enrollmentCounts))
<section aria-label="{{ __('enrollment.summary') }}" class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4" data-enrollment-summary>
    @foreach(['approved', 'pending', 'declined', 'cancelled'] as $state)
        <div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <p class="text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('enrollment.status_'.$state) }}</p>
            <p class="mt-1 text-2xl font-extrabold tabular-nums">{{ number_format(($enrollmentCounts[$state] ?? 0) + ($state === 'declined' ? ($enrollmentCounts['rejected'] ?? 0) : 0)) }}</p>
        </div>
    @endforeach
</section>
@endif
<p class="mb-4 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('enrollment.access_note') }}</p>
<x-learning-manager-table :items="$enrollments" name="Course" empty="No enrollment requests yet.">
    @foreach($enrollments as $enrollment)
        @php
            $course = $enrollment->course;
            $locale = ['lang' => app()->getLocale()];
            $published = $course->status === 'published' && $course->published_at?->lte(now()) && $course->category?->is_published;
            $catalog = $published && !$course->superseded_at && !$course->deactivated_at;
            $lessons = $enrollment->status === 'approved' && $published ? route('account.enrollments.show', [$enrollment] + $locale) : null;
            $started = $enrollment->started_at || $enrollment->last_opened_lesson_id || $enrollment->lesson_progress_exists
                || $enrollment->attempts_exists || $enrollment->exam_attempts_exists || $enrollment->homework_submissions_exists;
            $status = $enrollment->status === 'rejected' ? 'declined' : $enrollment->status;
            $statusLabel = in_array($status, ['approved','pending','declined','cancelled'], true) ? __('enrollment.status_'.$status) : ucfirst($status);
            $quote = $enrollment->pricing_quote;
            $price = match ($quote['model'] ?? null) {
                'paid' => isset($quote['amount_minor'], $quote['currency']) ? \App\Support\CoursePricing::formatAmount($quote['amount_minor'], $quote['currency']) : null,
                'membership' => isset($quote['plan']) ? __('detail.membership_plan', ['plan' => $quote['plan']]) : null,
                default => null,
            };
            $primary = $lessons ? ['url' => $lessons, 'label' => $started ? __('learning_path.continue') : __('detail.start_course')]
                : ($catalog ? ['url' => route('courses.show', [$course] + $locale), 'label' => __('enrollment.view_course')] : null);
        @endphp
        <x-learning-manager-row :number="$enrollments->firstItem() + $loop->index" :record="$course"
            :category="$course->category?->name" :level="$course->cefr_level ?? 'All'" :measure="$course->modules_count"
            :status="ucfirst($enrollment->status)" :status-label="$statusLabel" :href="$lessons"
            :secondary="$price ? __('enrollment.requested_terms', ['terms' => $price]) : null"
            :primary-action="$primary"
            :status-note="$enrollment->status === 'approved' && !$lessons ? __('enrollment.unavailable') : ($status === 'pending' ? __('enrollment.pending_note') : null)">
            @if($lessons)<a href="{{ $lessons }}">Open lessons</a>@endif
            @if($lessons)<a href="{{ route('account.enrollments.show', [$enrollment, 'view' => 'curriculum'] + $locale) }}">{{ __('enrollment.curriculum') }}</a>@endif
            @if($catalog)<a href="{{ route('courses.show', [$course] + $locale) }}">Preview</a>@endif
            @if(in_array($enrollment->status, ['pending', 'approved'], true))
                <form method="post" action="{{ route('account.enrollments.cancel', [$enrollment] + $locale) }}" data-learning-delete="Cancel your enrollment in “{{ $course->title }}”?">
                    @csrf @method('DELETE')
                    <button class="learning-manager-delete" type="submit">Cancel enrollment</button>
                </form>
            @endif
        </x-learning-manager-row>
    @endforeach
</x-learning-manager-table>
@endsection
