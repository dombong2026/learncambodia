@extends('layouts.workspace')
@section('title', __($manage ? 'bugs.center' : 'bugs.mine'))
@section('heading', __($manage ? 'bugs.center' : 'bugs.mine'))
@section('content')
@include('bugs.errors')
@forelse($reports as $report)
    <article class="mb-5 min-w-0 break-words rounded-2xl border p-5">
        <h2 class="font-bold">{{ $report->reference }} · {{ __('bugs.'.$report->category) }}</h2>
        <p>{{ $report->created_at }} · {{ __('bugs.'.$report->status) }}</p>
        <p class="my-3 whitespace-pre-wrap">{{ $report->description }}</p>
        @if($manage)
            <p>{{ $report->page_url }}</p>
            <form class="mt-4 grid gap-3" method="post" action="{{ route('admin.bugs.update', $report) }}">
                @csrf
                @method('PATCH')
                @foreach(['status' => \App\Models\BugReport::STATUSES, 'priority' => \App\Models\BugReport::PRIORITIES] as $field => $options)
                    <label>{{ __('bugs.'.$field) }}
                        <select name="{{ $field }}" class="w-full rounded-lg border p-2 dark:bg-slate-900">
                            @foreach($options as $key)
                                <option value="{{ $key }}" @selected($report->$field === $key)>{{ __('bugs.'.$key) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <label>{{ __('bugs.assign') }}
                    <select name="assigned_to" class="w-full rounded-lg border p-2 dark:bg-slate-900">
                        <option value="">—</option>
                        @foreach($admins as $id => $name)
                            <option value="{{ $id }}" @selected($report->assigned_to == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('bugs.notes') }}
                    <textarea name="resolution_notes" maxlength="4000" class="w-full rounded-lg border p-2 dark:bg-slate-900">{{ $report->resolution_notes }}</textarea>
                </label>
                <button class="rounded-lg bg-amber-400 p-3 font-bold text-slate-950">{{ __('bugs.save') }}</button>
            </form>
        @endif
    </article>
@empty
    <p>{{ __('bugs.empty') }}</p>
@endforelse
{{ $reports->links() }}
@endsection
