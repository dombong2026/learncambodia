<?php

namespace Tests\Feature;

use App\Models\BugReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CanonicalSupportTest extends TestCase
{
    use RefreshDatabase;

    private const REPORT = ['category' => 'technical', 'description' => 'The video stops after one minute.'];

    public function test_direct_pages_and_permanent_redirects_preserve_language(): void
    {
        $routes = [
            '/information' => '/about', '/information/about' => '/about',
            '/information/contact' => '/contact', '/information/careers' => '/teach-with-us',
            '/information/placement' => '/placement-test', '/information/scores' => '/exam-score-guide',
            '/information/faq' => '/faq', '/information/partners' => '/partners',
            '/information/privacy' => '/privacy', '/information/terms' => '/terms',
            '/information/blog' => '/articles', '/information/instructors' => '/instructors',
            '/report-issue' => '/report-an-issue', '/information/report-issue' => '/report-an-issue',
        ];
        foreach (['en' => 'Published articles', 'km' => 'អត្ថបទដែលបានបោះពុម្ពផ្សាយ', 'zh' => '已发布的文章'] as $lang => $label) {
            foreach ($routes as $old => $new) {
                $this->get($old.'?lang='.$lang.'&ref=footer')->assertStatus(301)
                    ->assertRedirect($new.'?lang='.$lang.'&ref=footer');
            }
            foreach (array_unique($routes) as $url) {
                $this->get($url.'?lang='.$lang)->assertOk()->assertSee('lang="'.$lang.'"', false);
            }
            $this->get('/about?lang='.$lang)->assertSee($label)->assertDontSee('longpage.published_articles');
            $this->post('/report-an-issue?lang='.$lang, self::REPORT)
                ->assertRedirect('/report-an-issue?lang='.$lang)->assertSessionHas('bug_reference');
        }
        $this->assertDatabaseCount('bug_reports', 3);
        $this->assertDatabaseHas('bug_reports', ['user_id' => null]);
        $this->get('/information/unlisted')->assertNotFound();
    }

    public function test_invalid_reports_are_rejected(): void
    {
        $this->postJson('/report-an-issue', self::REPORT + ['website' => 'spam'])->assertUnprocessable();
        $this->postJson('/report-an-issue', ['category' => 'unknown', 'description' => 'x'])
            ->assertJsonValidationErrors(['category', 'description']);
        $this->assertDatabaseCount('bug_reports', 0);
    }

    public function test_reporting_and_review_are_scoped_to_the_correct_users(): void
    {
        $this->get('/support/bug-reports')->assertRedirect();
        $this->get('/dashboard/support/bugs')->assertRedirect();
        $owner = User::factory()->create();
        $this->actingAs($owner)->post('/report-an-issue', self::REPORT)->assertSessionHas('bug_reference');
        $report = BugReport::where('user_id', $owner->id)->firstOrFail();
        $this->get('/support/bug-reports')->assertOk()->assertSee($report->reference);
        $url = '/dashboard/support/bugs';
        $changes = ['priority' => 'high', 'status' => 'resolved', 'resolution_notes' => 'Internal only'];
        foreach (['student', 'instructor', 'developer'] as $role) {
            $user = User::factory()->create();
            $user->forceFill(['role' => $role])->save();
            $this->actingAs($user)->get('/support/bug-reports')->assertOk()->assertDontSee($report->reference);
            $this->get($url)->assertForbidden();
            $this->patch($url.'/'.$report->id, $changes)->assertForbidden();
        }
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee($report->reference);
        $this->patch($url.'/'.$report->id, $changes + ['assigned_to' => $admin->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bug_reports', $changes + ['id' => $report->id, 'assigned_to' => $admin->id]);
        $this->actingAs($owner)->get('/support/bug-reports')->assertOk()->assertDontSee('Internal only');
    }
}
