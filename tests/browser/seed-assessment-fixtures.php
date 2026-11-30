<?php

use App\Models\CourseExam;
use App\Models\EditorMedia;
use App\Models\ExamType;
use App\Models\User;
use App\Support\GuestAssessment;
use Illuminate\Support\Facades\Storage;

$root = realpath(__DIR__.'/../..');

function requireQa(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('QA_GUARD_FAILED: '.$label);
    }
}

// This fixture must never run against a production installation.
requireQa(getenv('GITHUB_ACTIONS') === 'true', 'github_runner');
requireQa(getenv('CI') === 'true', 'ci_environment');
requireQa(getenv('APP_ENV') === 'testing', 'testing_environment');
requireQa(
    realpath(getenv('GITHUB_WORKSPACE') ?: '/nonexistent') === $root,
    'github_workspace'
);
requireQa(
    !str_starts_with($root, '/www/wwwroot/'),
    'not_production_webroot'
);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';

$app->make(
    Illuminate\Contracts\Console\Kernel::class
)->bootstrap();

requireQa(app()->environment('testing'), 'application_environment');
requireQa(config('database.default') === 'sqlite', 'sqlite_only');

$database = realpath(
    (string) config('database.connections.sqlite.database')
);

requireQa(
    $database === realpath(
        $root.'/database/browser-assessment-qa.sqlite'
    ) && $database !== false,
    'dedicated_qa_database'
);

requireQa(
    config('filesystems.managed') === 'local',
    'local_storage'
);

requireQa(GuestAssessment::enabled(), 'guest_rehearsal_enabled');

$type = ExamType::firstOrCreate([
    'kind' => 'quiz',
    'name' => 'Browser Assessment QA',
]);

$admin = User::factory()->create([
    'role' => 'admin',
    'email' => 'assessment-browser-fixture@example.test',
]);

$defaults = [
    'kind' => 'quiz',
    'exam_type_id' => $type->id,
    'course_id' => null,
    'pricing' => null,
    'published' => true,
    'time_limit' => 5,
    'passing_percent' => 100,
    'attempt_limit' => 1,
    'shuffle' => false,
    'gamified' => false,
    'live_feedback' => false,
    'instructions_html' => '<p>Synthetic browser acceptance.</p>',
];

$specialized = CourseExam::create([
    'title' => 'Browser QA Specialized Assessment',
    'viewer_mode' => 'specialized',
    'guest_enabled' => false,
    'questions' => [[
        'format' => 'choice',
        'prompt' => 'Choose the correct QA answer',
        'a' => 'Correct QA answer',
        'b' => 'Incorrect QA answer',
        'correct' => 'a',
        'points' => 1,
    ]],
] + $defaults);

$wav = 'RIFF'.pack('V', 16036).'WAVEfmt '
    .pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
    .'data'.pack('V', 16000).str_repeat("\0", 16000);

$path = 'editor-media/browser-assessment-qa.wav';

requireQa(
    Storage::disk('local')->put($path, $wav),
    'synthetic_audio_created'
);

$media = EditorMedia::create([
    'context' => 'exam',
    'uploaded_by' => $admin->id,
    'mime' => 'audio/wav',
    'path' => $path,
    'original_name' => 'browser-qa.wav',
    'size' => strlen($wav),
]);

$guest = CourseExam::create([
    'title' => 'Browser QA Native Guest Assessment',
    'viewer_mode' => 'default',
    'guest_enabled' => true,
    'live_feedback' => true,
    'questions' => [[
        'format' => 'listening',
        'prompt' => 'Listen and choose the QA answer',
        'a' => 'Correct listening answer',
        'b' => 'Incorrect listening answer',
        'correct' => 'a',
        'points' => 1,
        'media_id' => $media->id,
        'feedback' => 'Private QA answer explanation',
    ]],
] + $defaults);

$guest->media()->attach($media->id);

requireQa($specialized->isSpecialized(), 'specialized_fixture');
requireQa(!GuestAssessment::allowed($specialized), 'engine_separation');
requireQa(GuestAssessment::allowed($guest), 'guest_fixture');

file_put_contents(
    __DIR__.'/.qa-assessment-fixtures.json',
    json_encode([
        'specialized' => route(
            'public.quizzes.show', $specialized, false
        ),
        'guest' => route(
            'public.quizzes.show', $guest, false
        ),
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
);

echo "SPECIALIZED_BROWSER_FIXTURE=READY\n";
echo "NATIVE_GUEST_BROWSER_FIXTURE=READY\n";
echo "PROTECTED_AUDIO_FIXTURE=READY\n";

// The public detail suite uses this same dedicated, guarded, disposable database.
app(\Database\Seeders\StarterCourseSeeder::class)->run($admin->id);
app(\Database\Seeders\LearningCategoryArticleSeeder::class)->run($admin->id);
$course = \App\Models\Course::where('slug', 'english-for-hotel-reception-and-guest-service')->firstOrFail();
$course->update(['status' => 'published', 'published_at' => now()]);
requireQa(\App\Models\Course::discoverable()->whereKey($course->id)->exists(), 'public_course_fixture');
$examType = ExamType::firstOrCreate(['kind' => 'exam', 'name' => 'Browser Detail QA Exam']);
$examDefaults = array_replace($defaults, [
    'kind' => 'exam',
    'exam_type_id' => $examType->id,
    'viewer_mode' => 'default',
    'guest_enabled' => false,
    'questions' => [[
        'format' => 'choice', 'prompt' => 'PRIVATE_DETAIL_QA_QUESTION',
        'a' => 'Correct QA response', 'b' => 'Incorrect QA response', 'correct' => 'a', 'points' => 1,
    ]],
]);
$exam = CourseExam::create(['title' => 'Browser Detail QA Published Exam'] + $examDefaults);
CourseExam::create(['title' => 'Browser Detail QA Course Exam'] + array_replace($examDefaults, ['course_id' => $course->id]));
$article = \App\Models\ContentEntry::where('type', 'post')->where('slug', 'efl-keep-a-weekly-english-journal')->firstOrFail();
file_put_contents(__DIR__.'/.qa-public-detail-fixtures.json', json_encode([
    'course' => route('courses.show', $course->getRouteKey(), false),
    'course assessments' => route('learning.exam.show', $course->getRouteKey(), false),
    'quiz' => route('public.quizzes.show', $guest, false),
    'exam' => route('public.exams.show', $exam, false),
    'article' => route('articles.show', $article->getRouteKey(), false),
    'specialized' => route('public.quizzes.show', $specialized, false),
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo "PUBLIC_DETAIL_BROWSER_FIXTURES=READY\n";


// Dedicated editorial visual fixture, after all original fixtures. The same
// production-denying guards above apply to every database write below.
$editorialCategory = \App\Models\Category::create([
    'name' => 'Editorial QA — Reading practice', 'slug' => 'ui9a-editorial-qa',
    'code' => 'UI9AQA', 'group' => 'english-courses', 'description' => 'Synthetic editorial reading category.',
    'is_published' => true, 'sort_order' => 999,
]);
$editorialOther = \App\Models\Category::create([
    'name' => 'Editorial QA — Related learning', 'slug' => 'ui9a-related-qa',
    'code' => 'UI9ARB', 'group' => 'english-courses', 'description' => 'Synthetic related reading category.',
    'is_published' => true, 'sort_order' => 999,
]);
$editorialHidden = \App\Models\Category::create([
    'name' => 'Editorial QA — Hidden', 'slug' => 'ui9a-hidden-qa',
    'code' => 'UI9AHQ', 'group' => 'english-courses', 'description' => 'Synthetic hidden category.',
    'is_published' => false, 'sort_order' => 999,
]);
$editorialTerm = \App\Models\PostTerm::create([
    'kind' => 'tag', 'name' => 'UI9A reading practice', 'slug' => 'ui9a-reading-practice',
    'description' => 'Synthetic shared taxonomy.',
]);
$makeEditorial = fn (string $slug, string $title, array $overrides = []) =>
    \App\Models\ContentEntry::create(array_replace([
        'type' => 'post', 'slug' => $slug, 'title' => $title, 'summary' => 'Isolated editorial browser evidence.',
        'body' => 'Synthetic reading practice for browser acceptance.',
        'status' => 'published', 'published_at' => now()->subDay(),
        'category_id' => $editorialCategory->id, 'created_by' => $admin->id, 'updated_by' => $admin->id,
    ], $overrides));
requireQa($article->featured_kind === 'image' && $article->featuredMedia !== null, 'editorial_cover_exists');
$paragraph = '<p>Build a consistent reading habit by choosing a useful topic, noting the main idea, and discussing a short passage with a learning partner. '
    .'ការអានជាប្រចាំជួយពង្រឹងការយល់ដឹង និងជំនាញភាសា។ 坚持阅读可以提高理解能力，并帮助学习者建立良好的学习习惯。</p>';
$longHtml = '';
for ($i = 1; $i <= 8; $i++) {
    $longHtml .= '<h3>Reading practice '.$i.' — ការអាន — 阅读练习</h3>'.str_repeat($paragraph, 2);
}
$longHtml .= '<table><thead><tr><th>Learning goal</th><th>Reading activity</th><th>Reflection</th><th>Evidence</th><th>Next step</th><th>Review date</th></tr></thead><tbody>'
    .'<tr><td>Vocabulary</td><td>Read a new passage</td><td>Summarize the main idea</td><td>Keep a reading journal</td><td>Discuss with a partner</td><td>Next week</td></tr>'
    .'</tbody></table><p>End of editorial reading fixture.</p>';
$editorial = $makeEditorial(
    'ui9a-long-editorial-qa',
    'A practical guide to building independent reading habits and lifelong learning — ការអាន និងការសិក្សា — 阅读与终身学习',
    ['body' => strip_tags($longHtml), 'body_html' => $longHtml, 'featured_kind' => 'image',
        'featured_media_id' => $article->featured_media_id, 'featured_alt' => $article->featured_alt]
);
$editorial->terms()->attach($editorialTerm);
$categoryRows = collect();
$relatedRows = collect();
for ($i = 1; $i <= 12; $i++) {
    $categoryRows->push($makeEditorial('ui9a-category-'.$i, 'Reading practice '.$i.' — ការអាន និងការសិក្សា — 阅读练习与学习方法'));
    $relatedEntry = $makeEditorial('ui9a-related-'.$i, 'Independent learning '.$i.' — ការសិក្សាដោយខ្លួនឯង — 自主学习方法', ['category_id' => $editorialOther->id]);
    $relatedEntry->terms()->attach($editorialTerm);
    $relatedRows->push($relatedEntry);
}
$excluded = [];
$excluded[] = $makeEditorial('ui9a-private-draft', 'PRIVATE_UI9A_DRAFT', ['status' => 'draft']);
$excluded[] = $makeEditorial('ui9a-private-future', 'PRIVATE_UI9A_FUTURE', ['published_at' => now()->addDay()]);
$excluded[] = $makeEditorial('ui9a-private-hidden', 'PRIVATE_UI9A_HIDDEN', ['category_id' => $editorialHidden->id]);
$deletedEditorial = $makeEditorial('ui9a-private-deleted', 'PRIVATE_UI9A_DELETED');
$deletedEditorial->delete();
$excluded[] = $deletedEditorial;
foreach ($excluded as $entry) {
    $entry->terms()->attach($editorialTerm);
    requireQa(!\App\Models\ContentEntry::publishedArticles()->whereKey($entry->id)->exists(), 'editorial_exclusion');
}
$expectedRows = fn ($rows) => $rows->reverse()->take(10)->values()->map(fn ($entry) => [
    'path' => route('articles.show', $entry->getRouteKey(), false),
    'title' => $entry->title,
])->all();
requireQa($categoryRows->count() === 12 && $relatedRows->count() === 12, 'editorial_fixture_capacity');
file_put_contents(__DIR__.'/.qa-editorial-full-page.json', json_encode([
    'path' => route('articles.show', $editorial->getRouteKey(), false),
    'category' => $editorialCategory->slug,
    'categoryName' => $editorialCategory->name,
    'related' => $expectedRows($relatedRows),
    'categoryArticles' => $expectedRows($categoryRows),
    'excluded' => array_map(fn ($entry) => $entry->title, $excluded),
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
echo "EDITORIAL_FULL_PAGE_FIXTURE=READY RELATED=12 CATEGORY=12 EXCLUDED=4\n";
