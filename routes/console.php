<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('editorial:publish-learning-articles {author : Administrator user ID}', function (string $author) {
    $seeder = app(\Database\Seeders\LearningCategoryArticleSeeder::class);
    $seeder->setCommand($this);
    $seeder->run((int) $author);
})->purpose('Publish five English reading articles per covered active learning category');

Artisan::command('courses:import-starter {author : Administrator user ID}', function (string $author) {
    $seeder = app(\Database\Seeders\StarterCourseSeeder::class);
    $seeder->setCommand($this);
    $seeder->run((int) $author);
})->purpose('Create 20 draft courses with lessons and featured images');

Artisan::command('quizzes:import-starter {author? : Administrator user ID for the Media Library}', function (?string $author = null) {
    if ($author !== null && (!ctype_digit($author) || (int) $author < 1)) {
        $this->error('Enter a valid administrator user ID.');
        return 1;
    }

    $count = app(\Database\Seeders\StarterQuizSeeder::class)->run($author === null ? null : (int) $author);
    $this->info("New draft quizzes: $count");
    $this->line('Starter bank: 50 quizzes, 20 questions each, 50 featured covers');

    return 0;
})->purpose('Import or verify the 50 starter English quiz drafts');

Artisan::command('quizzes:publish-practice', function () {
    $count = app(\Database\Seeders\StarterQuizSeeder::class)->publishPractice();
    $this->info("Public practice quizzes: $count");
})->purpose('Publish the ten selected free English practice quizzes with two attempts each');

Artisan::command('exams:publish-specialized-practice', function () {
    $exams = app(\Database\Seeders\SpecializedPracticeExamSeeder::class)->run();
    $this->info("Specialized practice exams: {$exams->count()}");
    foreach ($exams as $exam) {
        $this->line($exam->title.' | '.$exam->publicUrl());
    }
})->purpose('Publish ten standalone English practice exams with 50 questions and a 120-minute timer');

Artisan::command('exams:publish-expanded-specialized-practice', function () {
    $exams = app(\Database\Seeders\ExpandedSpecializedPracticeExamSeeder::class)->run();
    $this->info("Additional Specialized practice exams: {$exams->count()}");
    foreach ($exams as $exam) {
        $this->line($exam->title.' | '.$exam->publicUrl());
    }
})->purpose('Publish twenty additional English practice exams with 50 questions and a 120-minute timer');


Artisan::command('social-media:publish-due', function () {
    if (!config('social-publishing.enabled') || !config('social-publishing.scheduler_enabled')) {
        $this->info('Social publishing scheduler disabled.');
        return 0;
    }
    $posts = \App\Models\SocialPublishingPost::where('status','scheduled')->where('scheduled_at','<=',now())->orderBy('scheduled_at')->limit(10)->get();
    foreach ($posts as $post) {
        try { app(\App\Support\SocialPostDelivery::class)->deliver($post,null); }
        catch (\Throwable) { $this->warn('Publication requires review for draft '.$post->public_id); }
    }
    $pending = \App\Models\SocialPublishingPost::where('status','processing')->whereNotNull('video_asset_id')->orderBy('updated_at')->limit(10)->get();
    foreach ($pending as $post) {
        try { app(\App\Support\SocialPostDelivery::class)->resumeVideo($post); }
        catch (\Throwable) { $this->warn('Video processing requires review for draft '.$post->public_id); }
    }
    return 0;
})->purpose('Publish explicitly approved, due Page posts and resume prepared videos without duplicate public writes');

\Illuminate\Support\Facades\Schedule::command('social-media:publish-due')->everyMinute()->withoutOverlapping(10)
    ->when(fn()=>config('social-publishing.enabled') && config('social-publishing.scheduler_enabled'));
