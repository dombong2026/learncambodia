<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PremiumLessonPlayerUi41Test extends TestCase
{
    use RefreshDatabase;

    public function test_player_displays_real_progress_localized_navigation_and_preserves_access(): void
    {
        $this->seed(CategorySeeder::class);
        $course = Course::create([
            'category_id' => Category::where('code', 'GE')->valueOrFail('id'),
            'title' => 'UI41 course', 'slug' => 'ui41-course', 'summary' => 'Player acceptance',
            'description' => 'Course text', 'status' => 'published', 'published_at' => now(),
        ]);
        $module = $course->modules()->create(['title' => 'Module 1', 'position' => 1]);
        $first = $module->lessons()->create(['title' => 'First UI41 lesson', 'content' => 'Reading content', 'position' => 1, 'duration_minutes' => 10]);
        $second = $module->lessons()->create(['title' => 'Second UI41 lesson', 'content' => 'Private second lesson', 'position' => 2, 'duration_minutes' => 20]);
        $student = User::factory()->create(['role' => 'student']);
        $enrollment = CourseEnrollment::create(['course_id' => $course->id, 'student_id' => $student->id, 'status' => 'approved']);
        $url = route('account.lessons.watch', [$enrollment, $first]);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($student)->get($url)->assertOk()
            ->assertSee('UI41 course')->assertSee('Lesson 1 of 2')->assertSee('0%')
            ->assertSee('data-outline-toggle', false)->assertSee('data-focus-toggle', false)
            ->assertSee('aria-expanded="true"', false)->assertSee('aria-pressed="false"', false)
            ->assertSee('id="lesson-information"', false)->assertSee('id="course-outline"', false)
            ->assertSee('lesson-player-ui41.css')->assertSee('lesson-player-ui41.js')
            ->assertSee('Reading content')->assertSee('Next lesson');
        $this->assertSame($first->id, $enrollment->fresh()->last_opened_lesson_id);
        $this->assertDatabaseCount('lesson_progress', 0);
        $this->post(route('account.progress.update', [$enrollment, $first]), ['complete' => 1])->assertRedirect();
        $page = $this->get(route('account.lessons.watch', [$enrollment, $first, 'lang' => 'zh']))->assertOk()
            ->assertSee('50%')->assertSee('本课已完成')->assertSee('专注模式')->assertSee('第 1 / 2 课');
        $document = new \DOMDocument();
        @$document->loadHTML($page->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//*[@data-reader-toolbar]')->length);
        $this->assertSame(1, $xpath->query('//header[@data-player-header]//*[@data-reader-toolbar]')->length);
        $this->assertSame(1, $xpath->query('//header[@data-player-header]//*[@data-reader-reset]')->length);
        $this->assertSame(1, $xpath->query('//header[@data-player-header]//*[@role="progressbar" and @aria-valuenow="50"]')->length);
        $this->assertSame(1, $xpath->query('//header[@data-player-header]//*[@role="progressbar"]//*[local-name()="circle" and @stroke-dasharray="50 100"]')->length);
        $this->assertSame(0, $xpath->query('//header[@data-player-header]//progress')->length);
        $this->assertSame(2, $xpath->query('//header[@data-player-header]//button[contains(@class,"fl-ui41-icon") and @aria-label and @title]')->length);
        $this->assertSame(2, $xpath->query('//header[@data-player-header]//button[contains(@class,"fl-ui41-icon")]/*[local-name()="svg"]')->length);
        $this->assertSame(route('account.lessons.watch', [$enrollment, $second, 'lang' => 'zh']),
            $xpath->evaluate('string(//div[contains(@class,"fl-lesson-actions")]//a[@rel="next"]/@href)'));
        $this->assertSame(0, $xpath->query('//div[contains(@class,"fl-lesson-actions")]//a[@rel="prev"]')->length);
        $page = $this->get(route('account.lessons.watch', [$enrollment, $second, 'lang' => 'km']))->assertOk()
            ->assertSee('របៀបផ្តោតអារម្មណ៍')->assertSee('rel="prev"', false);
        @$document->loadHTML($page->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//div[contains(@class,"fl-lesson-actions")]//a[@rel="next"]')->length);
        $this->assertSame($second->id, $enrollment->fresh()->last_opened_lesson_id);
        $this->get(route('account.enrollments.show', [$enrollment, 'lang' => 'km']))
            ->assertRedirect(route('account.lessons.watch', [$enrollment, $second, 'lang' => 'km']));
        $this->actingAs(User::factory()->create(['role' => 'student']))->get($url)->assertNotFound();
        $enrollment->update(['status' => 'pending']);
        $this->actingAs($student)->get($url)->assertForbidden();
    }
}
