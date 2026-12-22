<?php

namespace Tests\Feature;

use App\Models\BugReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportIssueTest extends TestCase
{
    use RefreshDatabase;

    private const REPORT = ['category' => 'technical', 'description' => 'The video stops after one minute.'];

    public function test_canonical_route_and_legacy_redirect_preserve_language_and_query(): void
    {
        foreach (['en', 'km', 'zh'] as $lang) {
            $this->get('/report-issue?lang='.$lang)->assertOk()
                ->assertSee('lang="'.$lang.'"', false)
                ->assertSee('name="description"', false)
                ->assertSee(route('bugs.store', ['lang' => $lang]), false);
            $this->get('/information/report-issue?lang='.$lang.'&ref=footer')
                ->assertStatus(301)->assertRedirect('/report-issue?lang='.$lang.'&ref=footer');
        }
    }

    public function test_guest_report_is_saved_and_redirects_to_canonical_url(): void
    {
        $this->post('/report-issue?lang=en', self::REPORT + ['page_url' => 'https://learncambodia.com/courses?private=discard#section'])
            ->assertRedirect('/report-issue?lang=en')->assertSessionHas('bug_reference');
        $this->assertDatabaseHas('bug_reports', ['user_id' => null, 'category' => 'technical', 'page_url' => '/courses']);
    }

    public function test_invalid_reports_are_not_saved(): void
    {
        $this->postJson('/report-issue', self::REPORT + ['website' => 'spam'])->assertUnprocessable();
        $this->postJson('/report-issue', ['category' => 'unknown', 'description' => 'x'])
            ->assertJsonValidationErrors(['category', 'description']);
        $this->assertDatabaseCount('bug_reports', 0);
    }

    public function test_reports_are_private_and_admin_can_review(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post('/report-issue', self::REPORT)->assertSessionHas('bug_reference');
        $report = BugReport::where('user_id', $owner->id)->firstOrFail();
        $this->get('/support/bug-reports')->assertOk()->assertSee($report->reference);

        $other = User::factory()->create();
        $this->actingAs($other)->get('/support/bug-reports')->assertOk()->assertDontSee($report->reference);
        $changes = ['priority' => 'high', 'status' => 'resolved', 'resolution_notes' => 'Internal only'];
        $this->get('/dashboard/support/bugs')->assertForbidden();
        $this->patch('/dashboard/support/bugs/'.$report->id, $changes)->assertForbidden();

        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($admin)->get('/dashboard/support/bugs')->assertOk()->assertSee($report->reference);
        $this->patch('/dashboard/support/bugs/'.$report->id, $changes)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bug_reports', $changes + ['id' => $report->id]);
        $this->actingAs($owner)->get('/support/bug-reports')->assertOk()->assertDontSee('Internal only');
    }
}
