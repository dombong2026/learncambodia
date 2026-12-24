<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\ContentEntry;
use App\Models\PublicProfile;
use App\Support\PublicId;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicArticleController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['q'=>['nullable','string','max:200'], 'category'=>['nullable','string','max:200']]);
        $search = trim((string) ($filters['q'] ?? ''));
        $category = !empty($filters['category'])
            ? Category::published()->whereHas('articles')->where('slug', $filters['category'])->firstOrFail()
            : null;

        $published = ContentEntry::query()->publishedArticles()
            ->when($category, fn ($query) => $query->where('category_id', $category->id));
        $articles = (clone $published)->with('featuredMedia')
            ->when($search !== '',fn($query)=>$query
                ->where(fn($inner)=>$inner->where('title','like','%'.$search.'%')
                    ->orWhere('summary','like','%'.$search.'%')
                    ->when(preg_match('/^[1-9][0-9]{5}$/D', $search), fn ($match) => $match->orWhere('public_id', (int) $search))))
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(12)->withQueryString();

        $publishedCount = $published->count();

        return view('articles.index',compact('articles','search','publishedCount','category'));
    }

    public function show(string $article): View
    {
        $article = PublicId::lookup(ContentEntry::publishedArticles()->with(['category', 'featuredMedia']), $article);


        $otherArticles = ContentEntry::query()->publishedArticles()->whereKeyNot($article->id);
        $termIds = $article->terms()->pluck('post_terms.id');
        $related = (clone $otherArticles)
            ->when($article->category_id || $termIds->isNotEmpty(), function ($query) use ($article, $termIds) {
                $query->where(function ($matches) use ($article, $termIds) {
                    if ($article->category_id) {
                        $matches->where('category_id', $article->category_id);
                    }
                    if ($termIds->isNotEmpty()) {
                        $matches->orWhereHas('terms', fn ($terms) => $terms->whereIn('post_terms.id', $termIds));
                    }
                });
            })
            ->orderByDesc('id')->limit(10)->get();
        $categoryArticles = $article->category_id
            ? (clone $otherArticles)->where('category_id', $article->category_id)->orderByDesc('id')->limit(10)->get()
            : collect();
        $author=PublicProfile::visible()->where('kind','instructor')
            ->where('user_id',$article->created_by)->first();
        // Legacy plaintext remains escaped; newer HTML is allowlisted by EditorHtml.
        $paragraphs=array_values(array_filter(preg_split('/\R{2,}/u',trim($article->body)) ?: [],fn($p)=>trim($p)!==''));
        return view('articles.show',compact('article','related','categoryArticles','author','paragraphs'));
    }
}
