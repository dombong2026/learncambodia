<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class SmtpBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_smtp_test_email_and_confirmation_use_the_spaced_brand_name(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->withSession(['auth.password_confirmed_at' => time()]);

        // Exercise the real mail message pipeline using an in-memory transport.
        // No network connection, provider credentials or real email delivery.
        $transport = new ArrayTransport;
        Mail::extend('branding-memory', static fn ($config) => $transport);
        config([
            'mail.default' => 'branding-memory',
            'mail.mailers.branding-memory' => ['transport' => 'branding-memory'],
            'mail.from.address' => 'sender@example.test',
            'mail.from.name' => 'Learn Cambodia',
        ]);

        $recipient = 'learner@example.test';
        $this->post(route('admin.system-settings.smtp.test'), ['recipient' => $recipient])
            ->assertRedirect(route('admin.system-settings.smtp'))
            ->assertSessionHas('smtp_test_recipient', $recipient);

        $this->assertCount(1, $transport->messages());
        $message = $transport->messages()->first()->getOriginalMessage();
        $this->assertSame('Learn Cambodia SMTP test', $message->getSubject());
        $this->assertStringContainsString('This is a test email from Learn Cambodia System Settings.', $message->getTextBody());
        $this->assertStringContainsString('This is a test email from Learn Cambodia System Settings.', $message->getHtmlBody());
        $this->assertStringContainsString('Email connection successful', $message->getHtmlBody());
        $this->assertStringContainsString('Learn Cambodia', $message->getTextBody());
        $this->assertStringNotContainsString('LearnCambodia', $message->getHtmlBody());
        $this->assertSame($recipient, $message->getTo()[0]->getAddress());

        $this->get(route('admin.system-settings.smtp'))->assertOk()
            ->assertSee('Mail server accepted the test email')
            ->assertSee('Learn Cambodia SMTP test')
            ->assertDontSee('LearnCambodia SMTP test');
    }
}
