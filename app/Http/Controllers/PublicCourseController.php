<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Course;
use App\Models\PublicProfile;
use App\Models\User;
use App\Models\CourseInstructorAssignment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicCourseController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable','string','max:200'],
            'category' => ['nullable','string','max:100'],
            'level' => ['nullable',Rule::in(['A1','A2','B1','B2','C1','C2'])],
            'group' => ['nullable',Rule::in(array_keys(Category::GROUPS))],
            'mode' => ['nullable',Rule::in(['online','onsite','hybrid'])],
        ]);

        $search = trim((string) ($filters['q'] ?? ''));
        $category = $filters['category'] ?? null;
        $level = $filters['level'] ?? null;
        $group = $filters['group'] ?? null;
        $mode = $filters['mode'] ?? null;

        $courses = Course::discoverable()
            ->with(['category:id,slug,name,code', 'featuredMedia'])
            ->withCount('lessons')
            ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($search) {
                $inner->where('title','like','%'.$search.'%')
                    ->orWhere('summary','like','%'.$search.'%')
                    ->when(preg_match('/^[1-9][0-9]{5}$/D', $search), fn ($match) => $match->orWhere('public_id', (int) $search))
                    ->orWhereHas('category',fn($categories)=>$categories
                        ->where('name','like','%'.$search.'%'));
            }))
            ->when($category,fn($query)=>$query->whereHas('category',fn($categories)=>
                $categories->where('slug',$category)->where('is_published',true)))
            ->when($level, fn($query)=>$query->where('cefr_level',$level))
            ->when($group, fn($query)=>$query->whereHas('category',fn($categories)=>
                $categories->where('group',$group)->where('is_published',true)))
            ->when($mode, fn($query)=>$query->where('delivery_mode',$mode))
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(12)->withQueryString()
            ->appends(['lang' => app()->getLocale()])->fragment('course-results');

        $featuredInstructors = PublicProfile::visible()
            ->where('kind','instructor')->orderBy('display_name')->limit(4)->get();

        return view('courses.index', [
            'courses'=>$courses,'search'=>$search,'category'=>$category,
            'level'=>$level,'group'=>$group,'mode'=>$mode,
            'featuredInstructors'=>$featuredInstructors,
            'categories'=>Category::published()->whereHas('courses', fn ($courses) => $courses->discoverable())->orderBy('sort_order')
                ->get(['id','slug','name','code']),
        ]);
    }

    public function show(Request $request, Course $course): View
    {
        abort_unless(Course::discoverable()->whereKey($course->id)->exists(),404);

        $course->load([
            'category:id,slug,name,code', 'featuredMedia',
            'modules.lessons' => fn ($lessons) => $lessons
                ->select('course_lessons.id', 'course_module_id', 'title', 'duration_minutes')
                ->selectRaw("
                    CASE
                        WHEN LOWER(COALESCE(content_html, '')) LIKE ? THEN 'youtube'
                        WHEN LOWER(COALESCE(content_html, '')) LIKE ? THEN 'video'
                        WHEN LOWER(COALESCE(content_html, '')) LIKE ? THEN 'audio'
                        WHEN EXISTS (SELECT 1 FROM course_lesson_media AS clm JOIN editor_media AS em ON em.id = clm.editor_media_id WHERE clm.course_lesson_id = course_lessons.id AND em.mime = 'application/pdf') THEN 'pdf'
                        WHEN EXISTS (SELECT 1 FROM course_lesson_media AS clm JOIN editor_media AS em ON em.id = clm.editor_media_id WHERE clm.course_lesson_id = course_lessons.id AND em.mime IN ('application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')) THEN 'word'
                        WHEN EXISTS (SELECT 1 FROM course_lesson_media AS clm JOIN editor_media AS em ON em.id = clm.editor_media_id WHERE clm.course_lesson_id = course_lessons.id AND em.mime IN ('application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv')) THEN 'spreadsheet'
                        WHEN LOWER(COALESCE(content_html, '')) LIKE ? THEN 'image'
                        WHEN LOWER(COALESCE(content_html, '')) LIKE ? THEN 'code'
                        WHEN LOWER(COALESCE(content_html, '')) LIKE ? THEN 'attachment'
                        WHEN LOWER(COALESCE(content_html, '')) LIKE ? THEN 'button'
                        ELSE 'text'
                    END AS outline_icon_type
                ", ['%<figure%data-youtube=%', '%<video%', '%<audio%', '%<img%', '%<pre%', '%data-resource="file"%', '%data-resource="button"%']),
        ])->loadCount('lessons');

        $student = $request->user();
        $existingEnrollment = $student?->role === User::ROLE_STUDENT
            ? $course->enrollments()->where('student_id', $student->id)
                ->withExists(['lessonProgress', 'attempts', 'examAttempts', 'homeworkSubmissions'])->first()
            : null;
        $isBookmarked = $student?->role === User::ROLE_STUDENT && \App\Models\CourseBookmark::query()
            ->where('student_id', $student->id)->where('course_id', $course->id)->exists();
        $hasStarted = $existingEnrollment?->status === 'approved' && (
            $existingEnrollment->started_at !== null || $existingEnrollment->lesson_progress_exists
            || $existingEnrollment->attempts_exists || $existingEnrollment->exam_attempts_exists
            || $existingEnrollment->homework_submissions_exists
        );

        $instructorIds=CourseInstructorAssignment::query()
            ->where('course_id',$course->id)->where('status','active')
            ->pluck('instructor_id');
        $educators=PublicProfile::visible()->where('kind','instructor')
            ->whereIn('user_id',$instructorIds)->orderBy('display_name')->get();
        $relatedCourses=Course::discoverable()->where('category_id',$course->category_id)
            ->whereKeyNot($course->id)->with(['category', 'featuredMedia'])->withCount('lessons')
            ->orderBy('title')->limit(4)->get();

        return view('courses.show',compact(
            'course','existingEnrollment','hasStarted','educators','relatedCourses','isBookmarked'
        ));
    }
}
