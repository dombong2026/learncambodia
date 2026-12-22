@extends(request()->routeIs('bugs.form') ? 'layouts.workspace' : 'layouts.public')
@section('title', __('bugs.report'))
@section('heading', __('bugs.report'))
@section('content')
<section class="mx-auto max-w-2xl px-4 py-10 sm:py-16">
    @unless(request()->routeIs('bugs.form'))
        <h1 class="text-3xl font-bold">{{ __('bugs.report') }}</h1>
    @endunless
    <p class="my-4">{{ __('bugs.hint') }}</p>
    @if(session('bug_reference'))
        <p role="status" class="my-4 font-semibold">{{ __('bugs.received') }} <bdi>{{ session('bug_reference') }}</bdi></p>
    @endif
    @auth
        <a class="underline" href="{{ route('bugs.mine', ['lang' => app()->getLocale()]) }}">{{ __('bugs.mine') }}</a>
    @endauth
    @include('bugs.errors')
    <form class="mt-6 grid gap-5" method="post" action="{{ route('bugs.store', ['lang' => app()->getLocale()]) }}">
        @csrf
        <input hidden name="website" tabindex="-1" autocomplete="off">
        <label>{{ __('bugs.category') }}
            <select required class="mt-2 block w-full rounded-xl border p-3 dark:bg-slate-900" name="category">
                @foreach(\App\Models\BugReport::CATEGORIES as $key)
                    <option value="{{ $key }}" @selected(old('category') === $key)>{{ __('bugs.'.$key) }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('bugs.url') }}
            <input type="url" name="page_url" maxlength="2048" value="{{ old('page_url') }}" class="mt-2 block w-full rounded-xl border p-3 dark:bg-slate-900">
        </label>
        <label>{{ __('bugs.description') }}
            <textarea required minlength="10" maxlength="4000" rows="6" name="description" class="mt-2 block w-full rounded-xl border p-3 dark:bg-slate-900">{{ old('description') }}</textarea>
        </label>
        <button type="submit" class="rounded-xl bg-amber-400 px-5 py-3 font-bold text-slate-950">{{ __('bugs.send') }}</button>
    </form>
</section>
@endsection
