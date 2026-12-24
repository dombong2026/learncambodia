<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Support\EmailTemplates;
use App\Support\EditorHtml;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class AdminEmailTemplateController extends Controller
{
    public function edit(Request $request): View
    {
        $locale = $request->validate(['template_locale' => ['nullable', Rule::in(EmailTemplates::LOCALES)]])['template_locale'] ?? 'en';
        $template = EmailTemplates::get('smtp_test', $locale);
        $preview = EmailTemplates::render($template, $locale, 'learner@example.test');

        return view('workspace.admin.email-templates', compact('locale', 'template', 'preview'));
    }

    public function preview(Request $request): View
    {
        [$locale, $template] = $this->validated($request);
        $preview = EmailTemplates::render($template, $locale, 'learner@example.test');

        return view('workspace.admin.email-templates', compact('locale', 'template', 'preview') + ['unsaved' => true]);
    }

    public function save(Request $request): RedirectResponse
    {
        [$locale, $template] = $this->validated($request);
        DB::table('email_templates')->upsert([[
            'template_key' => 'smtp_test', 'locale' => $locale,
            ...$template, 'created_at' => now(), 'updated_at' => now(),
        ]], ['template_key', 'locale'], ['subject', 'header_html', 'body_html', 'footer_html', 'updated_at']);
        Log::info('Email template saved.', ['actor_id' => $request->user()->getKey(), 'template' => 'smtp_test', 'locale' => $locale]);

        return to_route('admin.system-settings.email-templates', ['template_locale' => $locale])->with('status', 'Email template saved.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $locale = $request->validate(['template_locale' => ['required', Rule::in(EmailTemplates::LOCALES)]])['template_locale'];
        DB::table('email_templates')->where('template_key', 'smtp_test')->where('locale', $locale)->delete();
        Log::info('Email template restored.', ['actor_id' => $request->user()->getKey(), 'template' => 'smtp_test', 'locale' => $locale]);

        return to_route('admin.system-settings.email-templates', ['template_locale' => $locale])->with('status', 'Default template restored.');
    }

    private function validated(Request $request): array
    {
        $rules = [
            'template_locale' => ['required', Rule::in(EmailTemplates::LOCALES)],
            'subject' => ['required', 'string', 'max:180', 'not_regex:/[\x00-\x1f\x7f]/u'],
        ];
        foreach (EmailTemplates::SECTIONS as $section) {
            $rules[$section] = ['nullable', 'string', 'max:6000'];
            $rules[$section.'_html'] = ['nullable', 'string', 'max:20000'];
        }
        $data = $request->validate($rules);
        EmailTemplates::validateVariables($data['subject'], 'subject');
        $template = ['subject' => $data['subject']];
        foreach (EmailTemplates::SECTIONS as $section) {
            $html = $data[$section.'_html'] ?? null;
            if (blank($html)) {
                $html = nl2br(e($data[$section] ?? ''));
            }
            $template[$section.'_html'] = EmailTemplates::cleanSection($html, $section.'_html');
        }
        if (EditorHtml::text($template['body_html']) === '') {
            throw ValidationException::withMessages(['body_html' => 'The email body must contain readable text.']);
        }

        return [$data['template_locale'], $template];
    }
}
