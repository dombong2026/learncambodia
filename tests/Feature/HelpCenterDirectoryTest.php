<?php

namespace Tests\Feature;

use App\Models\ContentEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HelpCenterDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_directory_and_filters(): void
    {
        $owner = User::factory()->create();
        foreach (range(1, 12) as $i) {
            ContentEntry::create([
                'title' => sprintf('Invoice %02d', $i), 'slug' => "invoice-$i",
                'type' => 'help_article', 'status' => 'published',
                'summary' => 'Receipt details', 'body' => 'Download a copy.',
                'created_by' => $owner->id, 'published_at' => now()->subDays(12-$i),
            ]);
        }
        foreach (['draft', 'published'] as $status) {
            ContentEntry::create([
                'title' => "Course $status", 'slug' => "course-$status",
                'type' => 'help_article', 'status' => $status, 'created_by' => $owner->id,
                'summary' => 'Receipt details', 'body' => 'Find a lesson.',
            ]);
        }

        foreach (['en'=>'Help Center','km'=>'មជ្ឈមណ្ឌលជំនួយ','zh'=>'帮助中心'] as $lang=>$title) {
            $base = '/help-center?lang='.$lang;
            $this->get($base)->assertOk()->assertSee($title)->assertSee('help-search')
                ->assertSee('Course published')->assertDontSee('Course draft');
            $url = $base.'&q=Receipt&topic=billing&sort=za';
            $this->get($url)->assertOk()->assertSeeInOrder(['Invoice 12','Invoice 03'])
                ->assertDontSee('Invoice 02')->assertDontSee('Course published')
                ->assertSee('topic=billing')->assertSee('page=2');
            $this->get($url.'&page=2')->assertOk()->assertSeeInOrder(['Invoice 02','Invoice 01']);
            $this->get($base.'&topic=courses&q=Invoice')->assertOk()->assertDontSee('class="hc-card"',false);
            $this->get($base.'&topic=billing&sort=newest')->assertOk()->assertSeeInOrder(['Invoice 12','Invoice 11']);
        }
    }
}
