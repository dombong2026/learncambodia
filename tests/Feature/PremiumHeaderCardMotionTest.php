<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PremiumHeaderCardMotionTest extends TestCase
{
    use RefreshDatabase;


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

    public function test_guest_language_button_is_flag_only_with_three_valid_working_options(): void
    {
        $html = $this->get('/?lang=en')->assertOk()
            ->assertSee('aria-controls="locale-menu"', false)
            ->assertSee('premium-language-trigger', false)
            ->assertSee('data-header-control', false)
            ->assertSee('premium-header-panel', false)
            ->assertSee('data-dropdown-panel', false)
            ->assertSee('name="locale" value="en"', false)
            ->assertSee('name="locale" value="km"', false)
            ->assertSee('name="locale" value="zh"', false)
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<button\b[^>]*aria-controls="locale-menu"[^>]*>[^<]*<span[^>]*>[^<]*<\/span>\s*<\/button>/su',
            $html,
            'Only the active flag should appear on the language trigger (no chevron).'
        );
        $this->assertStringContainsString('aria-controls="profile-menu"', $html);
    }

    public function test_shared_workspace_profile_and_language_dropdowns_for_every_role(): void
    {
        foreach (['admin' => '/dashboard', 'instructor' => '/instructor',
            'student' => '/account', 'developer' => '/developer'] as $role => $url) {
            $user = User::factory()->create();
            $user->forceFill(['role' => $role])->save();

            $this->actingAs($user)->get($url.'?lang=en')->assertOk()
                ->assertSee('aria-controls="locale-menu"', false)
                ->assertSee('premium-language-trigger', false)
                ->assertSee('aria-controls="workspace-profile"', false)
                ->assertSee('premium-header-trigger', false)
                ->assertSee('name="locale" value="km"', false)
                ->assertSee('data-theme-toggle', false);
        }
    }

    public function test_global_card_art_is_decorative_and_home_tiles_are_still_real_links(): void
    {
        $this->selectHomepageLayout('sunrise');

        $html = $this->get('/?lang=en')->assertOk()
            ->assertSee('data-home-layout="sunrise"', false)
            ->getContent();

        $document = new \DOMDocument();
        @$document->loadHTML($html, LIBXML_NONET);
        $xpath = new \DOMXPath($document);

        $tiles = $xpath->query('//*[@data-home-card-grid="paths"]/a[@data-learning-path]');
        $this->assertCount(4, $tiles);

        $routes = [
            'courses.index',
            'assessments.quizzes',
            'assessments.exams',
            'articles.index',
        ];

        foreach ($routes as $index => $route) {
            $tile = $tiles->item($index);

            $this->assertSame(
                route($route), $tile->getAttribute('href')
            );

            $this->assertSame(['courses','quizzes','exams','articles'][$index], $tile->getAttribute('data-learning-path'));
            $this->assertSame(0, $xpath->query('.//svg | .//a | .//button', $tile)->length);
            $this->assertSame(1, $xpath->query('./h3', $tile)->length);
            $this->assertSame(1, $xpath->query('./p', $tile)->length);
            $this->assertStringContainsString('sr-path-card', $tile->getAttribute('class'));

            $this->assertNotEmpty(trim($tile->textContent));
        }

        $css = file_get_contents(public_path('css/home-sunrise.css'));
        $this->assertStringContainsString('.sr-path-card::before', $css);
        $this->assertStringContainsString('pointer-events:none', $css);
        foreach (['courses','quizzes','exams','articles'] as $kind) {
            $this->assertStringContainsString('data-learning-path="'.$kind.'"] { --sr-path-art:url("data:image/svg+xml,', $css);
        }
    }

    public function test_course_and_profile_titles_are_real_links_without_trailing_arrow_icons(): void
    {
        $course = file_get_contents(resource_path('views/components/public-course-card.blade.php'));
        $person = file_get_contents(resource_path('views/components/public-person-card.blade.php'));
        $learning = file_get_contents(resource_path('views/components/learning-card.blade.php'));

        $this->assertStringContainsString('<a href="{{ route(', $course);
        $this->assertStringContainsString('{{ $course->title }}</a>', $course);
        $this->assertStringContainsString('{{ $profile->display_name }}</a>', $person);
        $this->assertStringContainsString('premium-corner-icon', $course);
        $this->assertStringContainsString('premium-corner-icon', $person);
        $this->assertStringNotContainsString('arrow-up-right', $course);
        $this->assertStringNotContainsString('arrow-up-right', $learning);
        $this->assertStringNotContainsString(' →', $learning);
    }
    public function test_static_featured_cards_use_the_same_motion_without_becoming_links(): void
    {
        $cefrBlade = file_get_contents(resource_path('views/cefr/index.blade.php'));
        $workspaceCefr = file_get_contents(resource_path('views/workspace/student/cefr.blade.php'));
        $this->assertStringContainsString('<article id="{{ $level->code }}" data-cefr-level-card class="premium-card', $cefrBlade);
        $this->assertStringContainsString('<article data-cefr-level-card class="premium-card', $workspaceCefr);

        foreach ([
            'information/about.blade.php' => 'premium-card premium-card-on-navy relative min-h-36',
            'authors/index.blade.php' => 'premium-card premium-card-on-navy relative min-h-36',
            'learning/exams.blade.php' => 'premium-card rounded-3xl border border-slate-200 bg-white p-8',
            'learning/reading.blade.php' => 'premium-card rounded-3xl border border-slate-200 bg-white p-8',
            'learning/leaderboard.blade.php' => 'premium-card flex min-h-60 flex-col',
            'learning/recommendations.blade.php' => 'premium-card rounded-3xl border border-slate-200',
        ] as $view => $class) {
            $content = file_get_contents(resource_path('views/'.$view));
            $this->assertIsString($content);
            $this->assertStringContainsString($class, $content);
        }

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.premium-card:hover', $css);
        $this->assertStringContainsString('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)', $css);
        $this->assertStringContainsString('.premium-card { translate: none !important; }', $css);

        $this->get('/cefr?lang=en')->assertOk();
        $this->get('/information/about?lang=en')->assertOk();
    }

}
