<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\EmailTemplates;
use App\Support\EditorHtml;
use App\Support\OutboundMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class AdminEmailTemplateController extends Controller
{
    private function key(Request $request): string
    {
        return $request->validate(['template_key' => ['nullable', Rule::in(array_keys(EmailTemplates::catalog()))]])['template_key'] ?? 'smtp_test';
    }

    private function locale(Request $request): string
    {
        return $request->validate(['template_locale' => ['nullable', Rule::in(EmailTemplates::LOCALES)]])['template_locale'] ?? 'en';
    }

    private function staff()
    {
        return User::query()->whereIn('role', [User::ROLE_ADMIN, User::ROLE_SUPERADMIN])->where('account_status', 'active')
            ->orderBy('name')->get()->filter(fn (User $user) => AdminAccess::can($user, 'settings'))->values();
    }

    public function edit(Request $request): View
    {
        if (! $request->filled('template_key')) {
            $staff = $this->staff()->keyBy('id');
            $catalog = collect(EmailTemplates::catalog())->map(fn ($definition, $key) => $definition + ['settings' => EmailTemplates::settings($key)]);
            return view('workspace.admin.email-template-list', compact('catalog', 'staff'));
        }
        $key = $this->key($request);
        $locale = $this->locale($request);

        return $this->editor($key, $locale, EmailTemplates::get($key, $locale));
    }

    private function editor(string $key, string $locale, array $template, bool $unsaved = false): View
    {
        $definition = EmailTemplates::definition($key);
        $context = ['recipient_name' => 'Sample learner', 'reference_title' => 'Sample course or request', 'status_detail' => 'Sample message for preview only.'];
        $preview = EmailTemplates::render($template, $locale, 'learner@example.test', $context);
        $preview = EmailTemplates::withAction($preview, $definition['copy'][$locale][2] ?? null, rtrim(config('app.url'), '/').'/');
        return view('workspace.admin.email-templates', compact('key', 'locale', 'template', 'preview', 'definition', 'unsaved') + ['settings' => EmailTemplates::settings($key), 'staff' => $this->staff()]);
    }

    public function preview(Request $request): View
    {
        [$key, $locale, $template] = $this->validated($request);
        return $this->editor($key, $locale, $template, true);
    }

    public function save(Request $request): RedirectResponse
    {
        [$key, $locale, $template] = $this->validated($request);
        DB::table('email_templates')->upsert([[
            'template_key' => $key, 'locale' => $locale,
            ...$template, 'created_at' => now(), 'updated_at' => now(),
        ]], ['template_key', 'locale'], ['subject', 'header_html', 'body_html', 'footer_html', 'updated_at']);
        Log::info('Email template saved.', ['actor_id' => $request->user()->getKey(), 'template' => $key, 'locale' => $locale]);

        return to_route('admin.system-settings.email-templates', ['template_key' => $key, 'template_locale' => $locale])->with('status', 'Email template saved.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $key = $this->key($request);
        $locale = $this->locale($request);
        DB::table('email_templates')->where('template_key', $key)->where('locale', $locale)->delete();
        Log::info('Email template restored.', ['actor_id' => $request->user()->getKey(), 'template' => $key, 'locale' => $locale]);

        return to_route('admin.system-settings.email-templates', ['template_key' => $key, 'template_locale' => $locale])->with('status', 'Default template restored.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $key = $this->key($request);
        $current = EmailTemplates::settings($key);
        $data = $request->validate([
            'enabled' => ['sometimes', 'required', 'boolean'],
            'team' => ['sometimes', 'required', Rule::in(array_keys(EmailTemplates::TEAMS))],
            'assigned_user_id' => ['sometimes', 'nullable', 'integer'],
            'return_to_editor' => ['nullable', 'boolean'],
        ]);
        if (array_key_exists('assigned_user_id', $data) && $data['assigned_user_id'] !== null
            && ! $this->staff()->contains('id', $data['assigned_user_id'])) {
            throw ValidationException::withMessages(['assigned_user_id' => 'Select an active administrator with System Settings permission.']);
        }
        $values = array_replace($current, array_intersect_key($data, $current));
        DB::table('email_template_settings')->upsert([['template_key' => $key, ...$values, 'created_at' => now(), 'updated_at' => now()]],
            ['template_key'], ['enabled', 'team', 'assigned_user_id', 'updated_at']);
        Log::info('Email template responsibility updated.', ['actor_id' => $request->user()->getKey(), 'template' => $key]);

        return to_route('admin.system-settings.email-templates', !empty($data['return_to_editor']) ? ['template_key' => $key, 'template_locale' => $this->locale($request)] : [])->with('status', 'Template settings saved.');
    }

    public function test(Request $request): RedirectResponse
    {
        $key = $this->key($request);
        $locale = $this->locale($request);
        $recipient = $request->validate(['recipient' => ['required', 'email:rfc', 'max:255']])['recipient'];
        $redirect = to_route('admin.system-settings.email-templates', ['template_key' => $key, 'template_locale' => $locale]);
        if (! OutboundMail::deliveryEnabled()) {
            return $redirect->withErrors(['recipient' => 'Configure SMTP before sending a test.']);
        }
        try {
            $data = EmailTemplates::renderKey($key, $locale, $recipient,
                ['recipient_name' => 'Sample learner', 'reference_title' => 'Sample course or request', 'status_detail' => 'Sample test content only.'], rtrim(config('app.url'), '/').'/', true);
            $data['subject'] = '[TEST] '.$data['subject'];
            $sent = Mail::send(['html' => 'mail.branded', 'text' => 'mail.plain'], $data,
                fn ($message) => $message->to($recipient)->subject($data['subject']));
            if ($sent === null) {
                return $redirect->withErrors(['recipient' => 'Mail transport cancelled the test.']);
            }
        } catch (\Exception $error) {
            Log::warning('Email template test failed.', ['template' => $key, 'error_type' => get_class($error)]);
            return $redirect->withErrors(['recipient' => 'Test delivery failed. Check SMTP configuration.']);
        }
        return $redirect->with('status', 'Mail server accepted the template test email.');
    }

    private function validated(Request $request): array
    {
        $key = $this->key($request);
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
        return [$key, $data['template_locale'], $template];
    }
}
