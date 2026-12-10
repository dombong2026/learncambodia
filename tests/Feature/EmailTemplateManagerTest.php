<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\EmailTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Mail\Transport\ArrayTransport;
use Tests\TestCase;

final class EmailTemplateManagerTest extends TestCase
{
    use RefreshDatabase;

    private function payload(): array
    {
        return [
            'template_locale' => 'zh',
            'subject' => '[[platform_name]] SMTP 测试',
            'header_html' => '<p>邮件测试</p>',
            'body_html' => '<p>您好 [[recipient_email]]</p><script>alert(1)</script><img src="https://example.test/pixel">',
            'footer_html' => '<p>© [[current_year]] [[platform_name]]</p>',
        ];
    }

    public function test_permissions_preview_save_and_restore_are_locale_scoped(): void
    {
        $this->withoutVite();
        $edit = route('admin.system-settings.email-templates');
        $save = route('admin.system-settings.email-templates.save');
        $this->get($edit)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'student']))->get($edit)->assertForbidden();
        $restricted = User::factory()->create(['role' => 'admin']);
        $restricted->forceFill(['admin_permissions' => ['learning']])->save();
        $this->actingAs($restricted)->get($edit)->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->postJson($save, $this->payload())->assertStatus(423);
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->get($edit)->assertOk()->assertSee('Template library')->assertSee('Configure SMTP test')->assertSee('Password reset');
        $this->get(route('admin.system-settings.email-templates', ['template_key'=>'smtp_test']))->assertOk()->assertSee('Desktop preview')->assertSee('Mobile preview');
        $this->post(route('admin.system-settings.email-templates.preview'), $this->payload())
            ->assertOk()->assertSee('Unsaved preview');
        $this->assertDatabaseCount('email_templates', 0);
        $this->post($save, $this->payload())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('email_templates', 1);
        $stored = EmailTemplates::get('smtp_test', 'zh');
        $this->assertSame('<p>您好 [[recipient_email]]</p>', $stored['body_html']);
        $this->assertSame(EmailTemplates::defaults('smtp_test', 'en'), EmailTemplates::get('smtp_test', 'en'));
        $this->post($save, array_replace($this->payload(), ['subject' => '[[unknown]]']))->assertSessionHasErrors('subject');
        $this->post($save, array_replace($this->payload(), ['body_html' => '<a href="https://example.test/[[recipient_email]]">click</a>']))->assertSessionHasErrors('body_html');
        $this->post(route('admin.system-settings.email-templates.reset'), ['template_locale' => 'zh'])->assertRedirect();
        $this->assertDatabaseCount('email_templates', 0);
        $this->assertSame(EmailTemplates::defaults('smtp_test', 'zh'), EmailTemplates::get('smtp_test', 'zh'));
    }

    public function test_custom_template_uses_current_logo_and_safe_multipart_delivery(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->withSession(['auth.password_confirmed_at' => time()]);
        $this->post(route('admin.system-settings.email-templates.save'), $this->payload())->assertRedirect()->assertSessionHasNoErrors();
        DB::table('platform_branding')->updateOrInsert(['id' => 1], ['settings' => json_encode([
            'name' => 'Learn Cambodia',
            'assets' => ['logo-light' => ['version' => 'approved-test-logo', 'mime' => 'image/png']],
        ])]);
        app('request')->attributes->remove(\App\Support\PlatformBranding::class);
        $rendered = EmailTemplates::render(EmailTemplates::get('smtp_test', 'zh'), 'zh', '<unsafe>&');
        $this->assertStringContainsString('&lt;unsafe&gt;&amp;', $rendered['body']);
        $this->assertStringContainsString('approved-test-logo', $rendered['logo']);
        $transport = new ArrayTransport;
        Mail::extend('template-memory', static fn ($config) => $transport);
        config(['mail.default' => 'template-memory', 'mail.mailers.template-memory' => ['transport' => 'template-memory'], 'mail.from.address' => 'sender@example.test', 'mail.from.name' => 'Learn Cambodia']);
        $this->post(route('admin.system-settings.smtp.test'), ['recipient' => 'learner@example.test', 'template_locale' => 'zh'])
            ->assertRedirect()->assertSessionHas('smtp_test_subject', 'Learn Cambodia SMTP 测试');
        $this->assertCount(1, $transport->messages());
        $mail = $transport->messages()->first()->getOriginalMessage();
        $this->assertSame('Learn Cambodia SMTP 测试', $mail->getSubject());
        $this->assertStringContainsString('learner@example.test', $mail->getTextBody());
        $this->assertStringContainsString('learner@example.test', $mail->getHtmlBody());
        $this->assertStringContainsString('approved-test-logo', $mail->getHtmlBody());
        $this->assertStringNotContainsString('alert(1)', $mail->getHtmlBody());
    }
}
