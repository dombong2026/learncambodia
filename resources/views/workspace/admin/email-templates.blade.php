@extends('layouts.workspace')
@section('title', 'Email Templates')
@section('heading', 'Email Templates')
@section('description', 'Manage branded transactional email content and preview changes before saving.')

@push('workspace_styles')
    <link rel="stylesheet" href="{{ asset('css/email-template-editor.css') }}?v=1">
@endpush
@section('content')
@php
    $panel = 'rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900';
    $field = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-950 dark:text-slate-100';
    $button = 'rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-600';
@endphp
<div class="max-w-full min-w-0 space-y-5" data-email-template-editor>
    <script defer src="{{ asset('js/email-template-editor.js') }}?v=1"></script>
    <a href="{{ route('admin.system-settings.email-templates') }}" class="inline-flex items-center gap-2 text-sm font-bold text-blue-700 dark:text-blue-300"><x-workspace-icon name="arrow-left" class="h-4 w-4"/> All email templates</a>
    <section class="{{ $panel }} flex flex-wrap items-center justify-between gap-3">
        <div><h2 class="text-lg font-bold">{{ $definition['label'] }}</h2><p class="text-sm text-slate-500 dark:text-slate-400">{{ $definition['live'] ? 'Connected email flow' : 'Not connected to an event yet — configuration and test delivery only.' }}</p></div>
        <nav aria-label="Template language" class="flex flex-wrap gap-2">
            @foreach(['en'=>'English','km'=>'ភាសាខ្មែរ','zh'=>'简体中文'] as $code=>$label)
                <a href="{{ route('admin.system-settings.email-templates', ['template_key'=>$key, 'template_locale'=>$code]) }}" @if($code === $locale) aria-current="page" @endif class="{{ $button }} {{ $code === $locale ? 'bg-blue-700 text-white' : '' }}">{{ $label }}</a>
            @endforeach
        </nav>
    </section>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-400 p-4 text-sm text-red-700 dark:text-red-300">{{ $errors->first() }}</div>
    @endif
    <div class="email-template-grid">
    <form method="POST" action="{{ route('admin.system-settings.email-templates.save') }}" class="min-w-0 space-y-4" id="email-template-content">
        @csrf
        <input type="hidden" name="template_key" value="{{ $key }}">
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
    <aside class="min-w-0 space-y-4 email-template-tools">
        <section class="{{ $panel }} space-y-3">
            <h2 class="text-lg font-bold">Text elements</h2>
            <p class="text-sm text-slate-500 dark:text-slate-400">Choose a text field, then insert an element at the cursor. Variables contain only escaped text.</p>
            @foreach(['Heading'=>'Heading','Paragraph'=>'Paragraph','Bullet list'=>'Bullet list','Numbered list'=>'Numbered list'] as $value=>$label)
                <button type="button" data-email-element="{{ $value }}" class="{{ $button }} mr-1 mb-1">{{ $label }}</button>
            @endforeach
            <h3 class="font-semibold">Dynamic variables</h3>
            @foreach(\App\Support\EmailTemplates::VARIABLES as $variable)
                <button type="button" data-email-variable="[[{{ $variable }}]]" class="block w-full break-all rounded-lg border border-slate-300 p-2 text-left text-xs font-mono dark:border-slate-600">[[{{ $variable }}]]</button>
            @endforeach
            <p class="text-xs text-slate-500 dark:text-slate-400" data-email-element-status role="status">Security links and the approved logo are managed automatically.</p>
        </section>
        <section class="{{ $panel }} space-y-3">
            <h2 class="text-lg font-bold">Responsibility</h2>
            <form method="POST" action="{{ route('admin.system-settings.email-templates.settings') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="template_key" value="{{ $key }}">
                <input type="hidden" name="template_locale" value="{{ $locale }}">
                <input type="hidden" name="return_to_editor" value="1">
                <label class="block text-sm font-semibold">Team<select name="team" class="{{ $field }}">@foreach(\App\Support\EmailTemplates::TEAMS as $team=>$label)<option value="{{ $team }}" @selected($settings['team'] === $team)>{{ $label }}</option>@endforeach</select></label>
                <label class="block text-sm font-semibold">Assigned administrator<select name="assigned_user_id" class="{{ $field }}"><option value="">Unassigned</option>@foreach($staff as $user)<option value="{{ $user->id }}" @selected((int)$settings['assigned_user_id'] === $user->id)>{{ $user->name }}</option>@endforeach</select></label>
                <label class="block text-sm font-semibold">Customization<select name="enabled" class="{{ $field }}"><option value="1" @selected($settings['enabled'])>Enabled</option><option value="0" @selected(!$settings['enabled'])>Disabled — built-in fallback</option></select></label>
                <button class="{{ $button }}">Save responsibility</button>
            </form>
            <p class="text-xs text-slate-500 dark:text-slate-400">Assignment records ownership only. It does not grant permissions, forward security emails, or connect an inbox.</p>
        </section>
    </aside>
    </div>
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
        <form method="POST" action="{{ route('admin.system-settings.email-templates.test') }}" class="space-y-2">
            @csrf
            <input type="hidden" name="template_key" value="{{ $key }}"><input type="hidden" name="template_locale" value="{{ $locale }}">
            <label for="email-test-recipient" class="block font-semibold">Test recipient</label>
            <div class="flex flex-wrap gap-2"><input id="email-test-recipient" type="email" name="recipient" value="{{ auth()->user()->email }}" required maxlength="255" class="{{ $field }} flex-1 min-w-40"><button class="{{ $button }}">Send test email</button></div>
            <p class="text-xs text-slate-500">Uses saved content and sample data only. No real password reset or invitation token is generated.</p>
        </form>
    </section>
    <form method="POST" action="{{ route('admin.system-settings.email-templates.reset') }}" class="{{ $panel }} space-y-3">
        @csrf
        <input type="hidden" name="template_key" value="{{ $key }}">
        <input type="hidden" name="template_locale" value="{{ $locale }}">
        <p class="text-sm">Restore the built-in content for this language only. This does not change your SMTP connection or other languages.</p>
        <details><summary class="cursor-pointer font-semibold">Restore default template</summary>
            <button type="submit" class="mt-3 rounded-xl border border-red-400 px-4 py-2 text-sm font-bold text-red-700 dark:text-red-300">Confirm restore defaults</button>
        </details>
    </form>
</div>
@endsection
