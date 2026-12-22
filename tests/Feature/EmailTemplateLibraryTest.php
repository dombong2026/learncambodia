<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\EmailTemplates;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class EmailTemplateLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_has_localized_content_for_every_template_and_safe_action_urls(): void
    {
        $this->assertCount(25, EmailTemplates::catalog());
        foreach (EmailTemplates::catalog() as $key => $definition) {
            foreach (EmailTemplates::LOCALES as $locale) {
                $data = EmailTemplates::renderKey($key, $locale, 'test@example.test',
                    ['recipient_name'=>'Sample', 'reference_title'=>'Course title', 'status_detail'=>'Test'], 'https://example.test/secure-action', true);
                $this->assertNotEmpty($data['subject']);
                $this->assertNotEmpty($data['body']);
                $this->assertStringNotContainsString('[[', $data['plain']);
                $this->assertStringContainsString('mail-icons/home.png', view('mail.branded', $data)->render());
                if ($key !== 'smtp_test') {
                    $this->assertSame('https://example.test/secure-action', $data['action_url']);
                    $this->assertStringContainsString('https://example.test/secure-action', $data['plain']);
                }
            }
        }
    }

    public function test_assignment_and_status_are_scoped_and_never_disable_essential_delivery(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['role'=>'admin']);
        $student = User::factory()->create(['role'=>'student']);
        $route = route('admin.system-settings.email-templates.settings');
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at'=>time()]);
        $this->post($route, ['template_key'=>'password_reset','assigned_user_id'=>$student->id])->assertSessionHasErrors('assigned_user_id');
        $this->post($route, ['template_key'=>'password_reset','enabled'=>0,'team'=>'accounts','assigned_user_id'=>$admin->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('email_template_settings', ['template_key'=>'password_reset','enabled'=>0,'assigned_user_id'=>$admin->id]);
        $this->assertTrue((bool) EmailTemplates::settings('smtp_test')['enabled']);
        $data = EmailTemplates::renderKey('password_reset', 'en', 'test@example.test', [], 'https://example.test/reset');
        $this->assertStringContainsString('https://example.test/reset', $data['plain']);
        $this->assertSame('https://example.test/reset', $data['action_url']);
    }

    public function test_framework_notifications_use_branded_multipart_views_without_losing_security_urls(): void
    {
        $user = User::factory()->create();
        $reset = (new ResetPassword('sample-reset-token'))->toMail($user);
        $this->assertSame(['html'=>'mail.branded','text'=>'mail.plain'], $reset->view);
        $this->assertStringContainsString('sample-reset-token', $reset->viewData['action_url']);
        $this->assertStringContainsString('sample-reset-token', $reset->viewData['plain']);
        $verify = (new VerifyEmail)->toMail($user);
        $this->assertSame(['html'=>'mail.branded','text'=>'mail.plain'], $verify->view);
        $this->assertStringContainsString('signature=', $verify->viewData['action_url']);
        $this->assertStringContainsString($verify->viewData['action_url'], $verify->viewData['plain']);
    }
}
