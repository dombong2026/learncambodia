<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CefrLevel;
use App\Models\Course;
use App\Models\ContentEntry;
use App\Models\CourseExam;
use App\Models\PublicProfile;
use App\Models\CourseInstructorAssignment;
use App\Support\Appearance;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

class CatalogController extends Controller
{
    public function home(): View
    {
        if (\App\Support\WebsiteSkinState::active() !== null) {
            return $this->renderSunrise();
        }

        return Appearance::value('home', 'home_layout') === 'sunrise'
            ? $this->renderSunrise()
            : $this->renderClassicHome();
    }


    public function search(Request $request): View
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:200']]);
        $search = trim((string) ($validated['q'] ?? ''));
        $groups = [];
        $queries = [
            'courses.index' => [Course::discoverable()->with(['category', 'featuredMedia'])->withCount('lessons'), 'nav_courses', 'course'],
            'assessments.exams' => [\App\Support\AssessmentCatalog::published('exam')->with(['type', 'featuredMedia']), 'nav_exams', 'exam'],
            'assessments.quizzes' => [\App\Support\AssessmentCatalog::published('quiz')->with(['type', 'featuredMedia']), 'nav_quizzes', 'quiz'],
            'articles.index' => [ContentEntry::query()->publishedArticles()->with('featuredMedia'), 'nav_articles', 'article'],
        ];

        foreach ($queries as $route => [$query, $label, $kind]) {
            if ($search !== '') {
                $query->where(function ($match) use ($search, $kind) {
                    $match->whereLike('title', '%'.$search.'%');
                    if (in_array($kind, ['course', 'article'], true)) {
                        $match->orWhereLike('summary', '%'.$search.'%');
                        if ($kind === 'course') {
                            $match->orWhereHas('category', fn ($category) => $category->whereLike('name', '%'.$search.'%'));
                        }
                    } else {
                        $match->orWhereHas('type', fn ($type) => $type->whereLike('name', '%'.$search.'%'));
                    }
                    if (preg_match('/^[1-9][0-9]{5}$/D', $search)) {
                        $match->orWhere('public_id', (int) $search);
                    }
                });
            }
            $total = (clone $query)->count();
            $items = in_array($kind, ['course', 'article'], true)
                ? $query->orderByDesc('published_at')->orderByDesc('id')->limit(4)->get()
                : $query->orderByDesc('updated_at')->orderByDesc('id')->limit(4)->get();
            $groups[] = compact('route', 'label', 'kind', 'total', 'items');
        }

        return view('search.index', compact('search', 'groups'));
    }

    public function homePreview(string $layout): View
    {
        abort_unless(in_array($layout, ['classic', 'sunrise'], true), 404);

        return $layout === 'sunrise'
            ? $this->renderSunrise()
            : $this->renderClassicHome();
    }

    private function renderSunrise(): View
    {
        $featuredCategories = Category::query()->visibleInCatalog()
            ->whereIn('code', ['GE', 'IELTS', 'TOEFL', 'TEFL', 'TESOL', 'CEFR'])
            ->orderBy('sort_order')->get();

        $featuredCourses = Course::discoverable()
            ->with(['category', 'featuredMedia'])
            ->withCount('lessons')
            ->orderByDesc('published_at')->orderByDesc('id')->limit(8)->get();

        $latestArticles = ContentEntry::query()->publishedArticles()
            ->orderByDesc('published_at')->orderByDesc('id')->limit(4)->get();

        $featuredInstructors = PublicProfile::visible()
            ->where('kind', 'instructor')
            ->orderByDesc('published_at')->limit(4)->get();

        $publishedCourseCount = Course::discoverable()->count();
        $publishedArticleCount = ContentEntry::query()
            ->publishedArticles()->count();

        $assessments = CourseExam::query()
            ->whereNull('course_id')->where('published', true);

        $quizCount = (clone $assessments)->where('kind', 'quiz')->count();
        $examCount = (clone $assessments)->where('kind', 'exam')->count();

        $latestQuizzes = (clone $assessments)->where('kind', 'quiz')
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(3)->get();

        $latestExams = (clone $assessments)->where('kind', 'exam')
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(3)->get();

        return view('home.sunrise', compact(
            'featuredCategories', 'featuredCourses',
            'latestArticles', 'featuredInstructors',
            'publishedCourseCount', 'publishedArticleCount',
            'quizCount', 'examCount', 'latestQuizzes', 'latestExams'
        ));
    }

    private function renderClassicHome(): View
    {
        $assessments = CourseExam::query()
            ->whereNull('course_id')->where('published', true)->orderByDesc('updated_at')->orderByDesc('id')->limit(4);
        $assessmentColumns = ['id', 'public_id', 'kind', 'title'];
        $featuredExams = (clone $assessments)->where('kind', 'exam')->get($assessmentColumns);
        $featuredQuizzes = $assessments->where('kind', 'quiz')->get($assessmentColumns);

        $featuredCourses = Course::discoverable()->orderByDesc('published_at')->orderByDesc('id')
            ->limit(4)->get(['id', 'public_id', 'slug', 'title']);
        $latestArticles = ContentEntry::query()->publishedArticles()
            ->orderByDesc('published_at')->orderByDesc('id')->limit(4)->get(['id', 'public_id', 'title']);

        return view('home', compact('featuredExams', 'featuredQuizzes', 'featuredCourses', 'latestArticles'));
    }

    public function navigationCategories(): Response
    {
        return response()->view('partials.category-tray-links', [
            'navigationCategories' => Category::forNavigation()->get(),
        ], 200, ['Cache-Control' => 'no-store', 'X-Category-Navigation' => '1']);
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'group' => ['nullable', 'string', Rule::in(array_keys(Category::GROUPS))],
        ]);
        $query = trim($filters['q'] ?? '');
        $group = $filters['group'] ?? null;

        $categories = Category::query()->visibleInCatalog()
            ->withCount(['courses as published_courses_count'=> fn($q)=>$q->discoverable()])
            ->when($group, fn ($builder) => $builder->where('group', $group))
            ->when($query !== '', function ($builder) use ($query): void {
                $builder->where(function ($inner) use ($query): void {
                    $inner->where('code', 'like', '%'.$query.'%')
                        ->orWhere('name', 'like', '%'.$query.'%')
                        ->orWhere('description', 'like', '%'.$query.'%');
                });
            })
            ->orderBy('sort_order')->paginate(12)->withQueryString();

        $groupCounts = Category::visibleInCatalog()->select('group')
            ->selectRaw('COUNT(*) AS aggregate_count')
            ->groupBy('group')->pluck('aggregate_count','group');
        $publishedCategories = Category::visibleInCatalog()->count();
        $publishedCourses = Course::discoverable()->count();
        $cefrLevelCount=CefrLevel::query()->count();
        $featuredInstructors = PublicProfile::visible()->where('kind','instructor')
            ->orderBy('display_name')->limit(4)->get();
        $articles = ContentEntry::query()->publishedArticles()->orderByDesc('id')->limit(3)->get();

        return view('categories.index', compact(
            'categories','group','query','groupCounts','publishedCategories',
            'publishedCourses','featuredInstructors','articles','cefrLevelCount'
        ));
    }

    public function show(Category $category): View
    {
        abort_unless(Category::visibleInCatalog()->whereKey($category->id)->exists(), 404);

        $relatedCategories = Category::query()->visibleInCatalog()
            ->where('group', $category->group)
            ->whereKeyNot($category->getKey())
            ->orderBy('sort_order')->limit(6)->get();

        $courses = $category->courses()->discoverable()
            ->with(['category:id,slug,name,code', 'featuredMedia'])->withCount('lessons')
            ->orderBy('title')->paginate(12);

        $publishedCourseCount = $category->courses()->discoverable()->count();
        $cefrLevelCount=CefrLevel::query()->count();
        $instructorIds = CourseInstructorAssignment::query()
            ->where('status','active')
            ->whereHas('course', fn($q)=>$q->discoverable()
                ->where('category_id',$category->id))
            ->pluck('instructor_id');

        $featuredInstructors = PublicProfile::visible()->where('kind','instructor')
            ->whereIn('user_id',$instructorIds)->orderBy('display_name')->limit(4)->get();

        $articles = $category->articles()->with('featuredMedia')->orderByDesc('id')->paginate(10, pageName: 'articles_page');

        return view('categories.show', compact(
            'category','relatedCategories','courses','publishedCourseCount',
            'featuredInstructors','articles','cefrLevelCount'
        ));
    }
}
