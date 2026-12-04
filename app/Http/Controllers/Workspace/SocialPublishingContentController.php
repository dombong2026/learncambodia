<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\ContentEntry;
use App\Models\Course;
use App\Support\SocialPromotionCopy;
use App\Models\LibraryItem;
use App\Support\AdminAccess;
use App\Support\AssessmentCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SocialPublishingContentController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isActiveAccount() && AdminAccess::can($request->user(), 'social-publishing'), 403);
        $input = $request->validate([
            'type' => ['nullable', 'in:all,course,quiz,exam,article,assessment,book'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $type = $input['type'] ?? 'all';
        $search = trim($input['q'] ?? '');
        $page = (int) ($input['page'] ?? 1);
        $types = match ($type) {
            'all' => ['course', 'quiz', 'exam', 'article', 'book'],
            'assessment' => ['quiz', 'exam'],
            default => [$type],
        };
        $size = count($types) === 1 ? 20 : 6;
        $items = [];
        $hasMore = false;
        foreach ($types as $kind) {
            $query = match ($kind) {
                'course' => Course::discoverable(),
                'quiz', 'exam' => AssessmentCatalog::published($kind),
                'article' => ContentEntry::publishedArticles(),
                'book' => LibraryItem::published()->where('kind', 'book'),
            };
            // Only public metadata, never assessment questions, protected files or private records.
            if ($search !== '') {
                $query->whereLike('title', '%'.$search.'%');
            }
            $fields = match ($kind) {
                'course' => ['id','public_id','title','slug','summary','content_language','cefr_level'],
                'article' => ['id','public_id','title','slug','summary','content_language'],
                'book' => ['id','public_id','title','description','language','author','page_count'],
                default => ['id','public_id','title','kind','content_language','time_limit','attempt_limit','passing_percent'],
            };
            $query->select($fields);
            if (in_array($kind, ['quiz','exam'], true)) {
                // Compute the public count in SQL: no question or answer data leaves the database.
                $driver = $query->getModel()->getConnection()->getDriverName();
                if ($driver === 'sqlite') {
                    $query->selectRaw("CASE WHEN json_valid(questions) THEN json_array_length(questions) ELSE NULL END AS public_question_count");
                } elseif (in_array($driver, ['mysql','mariadb'], true)) {
                    $query->selectRaw("CASE WHEN JSON_VALID(questions) THEN JSON_LENGTH(questions) ELSE NULL END AS public_question_count");
                }
            }
            $records = $query->orderBy('title')->orderBy('id')
                ->offset(($page - 1) * $size)->limit($size + 1)->get();
            $hasMore = $hasMore || $records->count() > $size;
            foreach ($records->take($size) as $record) {
                $url = match ($kind) {
                    'course' => route('courses.show', $record),
                    'quiz', 'exam' => $record->publicUrl(),
                    'article' => route('articles.show', $record->getRouteKey()),
                    'book' => route('library.show', $record),
                };
                $items[] = ['type' => $kind, 'title' => $record->title, 'url' => $url,
                    'post_text' => SocialPromotionCopy::make($kind, $record, $url)];
            }
        }
        return response()->json(['items' => $items, 'has_more' => $hasMore && $page < 100])
            ->header('Cache-Control', 'private, no-store');
    }
}
