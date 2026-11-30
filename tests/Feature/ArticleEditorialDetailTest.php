<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ContentEntry;
use App\Models\PostTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ArticleEditorialDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_editorial_lists_are_bounded_distinct_public_and_localized(): void
    {
        $this->withoutExceptionHandling();
        $user = User::factory()->create();
        $category = Category::create(['name' => 'Editorial QA', 'description' => 'Published editorial category fixture.', 'slug' => 'editorial-qa', 'code' => 'EDQA', 'group' => 'english-courses', 'is_published' => true, 'sort_order' => 0]);
        $hidden = Category::create(['name' => 'Hidden QA', 'description' => 'Unpublished editorial category fixture.', 'slug' => 'hidden-qa', 'code' => 'HDQA', 'group' => 'english-courses', 'is_published' => false, 'sort_order' => 0]);
        $make = fn (string $slug, array $overrides = []) => ContentEntry::create(array_replace([
            'type' => 'post', 'slug' => $slug, 'title' => $slug, 'summary' => 'Reading summary',
            'body' => 'Editorial test body.', 'status' => 'published', 'published_at' => now()->subDay(),
            'created_by' => $user->id, 'updated_by' => $user->id,
        ], $overrides));
        $current = $make('editorial-current', ['category_id' => $category->id, 'featured_kind' => 'color', 'featured_value' => '#123456']);
        $tagged = $make('editorial-tagged');
        $term = PostTerm::create(['kind' => 'tag', 'name' => 'Editorial QA tag', 'description' => 'Shared editorial taxonomy fixture.', 'slug' => 'editorial-qa-tag']);
        $current->terms()->attach($term);
        $tagged->terms()->attach($term);
        $same = collect();
        for ($i = 1; $i <= 12; $i++) {
            $same->push($make('editorial-category-'.$i, ['category_id' => $category->id]));
            $make('editorial-other-'.$i);
        }
        $make('PRIVATE-DRAFT-UI9A', ['status' => 'draft', 'category_id' => $category->id]);
        $make('PRIVATE-FUTURE-UI9A', ['published_at' => now()->addDay(), 'category_id' => $category->id]);
        $make('PRIVATE-HIDDEN-UI9A', ['category_id' => $hidden->id]);
        $make('PRIVATE-DELETED-UI9A')->delete();
        $make('PRIVATE-PAGE-UI9A', ['type' => 'page']);

        foreach (['en', 'km', 'zh'] as $locale) {
            $response = $this->get($current->publicUrl().'?lang='.$locale)->assertOk()
                ->assertSee('data-article-detail', false)
                ->assertSee('data-article-featured-media', false)
                ->assertSee('data-article-list="related"', false)
                ->assertSee('data-article-list="category"', false)
                ->assertSee(trans('detail.category_articles', [], $locale))
                ->assertSee('Editorial test body.')
                ->assertDontSee('PRIVATE-DRAFT-UI9A')
                ->assertDontSee('PRIVATE-FUTURE-UI9A')
                ->assertDontSee('PRIVATE-HIDDEN-UI9A')
                ->assertDontSee('PRIVATE-DELETED-UI9A')
                ->assertDontSee('PRIVATE-PAGE-UI9A');
            $related = $response->viewData('related');
            $categoryItems = $response->viewData('categoryArticles');
            $this->assertCount(10, $related);
            $this->assertCount(10, $categoryItems);
            $this->assertSame($tagged->id, $related->first()->id);
            $this->assertSame($same->reverse()->take(10)->pluck('id')->values()->all(), $categoryItems->pluck('id')->all());
            $this->assertEmpty($related->pluck('id')->intersect($categoryItems->pluck('id')));
            $this->assertNotContains($current->id, $related->pluck('id'));
            $this->assertNotContains($current->id, $categoryItems->pluck('id'));
            foreach ($related->concat($categoryItems) as $item) {
                $response->assertSee(route('articles.show', ['article' => $item->getRouteKey(), 'lang' => $locale]));
            }
        }
    }

    public function test_uncategorized_article_has_a_real_empty_category_list_and_no_fake_cover(): void
    {
        $user = User::factory()->create();
        $article = ContentEntry::create([
            'type' => 'post', 'slug' => 'editorial-empty', 'title' => 'Editorial empty',
            'body' => 'Plain text reading.', 'status' => 'published', 'published_at' => now()->subDay(),
            'created_by' => $user->id, 'updated_by' => $user->id,
        ]);
        $response = $this->get($article->publicUrl().'?lang=en')->assertOk()
            ->assertSee('data-article-list="category"', false)
            ->assertSee(trans('detail.article_list_empty', [], 'en'))
            ->assertDontSee('data-article-featured-media', false);
        $this->assertCount(0, $response->viewData('categoryArticles'));
    }
}
