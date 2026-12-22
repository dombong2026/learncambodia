@extends('layouts.workspace')
@section('title', 'Email Templates')
@section('heading', 'Email Templates')
@section('description', 'Manage the platform email library, customization status and staff responsibility.')
@section('content')
<div class="max-w-full min-w-0 space-y-5">
    @if($errors->any())<p role="alert" class="rounded-xl border border-red-400 p-4 text-red-700 dark:text-red-300">{{ $errors->first() }}</p>@endif
    <div class="grid gap-3 sm:grid-cols-3">
        @foreach([['All templates',$catalog->count()],['Connected flows',$catalog->where('live',true)->count()],['Awaiting event integration',$catalog->where('live',false)->count()]] as [$label,$count])
            <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900"><p class="text-sm text-slate-500 dark:text-slate-400">{{ $label }}</p><strong class="mt-1 block text-2xl">{{ $count }}</strong></div>
        @endforeach
    </div>
    <section id="email-template-library" class="min-w-0 rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
        <div class="border-b border-slate-200 p-4 dark:border-slate-700">
            <h2 class="font-bold">Template library</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">English, Khmer and Chinese. Disabling a connected template restores its safe built-in content; essential emails are never suppressed. Unconnected templates are available to configure and test, not automatically sent.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm" aria-label="Email template library">
                <thead class="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-950 dark:text-slate-300"><tr>
                    @foreach(['Template','Team / assigned staff','Delivery','Customization','Actions'] as $heading)<th scope="col" class="px-4 py-3">{{ $heading }}</th>@endforeach
                </tr></thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                @foreach($catalog as $key => $definition)
                    @php($settings = $definition['settings'])
                    <tr class="align-middle">
                        <td class="min-w-44 px-4 py-3"><div class="flex items-center gap-2"><x-workspace-icon name="email-template" class="h-5 w-5 shrink-0 text-blue-600 dark:text-blue-300"/><strong>{{ $definition['label'] }}</strong></div><span class="ml-7 text-xs text-slate-500">EN · KM · ZH</span></td>
                        <td class="min-w-40 px-4 py-3"><div>{{ \App\Support\EmailTemplates::TEAMS[$settings['team']] }}</div><div class="text-xs text-slate-500 dark:text-slate-400">{{ $staff->get($settings['assigned_user_id'])?->name ?? 'Unassigned' }}</div></td>
                        <td class="px-4 py-3"><span class="rounded-full border px-2 py-1 text-xs {{ $definition['live'] ? 'border-emerald-400 text-emerald-700 dark:text-emerald-300' : 'border-slate-400 text-slate-500 dark:text-slate-300' }}">{{ $definition['live'] ? 'Connected' : 'Not connected' }}</span></td>
                        <td class="px-4 py-3">{{ $settings['enabled'] ? 'Enabled' : 'Disabled' }}</td>
                        <td class="px-4 py-3"><div class="flex flex-wrap gap-2">
                            <a href="{{ route('admin.system-settings.email-templates', ['template_key'=>$key]) }}" aria-label="Configure {{ $definition['label'] }}" class="rounded-lg border border-blue-400 px-3 py-2 font-semibold text-blue-700 dark:text-blue-300">Configure</a>
                            <form method="POST" action="{{ route('admin.system-settings.email-templates.settings') }}">@csrf<input type="hidden" name="template_key" value="{{ $key }}"><input type="hidden" name="enabled" value="{{ $settings['enabled'] ? '0' : '1' }}"><button type="submit" aria-label="{{ $settings['enabled'] ? 'Disable' : 'Enable' }} {{ $definition['label'] }}" class="rounded-lg border border-slate-400 px-3 py-2 font-semibold">{{ $settings['enabled'] ? 'Disable' : 'Enable' }}</button></form>
                        </div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
