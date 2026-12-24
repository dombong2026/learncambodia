<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\ContentEntry;
use App\Models\CourseExam;
use App\Models\ExamType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicContentRecencyTest extends TestCase
{
    use RefreshDatabase;

    private function assessment(string $kind, string $title, bool $published): CourseExam
    {
        $type = ExamType::firstOrCreate(['kind' => $kind, 'name' => 'Discovery '.$kind]);

        return CourseExam::create([
            'kind' => $kind, 'exam_type_id' => $type->id, 'title' => $title,
            'course_id' => null, 'pricing' => null, 'published' => $published,
            'time_limit' => 30, 'passing_percent' => 80, 'attempt_limit' => 2,
            'shuffle' => false, 'gamified' => false, 'live_feedback' => true,
            'questions' => [['format' => 'choice', 'prompt' => 'Private prompt',
                'a' => 'First', 'b' => 'Second', 'correct' => 'a', 'points' => 2,
                'feedback' => 'Private answer explanation']],
        ])->refresh();
    }

    public function test_new_publication_appears_in_home_and_catalog_without_exposing_drafts(): void
    {
        foreach (['exam', 'quiz'] as $kind) {
            $recent = $this->assessment($kind, 'Zebra newly published '.$kind, false);
            $this->travel(1)->minutes();
            $old = $this->assessment($kind, 'Alpha older published '.$kind, true);
            $draft = $this->assessment($kind, 'Secret unpublished '.$kind, false);
            $this->travel(1)->minutes();

            $route = $kind === 'exam' ? 'assessments.exams' : 'assessments.quizzes';
            $this->get(route($route))->assertOk()->assertDontSee($recent->title);
            $recent->update(['published' => true]);

            $this->get(route($route))->assertOk()
                ->assertSeeInOrder([$recent->title, $old->title])
                ->assertDontSee($draft->title);
            $this->get(route('home'))->assertOk()
                ->assertSee($recent->title)->assertDontSee($draft->title);
            $this->get(route('public.search', ['q' => $recent->public_id]))
                ->assertOk()->assertSee($recent->title)
                ->assertDontSee('Private answer explanation');
            $this->get(route('public.search', ['q' => $draft->title]))
                ->assertOk()->assertDontSee($draft->publicUrl());
            $recent->update(['published' => false]);
            $this->get(route($route))->assertOk()->assertDontSee($recent->title);
            $this->get(route('home'))->assertOk()->assertDontSee($recent->title);
        }
    }

    public function test_global_search_accepts_bilingual_title_and_protects_draft_and_future_articles(): void
    {
        $title = 'វិញ្ញាសាសាកល្បងត្រៀមប្រឡងចូលសាលាភូមិន្ទរដ្ឋបាល (ERA) | Cambodia Civil Service Entrance Mock Exam (ERA)';
        $exam = $this->assessment('exam', $title, true);
        $admin = User::factory()->create(['role' => 'admin']);
        $article = ContentEntry::create([
            'type' => 'post', 'slug' => 'public-era-article', 'title' => 'ERA public article',
            'summary' => 'Public article summary', 'body' => 'Article body',
            'status' => 'published', 'published_at' => now(), 'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
        $future = ContentEntry::create([
            'type' => 'post', 'slug' => 'future-era-article', 'title' => 'ERA future article',
            'summary' => 'Future article summary', 'body' => 'Article body',
            'status' => 'published', 'published_at' => now()->addDay(), 'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);

        $this->get(route('public.search', ['q' => $title, 'lang' => 'en']))
            ->assertOk()->assertSee($exam->publicUrl());
        $this->get(route('public.search', ['q' => 'ERA']))
            ->assertOk()->assertSee($exam->title)->assertSee($article->title)->assertDontSee($future->title);
        $this->get(route('assessments.exams', ['q' => $title]))
            ->assertOk()->assertSee($exam->title);
        $this->get(route('articles.index'))->assertOk()->assertSee($article->title)->assertDontSee($future->title);
        $this->assertStringContainsString('no-store', $this->get(route('home'))->headers->get('Cache-Control'));
    }

    public function test_courses_and_articles_use_publication_time_instead_of_creation_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::create(['code' => 'RECENCY', 'slug' => 'recency',
            'name' => 'Recency', 'group' => 'english-courses', 'description' => 'Recency test',
            'is_published' => true, 'sort_order' => 1]);

        $courseFields = ['category_id' => $category->id, 'summary' => 'Course summary',
            'description' => 'Course description', 'delivery_mode' => 'online',
            'created_by' => $admin->id, 'status' => 'published'];
        $recentCourse = Course::create(['title' => 'Zebra newest course', 'slug' => 'zebra-newest-course',
            'published_at' => now()] + $courseFields);
        $oldCourse = Course::create(['title' => 'Alpha older course', 'slug' => 'alpha-older-course',
            'published_at' => now()->subDay()] + $courseFields);
        $draftCourse = Course::create(['title' => 'Unpublished course fixture', 'slug' => 'unpublished-course-fixture',
            'status' => 'draft', 'published_at' => null] + $courseFields);

        $articleFields = ['type' => 'post', 'summary' => 'Article summary', 'body' => 'Article body',
            'status' => 'published', 'created_by' => $admin->id, 'updated_by' => $admin->id];
        $recentArticle = ContentEntry::create(['title' => 'Zebra newest article', 'slug' => 'zebra-newest-article',
            'published_at' => now()] + $articleFields);
        $oldArticle = ContentEntry::create(['title' => 'Alpha older article', 'slug' => 'alpha-older-article',
            'published_at' => now()->subDay()] + $articleFields);
        $draftArticle = ContentEntry::create(['title' => 'Unpublished article fixture', 'slug' => 'unpublished-article-fixture',
            'status' => 'draft', 'published_at' => null] + $articleFields);

        $this->get(route('courses.index'))->assertOk()->assertSeeInOrder([$recentCourse->title, $oldCourse->title])
            ->assertDontSee($draftCourse->title);
        $this->get(route('articles.index'))->assertOk()->assertSeeInOrder([$recentArticle->title, $oldArticle->title])
            ->assertDontSee($draftArticle->title);
        $this->get(route('home'))->assertOk()->assertSee($recentCourse->title)->assertSee($recentArticle->title)
            ->assertDontSee($draftCourse->title)->assertDontSee($draftArticle->title);
        $this->get(route('public.search', ['q' => 'Zebra']))->assertOk()
            ->assertSee($recentCourse->title)->assertSee($recentArticle->title);
    }

    public function test_global_search_uses_shared_skin_grid_and_localized_content_labels(): void
    {
        $exam = $this->assessment('exam', 'Discovery exam', true);
        $quiz = $this->assessment('quiz', 'Discovery quiz', true);

        $this->get(route('public.search', ['q' => 'Discovery', 'lang' => 'en']))
            ->assertOk()
            ->assertSee('Search all learning resources')
            ->assertSee('Search courses, exams, quizzes and articles')
            ->assertSee('data-public-frame', false)
            ->assertSee('data-public-search-grid="exam"', false)
            ->assertSee('ui17-grid assessment-catalog-grid', false)
            ->assertSee('No courses match this search.')
            ->assertSee('No articles match this search.')
            ->assertSee('View exam')->assertSee('View quiz')
            ->assertSee($exam->publicUrl())->assertSee($quiz->publicUrl());

        foreach (['en', 'km', 'zh'] as $locale) {
            $response = $this->get(route('public.search', ['q' => 'not-a-real-resource-xyz', 'lang' => $locale]));
            $response->assertOk()->assertSee(__('frontend.global_search_heading'));
            foreach (['course', 'exam', 'quiz', 'article'] as $kind) {
                $response->assertSee(__('frontend.global_search_empty_'.$kind));
            }
        }
    }

    public function test_all_public_search_and_catalogue_routes_prevent_reuse_of_cached_html(): void
    {
        foreach (['home', 'public.search', 'courses.index', 'articles.index', 'assessments.exams', 'assessments.quizzes'] as $route) {
            $response = $this->get(route($route))->assertOk();
            $cacheControl = (string) $response->headers->get('Cache-Control');
            $this->assertStringContainsString('private', $cacheControl, $route);
            $this->assertStringContainsString('no-store', $cacheControl, $route);
        }
    }

}
