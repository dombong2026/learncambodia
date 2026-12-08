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

Artisan::command('exams:populate-general-knowledge-feedback {--apply : Write the verified feedback to the existing draft}', function () {
    $pack = json_decode(file_get_contents(base_path('support/exam-feedback/general-knowledge-720152.json')), true, 512, JSON_THROW_ON_ERROR);
    try {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($pack) {
            $exam = \App\Models\CourseExam::query()->lockForUpdate()->findOrFail($pack['exam_id']);
            if ((int) $exam->public_id !== $pack['public_id'] || $exam->title !== $pack['title']
                || $exam->kind !== 'exam' || $exam->published || $exam->course_id !== null
                || !$exam->live_feedback || (int) $exam->featured_media_id !== $pack['featured_media_id']) {
                throw new \RuntimeException('Target identity, draft status, live feedback or featured media changed. No updates applied.');
            }
            $questions = $exam->questions;
            if (count($questions) !== 100 || count($pack['questions']) !== 100) {
                throw new \RuntimeException('Expected exactly 100 existing questions.');
            }
            $changed = 0;
            foreach ($pack['questions'] as $index => $entry) {
                $current = $questions[$index];
                foreach ($entry['identity'] as $field => $expected) {
                    if (($current[$field] ?? null) !== $expected) {
                        throw new \RuntimeException('Question '.($index + 1).' field '.$field.' changed. No updates applied.');
                    }
                }
                $feedback = $entry['feedback'];
                $fields = ['feedback_a', 'feedback_b', 'feedback_c', 'feedback_d', 'feedback_reference'];
                if (array_diff($fields, array_keys($feedback)) || array_diff(array_keys($feedback), $fields)) {
                    throw new \RuntimeException('Feedback pack has unexpected fields.');
                }
                foreach ($feedback as $key => $reason) {
                    if (!is_string($reason) || blank($reason) || mb_strlen($reason) > ($key === 'feedback_reference' ? 500 : 800)) {
                        throw new \RuntimeException('Invalid feedback for question '.($index + 1));
                    }
                    if (filled($current[$key] ?? null) && $current[$key] !== $reason) {
                        throw new \RuntimeException('Existing detailed feedback differs for question '.($index + 1).'. No updates applied.');
                    }
                    $questions[$index][$key] = $reason;
                }
                if ($questions[$index] !== $current) {
                    $changed++;
                }
            }
            if ($this->option('apply') && $changed > 0) {
                $exam->update(['questions' => $questions]);
                $this->info('APPLIED: 100 questions, 400 option explanations, 100 reference/context fields. Cover, settings and existing attempts unchanged.');
            } elseif ($changed === 0) {
                $this->info('ALREADY_APPLIED: all detailed feedback matches.');
            } else {
                $this->info('DRY_RUN_PASS: 100 questions, 400 option explanations, 100 reference/context fields. No changes made.');
            }

            return 0;
        });
    } catch (\Throwable $error) {
        $this->error('Feedback import rejected: '.$error->getMessage());
        return 1;
    }
})->purpose('Safely enrich existing draft exam 720152 without changing its question identities or cover');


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
