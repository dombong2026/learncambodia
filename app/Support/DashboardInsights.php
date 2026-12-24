<?php

namespace App\Support;

use App\Models\AcademicEvidenceReview;
use App\Models\AppearanceRevision;
use App\Models\Course;
use App\Models\CourseExam;
use App\Models\CourseEnrollment;
use App\Models\CourseBookmark;
use App\Models\ExamAttempt;
use App\Models\CourseHomeworkAssignment;
use App\Models\CourseInstructorAssignment;
use App\Models\HomeworkSubmission;
use App\Models\LessonProgress;
use App\Models\PracticeAttempt;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

final class DashboardInsights
{
    private static function metric(string $label, int $value, string $icon, string $url, string $detail): array
    {
        return compact('label', 'value', 'icon', 'url', 'detail');
    }

    public static function admin(): array
    {
        $pendingCourses = Course::where('status', 'pending_review')->count();
        $pendingEnrollments = CourseEnrollment::where('status', 'pending')->count();
        $pendingHomework = CourseHomeworkAssignment::where('status', 'pending_review')->count();
        $pendingEvidence = AcademicEvidenceReview::where('status', 'pending_review')->count();
        $pendingAppearance = AppearanceRevision::where('status', 'pending_review')->count();

        $courseReviewsUrl = route('admin.reviews.index', ['focus' => 'courses', 'lang' => app()->getLocale()]);
        $queue = [
            ['label' => __('dashboard.course_reviews'), 'value' => $pendingCourses, 'url' => $courseReviewsUrl],
            ['label' => __('dashboard.enrollment_reviews'), 'value' => $pendingEnrollments, 'url' => route('admin.reviews.index',['focus'=>'enrollments'])],
            ['label' => __('dashboard.homework_reviews'), 'value' => $pendingHomework, 'url' => route('admin.homework.reviews')],
            ['label' => __('dashboard.appearance_reviews'), 'value' => $pendingAppearance, 'url' => route('admin.reviews.index',['focus'=>'appearance'])],
            ['label' => __('dashboard.academic_reviews'), 'value' => $pendingEvidence, 'url' => route('admin.academic.evidence')],
        ];

        // Count actual enrollment-request events; no attendance or payment estimates.
        $series = DB::table('course_enrollments')
            ->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total','day');

        $daily = [];
        foreach (range(6, 0) as $daysAgo) {
            $day = now()->subDays($daysAgo)->toDateString();
            $daily[] = ['date'=>$day,'count'=>(int) ($series[$day] ?? 0)];
        }

        // Aggregate existing assessment records; no learner identity or estimated activity.
        $publishedAssessments = CourseExam::query()->where('published', true)
            ->whereIn('kind', ['exam', 'quiz'])->selectRaw('kind, COUNT(*) as total')
            ->groupBy('kind')->pluck('total', 'kind');
        $recentAssessments = ExamAttempt::query()
            ->whereBetween('submitted_at', [now()->subDays(6)->startOfDay(), now()]);
        $registeredSubmissions = (clone $recentAssessments)
            ->where(fn ($query) => $query->whereNotNull('student_id')->orWhereNotNull('course_enrollment_id'))->count();
        $guestSubmissions = (clone $recentAssessments)
            ->whereNull('student_id')->whereNull('course_enrollment_id')->count();

        return [
            'role'=>'admin','heading'=>__('dashboard.admin_heading'),
            'description'=>__('dashboard.admin_description'),
            'stats'=>[
                self::metric(__('dashboard.approved_enrollments'),
                    CourseEnrollment::where('status','approved')->count(),
                    'users',route('admin.reviews.index',['focus'=>'enrollments']),__('dashboard.real_record_count')),
                self::metric(__('dashboard.published_courses'),
                    Course::discoverable()->count(),
                    'book',route('admin.courses.index'),__('dashboard.public_catalogue')),
                self::metric(__('dashboard.instructor_accounts'),
                    User::where('role',User::ROLE_INSTRUCTOR)->count(),
                    'graduation',route('admin.instructors.index'),__('dashboard.provisioned_accounts')),
                self::metric(__('dashboard.pending_approvals'),
                    $pendingCourses+$pendingEnrollments+$pendingHomework+$pendingAppearance+$pendingEvidence,
                    'shield',$courseReviewsUrl,__('dashboard.awaiting_review')),
                self::metric(__('dashboard.graded_homework'),
                    HomeworkSubmission::where('status','graded')->count(),
                    'activity',route('admin.academic.gradebook'),__('dashboard.internal_grades')),
            ],
            'reviewQueue'=>$queue,
            'enrollmentTrend'=>$daily,
            'assessmentActivity'=>[
                ['label'=>__('dashboard.published_exams'), 'value'=>(int) ($publishedAssessments['exam'] ?? 0),
                    'icon'=>'exam-sheet', 'url'=>route('admin.exams.index')],
                ['label'=>__('dashboard.published_quizzes'), 'value'=>(int) ($publishedAssessments['quiz'] ?? 0),
                    'icon'=>'quiz-bank', 'url'=>route('admin.quizzes-manager.index')],
                ['label'=>__('dashboard.registered_submissions_week'), 'value'=>$registeredSubmissions,
                    'icon'=>'user-check', 'url'=>null],
                ['label'=>__('dashboard.guest_submissions_week'), 'value'=>$guestSubmissions,
                    'icon'=>'users', 'url'=>null],
            ],
            'learningActivity'=>[
                ['label'=>__('dashboard.student_accounts'), 'value'=>User::where('role',User::ROLE_STUDENT)->count(),
                    'icon'=>'users', 'url'=>route('admin.users.index')],
                ['label'=>__('dashboard.completed_lesson_records'), 'value'=>LessonProgress::whereNotNull('completed_at')->count(),
                    'icon'=>'book-open', 'url'=>route('admin.learning.report')],
                ['label'=>__('dashboard.practice_submissions'), 'value'=>PracticeAttempt::whereNotNull('submitted_at')->count(),
                    'icon'=>'clipboard-check', 'url'=>route('admin.learning.report')],
            ],
        ];
    }

    public static function student(User $student): array
    {
        $id = $student->id;
        $scope = fn ($query) => $query->where('student_id', $id)->where('status','approved');

        $activeCourses = CourseEnrollment::query()
            ->where('student_id',$id)->where('status','approved')
            ->whereHas('course', fn ($query) => $query->published())
            ->with(['course' => fn ($query) => $query->withCount('lessons')])
            ->withCount(['lessonProgress as completed_lessons_count' =>
                fn ($query) => $query->whereNotNull('completed_at')
                    ->whereHas('lesson.module', fn ($module) => $module->whereColumn('course_modules.course_id', 'course_enrollments.course_id'))])
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(4)->get();

        $upcoming = CourseHomeworkAssignment::published()
            ->whereNotNull('due_at')->where('due_at','>=',now())
            ->whereHas('course', fn ($query) => $query->published()
                ->whereHas('enrollments',$scope))
            ->whereDoesntHave('submissions', fn ($submissions) =>
                $submissions->whereHas('enrollment',fn ($enrollments) => $enrollments
                    ->where('student_id',$id))
                    ->whereIn('status',['submitted','graded']))
            ->with('course')->orderBy('due_at')->limit(6)->get();

        $practice = PracticeAttempt::query()
            ->whereHas('enrollment',fn($query)=>$query->where('student_id',$id))
            ->with('quiz.course.category')
            ->orderByDesc('submitted_at')->orderByDesc('id')->limit(50)->get();

        $performance = $practice->groupBy(fn($attempt) =>
            $attempt->quiz?->course?->category?->name ?? __('dashboard.uncategorized'))
            ->map(fn($attempts) => [
                'value'=>(int) round($attempts->avg('score_percent')),
                'sample'=>$attempts->count(),
            ])->sortByDesc('sample')->take(5)->all();

        $completed = LessonProgress::query()
            ->whereNotNull('completed_at')->where('completed_at','>=',now()->subDays(35)->startOfDay())
            ->whereHas('enrollment', $scope)->pluck('completed_at');
        $attempted = PracticeAttempt::query()
            ->where('submitted_at','>=',now()->subDays(35)->startOfDay())
            ->whereHas('enrollment',$scope)->pluck('submitted_at');
        $submitted = HomeworkSubmission::query()
            ->where('submitted_at','>=',now()->subDays(35)->startOfDay())
            ->whereHas('enrollment',$scope)->pluck('submitted_at');
        // Only this student's submitted assessments; course results retain the
        // same approved/published enrollment boundary as the existing player.
        $assessmentHistory = ExamAttempt::query()->whereNotNull('submitted_at')
            ->where(fn ($query) => $query
                ->where(fn ($standalone) => $standalone->whereNull('course_enrollment_id')
                    ->where('student_id', $id))
                ->orWhereHas('enrollment', fn ($enrollment) => $scope($enrollment)
                    ->whereHas('course', fn ($course) => $course->published())));
        $assessmentDates = (clone $assessmentHistory)
            ->where('submitted_at', '>=', now()->subDays(35)->startOfDay())->pluck('submitted_at');
        $dates = $completed->concat($attempted)->concat($submitted)->concat($assessmentDates)
            ->map(fn($date)=>Carbon::parse($date)->toDateString())->unique()->flip();
        $today = now()->startOfDay();
        $streak = 0;
        $cursor = $dates->has($today->toDateString()) ? $today->copy() : $today->copy()->subDay();
        while ($dates->has($cursor->toDateString()) && $streak < 35) {
            $streak++;
            $cursor->subDay();
        }

        $recentResults = (clone $assessmentHistory)->whereHas('exam')
            ->with('exam:id,title,kind')->orderByDesc('submitted_at')->orderByDesc('id')->limit(6)->get()
            ->map(fn (ExamAttempt $attempt) => [
                'title' => $attempt->snapshot['title'] ?? $attempt->exam->title,
                'kind' => $attempt->exam->kind === 'quiz' ? 'quiz' : 'exam',
                'score' => $attempt->score,
                'date' => $attempt->submitted_at,
                'url' => $attempt->course_enrollment_id
                    ? route('account.exam-attempts.show', [$attempt->course_enrollment_id, $attempt])
                    : route($attempt->resultRoute(), $attempt),
            ]);
        $recentPractice = $practice->filter(fn ($attempt) => $attempt->quiz && $attempt->submitted_at)
            ->take(6)->map(fn ($attempt) => [
                'title' => $attempt->quiz->title,
                'kind' => 'practice',
                'score' => $attempt->score_percent,
                'date' => $attempt->submitted_at,
                'url' => route('account.practice.result', [$attempt->enrollment_id, $attempt->quiz, $attempt]),
            ]);
        $recentResults = $recentResults->concat($recentPractice)->sortByDesc('date')->take(6)->values();

        $bookmarks = CourseBookmark::query()->where('student_id', $id)
            ->whereHas('course', fn ($course) => $course->discoverable());
        $savedCount = (clone $bookmarks)->count();
        $savedCourses = (clone $bookmarks)->with('course.category')->latest('id')->limit(3)->get();

        // Reuse the catalogue's discoverability rules. Recommendations are
        // category-based, not inferred proficiency or an AI-generated score.
        $categoryIds = $activeCourses->pluck('course.category_id')
            ->concat($savedCourses->pluck('course.category_id'))->filter()->unique()->values()->all();
        $recommendations = Course::discoverable()
            ->whereNotIn('id', CourseEnrollment::where('student_id', $id)->select('course_id'))
            ->whereNotIn('id', CourseBookmark::where('student_id', $id)->select('course_id'))
            ->with('category')
            ->when($categoryIds !== [], fn ($query) => $query->orderByRaw(
                'case when category_id in ('.implode(',', array_fill(0, count($categoryIds), '?')).') then 0 else 1 end',
                $categoryIds))
            ->orderByDesc('published_at')->orderByDesc('id')->limit(3)->get();

        $studyWeek = collect(range(6, 0))->map(function (int $daysAgo) use ($dates, $today): array {
            $day = $today->copy()->subDays($daysAgo);
            return ['date' => $day->toDateString(), 'label' => $day->translatedFormat('D'),
                'active' => $dates->has($day->toDateString())];
        })->all();

        return [
            'role'=>'student','heading'=>__('dashboard.student_heading'),
            'description'=>__('dashboard.student_description'),
            'stats'=>[
                self::metric(__('dashboard.active_courses'),
                    CourseEnrollment::where('student_id',$id)->where('status','approved')
                        ->whereHas('course',fn($query)=>$query->published())->count(),
                    'book',route('account.enrollments.index'),__('dashboard.approved_courses')),
                self::metric(__('dashboard.lessons_completed'),
                    LessonProgress::whereNotNull('completed_at')
                        ->whereHas('enrollment',$scope)->count(),
                    'activity',route('account.progress.index'),__('dashboard.self_reported')),
                self::metric(__('dashboard.graded_homework'),
                    HomeworkSubmission::where('status','graded')
                        ->whereHas('enrollment',$scope)->count(),
                    'graduation',route('account.homework.submissions'),__('dashboard.internal_grades')),
                self::metric(__('dashboard.practice_attempts'),
                    PracticeAttempt::whereHas('enrollment',$scope)->count(),
                    'layers',route('account.practice.history'),__('dashboard.practice_only')),
                self::metric(__('dashboard.study_streak'),
                    $streak,'flame',route('account.progress.index'),__('dashboard.streak_window')),
            ],
            'activeCourses'=>$activeCourses,
            'upcoming'=>$upcoming,
            'performance'=>$performance,
            'recentResults'=>$recentResults,
            'savedCount'=>$savedCount,
            'savedCourses'=>$savedCourses,
            'recommendations'=>$recommendations,
            'studyWeek'=>$studyWeek,
        ];
    }

    public static function instructor(User $instructor): array
    {
        $id = $instructor->id;
        $assigned = fn ($query) => $query->published()->whereHas('instructorAssignments',
            fn ($assignments) => $assignments->where('instructor_id',$id)
                ->where('status','active'));
        $pending = fn ($query) => $query->where('status','published')
            ->whereHas('course',$assigned);

        $queue = HomeworkSubmission::query()
            ->where('status','submitted')->whereHas('assignment',$pending)
            ->with(['assignment:id,title,course_id','enrollment.student:id,name'])
            ->orderBy('submitted_at')->limit(5)->get();

        $due = CourseHomeworkAssignment::published()
            ->whereHas('course',$assigned)
            ->whereBetween('due_at',[now(),now()->addDays(7)])
            ->with('course:id,title')->orderBy('due_at')->limit(5)->get();

        return [
            'role'=>'instructor','heading'=>__('dashboard.instructor_heading'),
            'description'=>__('dashboard.instructor_description'),
            'stats'=>[
                self::metric(__('dashboard.assigned_courses'),
                    CourseInstructorAssignment::where('instructor_id',$id)
                        ->where('status','active')->whereHas('course',fn($q)=>$q->published())->count(),
                    'book',route('instructor.courses.index'),__('dashboard.assigned_access')),
                self::metric(__('dashboard.active_students'),
                    CourseEnrollment::where('status','approved')->whereHas('course',$assigned)
                        ->distinct('student_id')->count('student_id'),
                    'users',route('instructor.courses.index'),__('dashboard.distinct_learners')),
                self::metric(__('dashboard.awaiting_grading'),
                    HomeworkSubmission::where('status','submitted')
                        ->whereHas('assignment',$pending)->count(),
                    'pen',route('instructor.grading.index'),__('dashboard.submitted_work')),
                self::metric(__('dashboard.grades_recorded'),
                    HomeworkSubmission::where('status','graded')
                        ->whereHas('assignment',$pending)->count(),
                    'graduation',route('instructor.grading.index'),__('dashboard.internal_grades')),
                self::metric(__('dashboard.due_soon'),
                    CourseHomeworkAssignment::published()
                        ->whereHas('course',$assigned)
                        ->whereBetween('due_at',[now(),now()->addDays(7)])->count(),
                    'activity',route('instructor.homework.index'),__('dashboard.next_seven_days')),
            ],
            'gradingQueue'=>$queue,
            'upcoming'=>$due,
        ];
    }

    public static function developer(User $developer): array
    {
        $tokens = $developer->tokens();
        $active = (clone $tokens)->where('expires_at','>',now())->count();
        $expired = (clone $tokens)->where('expires_at','<=',now())->count();
        $apiRoutes = collect(Route::getRoutes())->filter(fn($route) =>
            str_starts_with($route->uri(),'api/v1/') && in_array('GET',$route->methods(),true))->count();

        return [
            'role'=>'developer','heading'=>__('dashboard.developer_heading'),
            'description'=>__('dashboard.developer_description'),
            'stats'=>[
                self::metric(__('dashboard.active_tokens'),$active,
                    'key',route('developer.tokens.index'),__('dashboard.unexpired_tokens')),
                self::metric(__('dashboard.expired_tokens'),$expired,
                    'shield',route('developer.tokens.index'),__('dashboard.expired_records')),
                self::metric(__('dashboard.token_slots'),max(0,10-$active),
                    'activity',route('developer.tokens.index'),__('dashboard.maximum_ten')),
                self::metric(__('dashboard.read_endpoints'),$apiRoutes,
                    'code',route('developer.apis'),__('dashboard.registered_routes')),
            ],
        ];
    }
}
