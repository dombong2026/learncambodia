<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ContentEntry;
use App\Models\Course;
use App\Models\CourseInstructorAssignment;
use App\Models\CourseLesson;
use App\Models\PublicProfile;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\CefrLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SevenPublicPagesTest extends TestCase
{
    use RefreshDatabase;

    private function course(string $slug, string $title, string $categoryCode='GE', string $mode='online'): Course
    {
        return Course::create([
            'category_id'=>Category::where('code',$categoryCode)->firstOrFail()->id,
            'slug'=>$slug,'title'=>$title,
            'summary'=>'Reviewed learning introduction for '.$title,
            'description'=>'Published course objectives. Private lessons require enrollment.',
            'cefr_level'=>'A1','delivery_mode'=>$mode,
            'status'=>'published','published_at'=>now(),
        ]);
    }

    private function approvedPerson(string $kind,string $display): PublicProfile
    {
        $user=User::factory()->create();
        $user->forceFill(['role'=>$kind])->save();
        $profile=PublicProfile::create([
            'user_id'=>$user->id,'kind'=>$kind,
            'display_name'=>$display,'headline'=>'Learning and teaching profile',
            'bio'=>'A voluntarily shared and reviewed educational biography.',
            'subjects'=>'English, language learning',
        ]);
        $profile->forceFill([
            'status'=>'published',
            'consented_at'=>now(),'published_at'=>now(),
            'adult_confirmed_at'=>$kind==='student' ? now() : null,
        ])->save();

        return $profile;
    }


    private function selectHomepageLayout(string $layout): void
    {
        $admin = \App\Models\User::factory()->create([
            'role' => 'admin',
        ]);

        \App\Models\AppearanceRevision::create([
            'section' => 'home_layout',
            'settings' => ['home_layout' => $layout],
            'status' => 'approved',
            'created_by' => $admin->id,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);

        $this->assertSame(
            $layout,
            \App\Support\Appearance::value('home', 'home_layout')
        );
    }

    public function test_all_seven_public_pages_render_with_existing_global_chrome(): void
    {
        $this->seed([CategorySeeder::class,CefrLevelSeeder::class]);
        $course=$this->course('seven-pages-course','Learning Seven Pages');
        $teacher=$this->approvedPerson('instructor','Published Educator');
        $learner=$this->approvedPerson('student','Consenting Adult Learner');
        $admin=User::factory()->create();
        $admin->forceFill(['role'=>'admin'])->save();

        CourseInstructorAssignment::create([
            'course_id'=>$course->id,'instructor_id'=>$teacher->user_id,
            'assigned_by'=>$admin->id,'status'=>'active','assigned_at'=>now(),
        ]);
        config()->set('public_profiles.students_enabled',true);

        foreach([
            ['/', trans('pages.cefr_guide', [], 'en')],
            ['/courses','Explore courses and study subjects'],
            ['/courses/'.$course->slug,'Learning Seven Pages'],
            ['/instructors','Meet our instructors'],
            ['/instructors/'.$teacher->id,'Published Educator'],
            ['/students','Student life & learning journeys'],
            ['/students/'.$learner->id,'Consenting Adult Learner'],
        ] as [$url,$heading]) {
            $this->get($url)->assertOk()
                ->assertSee($heading)
                ->assertSee('Learn Cambodia')
                ->assertSee('aria-label="Learn Cambodia home"',false)
                ->assertSee('© '.date('Y').' Learn Cambodia');
        }
    }

    public function test_home_public_numbers_are_actual_record_counts_not_reference_placeholders(): void
    {
        $this->seed([CategorySeeder::class,CefrLevelSeeder::class]);
        $course=$this->course('actual-count-course','Approved Real Course');

        $owner=User::factory()->create();
        ContentEntry::create([
            'type'=>'post','slug'=>'actual-study-article','title'=>'Actual Published Article',
            'summary'=>'Approved study advice','body'=>'Study frequently.',
            'status'=>'published','created_by'=>$owner->id,
        ]);

        $this->selectHomepageLayout('sunrise');

        $response = $this->get('/?lang=en')->assertOk()
            ->assertSee('data-home-layout="sunrise"', false)
            ->assertSee('Approved Real Course')
            ->assertSee('Actual Published Article')
            ->assertSee('Published courses')
            ->assertDontSee('100K+')
            ->assertDontSee('500+ Educators')
            ->assertDontSee('50K+');
        $this->assertDatabaseCount('courses',1);
        $response->assertSee('data-link-arrow', false)
            ->assertSee('M9 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5M14 3h7v7M21 3 11 13', false)
            ->assertDontSee('↗');

        $document = new \DOMDocument();
        @$document->loadHTML($response->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($document);

        $stats = $xpath->query(
            '//div[@class="sr-wrap sr-stats"]/a'
        );

        $this->assertCount(4, $stats);

        $arrows = $xpath->query('//svg[@data-link-arrow]');
        $this->assertGreaterThanOrEqual(8, $arrows->length);
        foreach ($arrows as $arrow) {
            $this->assertSame('true', $arrow->getAttribute('aria-hidden'));
            $this->assertSame('false', $arrow->getAttribute('focusable'));
            $this->assertSame('currentColor', $arrow->getAttribute('stroke'));
            $this->assertSame('2.2', $arrow->getAttribute('stroke-width'));
            $this->assertGreaterThan(0, $xpath->query('ancestor::a[@href]', $arrow)->length);
        }

        $expectedRoutes = [
            'courses.index',
            'assessments.quizzes',
            'assessments.exams',
            'articles.index',
        ];

        foreach ($expectedRoutes as $index => $route) {
            $this->assertSame(
                route($route),
                $stats->item($index)->getAttribute('href')
            );
        }

        $paths = $xpath->query('//*[@data-home-card-grid="paths"]/a[@data-learning-path]');
        $this->assertCount(4, $paths);
        foreach ($expectedRoutes as $index => $route) {
            $card = $paths->item($index);
            $this->assertSame(route($route), $card->getAttribute('href'));
            $this->assertSame(0, $xpath->query('.//svg | .//a | .//button', $card)->length);
            $this->assertSame(1, $xpath->query('./h3', $card)->length);
            $this->assertSame(1, $xpath->query('./p', $card)->length);
        }

        $courseCards = $xpath->query('//*[@data-home-card-grid="courses"]/article[contains(@class,"sr-course-card")]');
        $this->assertCount(1, $courseCards);
        $courseCard = $courseCards->item(0);
        $this->assertSame(1, $xpath->query('.//*[contains(concat(" ",normalize-space(@class)," ")," sr-course-media ")]', $courseCard)->length);
        $this->assertSame(0, $xpath->query('.//*[contains(@class,"premium-corner-icon")]', $courseCard)->length);
        $this->assertSame(route('courses.show', $course->getRouteKey()), $xpath->query('.//h3/a', $courseCard)->item(0)->getAttribute('href'));
        $this->assertSame(route('courses.show', $course->getRouteKey()), $xpath->query('.//a[contains(@class,"sr-course-action")]', $courseCard)->item(0)->getAttribute('href'));

        $this->assertSame('1', trim(
            $stats->item(0)->getElementsByTagName('strong')
                ->item(0)->textContent
        ));

        $this->assertSame('1', trim(
            $stats->item(3)->getElementsByTagName('strong')
                ->item(0)->textContent
        ));
    }

    public function test_sunrise_home_limits_courses_to_eight_and_articles_to_four_public_records(): void
    {
        $this->seed([CategorySeeder::class, CefrLevelSeeder::class]);
        $owner = User::factory()->create();
        $courses = [];
        $articles = [];

        for ($number = 1; $number <= 10; $number++) {
            $course = $this->course('home-cap-course-'.$number, 'Homepage course '.$number);
            $course->update(['published_at' => now()->subMinutes(11 - $number)]);
            $courses[] = $course;
            $articles[] = ContentEntry::create([
                'type' => 'post', 'slug' => 'home-cap-article-'.$number,
                'title' => 'Homepage article '.$number, 'summary' => 'Reviewed study advice',
                'body' => 'Study frequently.', 'status' => 'published',
                'created_by' => $owner->id, 'published_at' => now(),
            ]);
        }

        $draft = $this->course('home-cap-private-course', 'Private homepage course');
        $draft->update(['status' => 'draft']);
        ContentEntry::create([
            'type' => 'post', 'slug' => 'home-cap-private-article',
            'title' => 'Private homepage article', 'summary' => 'Unpublished advice',
            'body' => 'Private draft.', 'status' => 'draft', 'created_by' => $owner->id,
        ]);

        $this->selectHomepageLayout('sunrise');

        $response = $this->get('/?lang=en')->assertOk()
            ->assertDontSee('Private homepage course')
            ->assertDontSee('Private homepage article');
        $document = new \DOMDocument();
        @$document->loadHTML($response->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $courseCards = $xpath->query('//*[@data-home-card-grid="courses"]/article[contains(@class,"sr-course-card")]');
        $articleCards = $xpath->query('//*[@data-home-card-grid="articles"]/a');
        $this->assertCount(8, $courseCards);
        $this->assertCount(4, $articleCards);

        foreach (array_slice(array_reverse($courses), 0, 8) as $index => $course) {
            $this->assertSame(route('courses.show', $course->getRouteKey()),
                $xpath->query('.//h3/a', $courseCards->item($index))->item(0)->getAttribute('href'));
        }

        foreach (array_slice(array_reverse($articles), 0, 4) as $index => $article) {
            $this->assertSame(route('articles.show', $article->getRouteKey()),
                $articleCards->item($index)->getAttribute('href'));
        }

        // Public catalog counts remain complete, not capped to homepage cards.
        $stats = $xpath->query('//div[@class="sr-wrap sr-stats"]/a');
        $this->assertSame('10', trim($stats->item(0)->getElementsByTagName('strong')->item(0)->textContent));
        $this->assertSame('10', trim($stats->item(3)->getElementsByTagName('strong')->item(0)->textContent));
    }

    public function test_catalog_search_and_subject_group_and_mode_filters_use_real_courses(): void
    {
        $this->seed([CategorySeeder::class,CefrLevelSeeder::class]);
        $course=$this->course('real-general-english','Real General English','GE','online');
        $other=$this->course('real-exam-course','Real Exam Preparation','IELTS','onsite');
        Course::create([
            'category_id'=>$course->category_id,
            'slug'=>'not-reviewed',
            'title'=>'Confidential Course Draft',
            'summary'=>'Unpublished information','status'=>'draft',
        ]);

        $this->get('/courses?group=english-courses&mode=online')->assertOk()
            ->assertSee($course->title)
            ->assertDontSee($other->title)
            ->assertDontSee('Confidential Course Draft');

        $this->get('/courses?group=exam-preparation&mode=onsite')->assertOk()
            ->assertSee($other->title)
            ->assertDontSee($course->title);

        $this->get('/courses?q=Real+General')->assertOk()
            ->assertSee($course->title)
            ->assertDontSee($other->title);

        $this->get('/courses?group=not-a-real-category')->assertSessionHasErrors('group');
        $this->get('/courses?mode=unknown')->assertSessionHasErrors('mode');
    }

    public function test_single_course_shows_lesson_outline_but_keeps_lesson_content_private(): void
    {
        $this->seed([CategorySeeder::class,CefrLevelSeeder::class]);
        $course=$this->course('curriculum-only','Curriculum Outline Course');
        $course->update([
            'description' => "Introductory text.\n\n• First <outcome>\n- Second outcome",
        ]);
        $course->modules()->create(['title' => 'Second Module', 'position' => 30]);
        $module = $course->modules()->create(['title' => 'Public Module Title', 'position' => 10]);
        $module->lessons()->create([
            'title' => 'Follow-up Lesson',
            'content' => 'Highly private lesson content and protected assessment',
            'content_html' => '<figure data-youtube="abcdefghijk"><figcaption>Private video caption</figcaption></figure>',
            'position' => 30, 'duration_minutes' => 25,
        ]);
        $module->lessons()->create([
            'title' => 'Introductory Lesson',
            'content' => 'A different private lesson',
            'position' => 10, 'duration_minutes' => 15,
        ]);
        $instructor=$this->approvedPerson('instructor','Consenting Course Instructor');
        $this->approvedPerson('instructor','Unassigned Public Instructor');
        $admin=User::factory()->create();
        CourseInstructorAssignment::create([
            'course_id'=>$course->id,'instructor_id'=>$instructor->user_id,
            'assigned_by'=>$admin->id,'status'=>'active','assigned_at'=>now(),
        ]);

        $this->get('/courses/'.$course->slug)->assertOk()
            ->assertSee('<ul><li>First &lt;outcome&gt;</li><li>Second outcome</li></ul>', false)
            ->assertSeeInOrder(['id="course-overview"', 'id="course-curriculum"', 'data-requirement-checklist', 'id="course-instructors"'], false)
            ->assertSeeInOrder(['id="learning-includes-title"', 'data-detail-language', 'Course Language', 'data-support="getting-started"'], false)
            ->assertDontSee('data-lesson-number', false)
            ->assertSee('data-outline-icon="text"', false)
            ->assertSee('data-outline-icon="youtube"', false)
            ->assertDontSee('abcdefghijk')
            ->assertDontSee('Private video caption')
            ->assertSee('data-faq-number>01', false)
            ->assertSee('data-faq-number>03', false)
            ->assertSee('data-support="getting-started"', false)
            ->assertDontSee('data-support="explore"', false)
            ->assertDontSee('data-support="readiness"', false)
            ->assertDontSee('lc-detail-scrollbar', false)
            ->assertSee('data-course-save', false)
            ->assertSee('data-learning-auth-dialog', false)
            ->assertSee('data-detail-auth-trigger', false)
            ->assertSee('https://t.me/samithdesign', false)
            ->assertSee('data-curriculum-toolbar', false)
            ->assertSee('Language not specified.')
            ->assertSeeInOrder([
                'data-module-number>01', 'Public Module Title', 'Introductory Lesson', '15 min', 'Follow-up Lesson',
                '25 min', 'data-module-number>02', 'Second Module',
            ], false)
            ->assertDontSee('Module names are public.')
            ->assertSee('Consenting Course Instructor')
            ->assertDontSee('Unassigned Public Instructor')
            ->assertDontSee(__('pages.meet_instructors'))
            ->assertDontSee('View course outline')
            ->assertDontSee('Highly private lesson content')
            ->assertDontSee('A different private lesson')
            ->assertDontSee('Download Syllabus PDF')
            ->assertDontSee('Scan KHQR');
    }

    public function test_curriculum_icons_use_content_metadata_without_disclosing_lesson_payloads(): void
    {
        $this->seed([CategorySeeder::class, CefrLevelSeeder::class]);
        $course = $this->course('lesson-icon-types', 'Lesson Icon Types');
        $module = $course->modules()->create(['title' => 'Media module', 'position' => 1]);
        $examples = [
            'text' => '<p>Private text payload</p>',
            'video' => '<video src="/editor-media/7654321"></video>',
            'youtube' => '<figure data-youtube="zyxwvutsrqp"></figure>',
            'audio' => '<audio src="/editor-media/7654322"></audio>',
            'image' => '<img src="/editor-media/7654323" alt="Private image">',
            'code' => '<pre><code>Private code payload</code></pre>',
            'attachment' => '<a href="/editor-media/7654324" data-resource="file">Private attachment</a>',
            'button' => '<a href="https://example.invalid/private-link" data-resource="button">Private link</a>',
        ];
        foreach ($examples as $type => $html) {
            $module->lessons()->create(['title' => ucfirst($type).' lesson', 'content' => 'Private plain lesson payload', 'content_html' => $html, 'position' => 1, 'duration_minutes' => 10]);
        }

        $response = $this->get('/courses/'.$course->slug)->assertOk();
        foreach (array_keys($examples) as $type) {
            $response->assertSee('data-outline-icon="'.$type.'"', false);
        }
        foreach (['Private plain lesson payload', 'Private text payload', '7654321', 'zyxwvutsrqp', '7654322', '7654323', 'Private code payload', '7654324', 'example.invalid/private-link'] as $secret) {
            $response->assertDontSee($secret);
        }
    }

    public function test_three_languages_render_headings_for_new_pages(): void
    {
        $this->seed(CategorySeeder::class);
        $this->post('/language',['locale'=>'zh'])->assertRedirect('/?lang=zh');
        $this->get('/')->assertOk()
            ->assertSee(trans('pages.cefr_guide', [], 'zh'))
            ->assertSee('lang="zh"', false);
        $this->get('/courses')->assertOk()->assertSee('探索课程和学习科目');
        $this->get('/instructors')->assertOk()->assertSee('认识我们的教师');
        $this->get('/students')->assertOk()->assertSee('学生生活与学习历程');

        $this->post('/language',['locale'=>'km'])->assertRedirect('/?lang=km');
        $this->get('/')->assertOk()
            ->assertSee(trans('pages.cefr_guide', [], 'km'))
            ->assertSee('lang="km"', false);
        $this->get('/courses')->assertOk()->assertSee('ស្វែងរកវគ្គសិក្សា និងមុខវិជ្ជា');
        $this->get('/instructors')->assertOk()->assertSee('ស្គាល់គ្រូបង្រៀនរបស់យើង');
        $this->get('/students')->assertOk()->assertSee('ជីវិតសិស្ស និងដំណើរសិក្សា');

        $this->selectHomepageLayout('sunrise');

        foreach (['en', 'km', 'zh'] as $lang) {
            $this->get('/?lang='.$lang)->assertOk()
                ->assertSee('data-home-layout="sunrise"', false)
                ->assertSee(trans('sunrise.hero_title', [], $lang))
                ->assertSee(trans('pages.level_guidance_desc', [], $lang))
                ->assertSee('lang="'.$lang.'"', false);
        }
    }
}
