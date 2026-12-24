@extends('layouts.workspace')
@section('title', 'Email Templates')
@section('heading', 'Email Templates')
@section('description', 'Manage branded transactional email content and preview changes before saving.')

@section('content')
@php
    $panel = 'rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900';
    $field = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-950 dark:text-slate-100';
    $button = 'rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-600';
@endphp
<div class="max-w-6xl space-y-5">
    <section class="{{ $panel }} flex flex-wrap items-center justify-between gap-3">
        <div><h2 class="text-lg font-bold">SMTP test</h2><p class="text-sm text-slate-500 dark:text-slate-400">The first active template. Other email types retain their existing delivery.</p></div>
        <nav aria-label="Template language" class="flex flex-wrap gap-2">
            @foreach(['en'=>'English','km'=>'ភាសាខ្មែរ','zh'=>'简体中文'] as $code=>$label)
                <a href="{{ route('admin.system-settings.email-templates', ['template_locale'=>$code]) }}" @if($code === $locale) aria-current="page" @endif class="{{ $button }} {{ $code === $locale ? 'bg-blue-700 text-white' : '' }}">{{ $label }}</a>
            @endforeach
        </nav>
    </section>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-400 p-4 text-sm text-red-700 dark:text-red-300">{{ $errors->first() }}</div>
    @endif
    <section class="{{ $panel }}">
        <h2 class="text-lg font-bold">Template variables</h2>
        <p class="mt-1 text-sm">Copy these placeholders into the subject or rich-text content. They are replaced with safe text when sending.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach(\App\Support\EmailTemplates::VARIABLES as $variable)
                <code class="rounded-lg border border-slate-300 px-2 py-1 text-xs dark:border-slate-600">[[{{ $variable }}]]</code>
            @endforeach
        </div>
    </section>
    <form method="POST" action="{{ route('admin.system-settings.email-templates.save') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="template_locale" value="{{ $locale }}">
        <section class="{{ $panel }} space-y-3">
            <label for="email-subject" class="block font-semibold">Subject</label>
            <input id="email-subject" name="subject" class="{{ $field }}" required maxlength="180" value="{{ old('subject', $template['subject']) }}">
        </section>
        @foreach(['header'=>'Header','body'=>'Body','footer'=>'Footer'] as $section=>$label)
            <section class="{{ $panel }} space-y-3">
                <h2 id="email-{{ $section }}-label" class="font-bold">{{ $label }}</h2>
                @if($section === 'header')<p class="text-sm text-slate-500 dark:text-slate-400">The current uploaded light-mode brand logo is included automatically. Legacy bundled logos are not used.</p>@endif
                <x-rich-editor :id="'email-'.$section" :name="$section" :html-name="$section.'_html'" context="email"
                    :labelled-by="'email-'.$section.'-label'" :required="$section === 'body'" :max-length="6000"
                    :value="old($section, \App\Support\EditorHtml::courseText($template[$section.'_html']))"
                    :html="old($section.'_html', $template[$section.'_html'])" />
            </section>
        @endforeach
        <div class="flex flex-wrap gap-3">
            <button type="submit" class="rounded-xl bg-blue-700 px-5 py-2.5 text-sm font-bold text-white">Save changes</button>
            <button type="submit" formaction="{{ route('admin.system-settings.email-templates.preview') }}" class="{{ $button }}">Preview unsaved changes</button>
        </div>
    </form>
    <section class="{{ $panel }} space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-bold">{{ !empty($unsaved) ? 'Unsaved preview' : 'Saved template preview' }}</h2>
            <span class="text-xs text-slate-500">Sample recipient · no email sent</span>
        </div>
        <p class="break-words text-sm"><strong>Subject:</strong> {{ $preview['subject'] }}</p>
        <details open><summary class="cursor-pointer py-2 font-semibold">Desktop preview</summary>
            <iframe title="Desktop email preview" sandbox class="block h-[480px] w-full rounded-xl border bg-white" srcdoc="{{ view('mail.branded', $preview)->render() }}"></iframe>
        </details>
        <details><summary class="cursor-pointer py-2 font-semibold">Mobile preview</summary>
            <iframe title="Mobile email preview" sandbox width="360" height="560" class="block max-w-full rounded-xl border bg-white" srcdoc="{{ view('mail.branded', $preview)->render() }}"></iframe>
        </details>
        <details><summary class="cursor-pointer py-2 font-semibold">Plain-text alternative</summary><pre class="whitespace-pre-wrap break-words rounded-xl bg-slate-100 p-4 text-sm dark:bg-slate-950">{{ $preview['plain'] }}</pre></details>
        <p class="text-xs text-slate-500 dark:text-slate-400">Email clients may adapt colors in dark mode. The email itself uses a readable light surface.</p>
        <a href="{{ route('admin.system-settings.smtp') }}" class="inline-block font-semibold text-blue-700 dark:text-blue-300">Send a saved template test email in SMTP settings</a>
    </section>
    <form method="POST" action="{{ route('admin.system-settings.email-templates.reset') }}" class="{{ $panel }} space-y-3">
        @csrf
        <input type="hidden" name="template_locale" value="{{ $locale }}">
        <p class="text-sm">Restore the built-in content for this language only. This does not change your SMTP connection or other languages.</p>
        <details><summary class="cursor-pointer font-semibold">Restore default template</summary>
            <button type="submit" class="mt-3 rounded-xl border border-red-400 px-4 py-2 text-sm font-bold text-red-700 dark:text-red-300">Confirm restore defaults</button>
        </details>
    </form>
</div>
@endsection
