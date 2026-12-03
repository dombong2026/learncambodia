<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Support\PagePublishing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

final class AdminSocialPublishingController extends Controller
{
    private function confirmed(Request $request): void
    {
        abort_unless($request->user()->isActiveAccount() && time() - (int) $request->session()->get('auth.password_confirmed_at', 0) < min(900, (int) config('auth.password_timeout', 10800)), 403, 'Confirm your password again before managing Page publishing.');
    }

    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', 'in:draft,publishing,published,rejected,uncertain']])['status'] ?? '';
        $pages = SocialPublishingPage::query()->orderBy('provider')->orderBy('name')->get();
        $posts = SocialPublishingPost::with('page')->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate(15)->withQueryString();
        $counts = SocialPublishingPost::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        return view('workspace.admin.social-media.index', compact('pages', 'posts', 'counts', 'status'));
    }

    public function connectForm(): View
    {
        return view('workspace.admin.social-media.connect');
    }

    public function connect(Request $request, PagePublishing $provider): RedirectResponse
    {
        $this->confirmed($request);
        // Never flash the token, provider response, or validation input.
        $validator = Validator::make($request->only('provider', 'page_id', 'password'), [
            'provider' => ['required', 'in:facebook,linkedin'],
            'page_id' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,29}\z/'],
            'password' => ['required', 'string', 'max:8192', 'regex:/\A[\x21-\x7E]+\z/'],
        ]);
        if ($validator->fails()) return to_route('admin.social-media.connect')->withErrors(['connection' => 'Enter a valid provider, numeric Page ID and access token.']);
        $data = $validator->validated();
        try {
            $name = $provider->verify($data['provider'], $data['page_id'], $data['password']);
            SocialPublishingPage::updateOrCreate(['provider' => $data['provider'], 'page_id' => $data['page_id']], [
                'name' => $name, 'access_token' => $data['password'], 'verified_at' => now(), 'connected_by' => $request->user()->id,
            ]);
        } catch (Throwable) {
            return to_route('admin.social-media.connect')->withErrors(['connection' => 'Page verification failed. Check the Page ID, token and provider permissions.']);
        }
        return to_route('admin.social-media.index')->with('status', 'Page connection verified.');
    }

    public function disconnect(Request $request, SocialPublishingPage $page): RedirectResponse
    {
        $this->confirmed($request);
        DB::transaction(function () use ($page): void {
            $locked = SocialPublishingPage::lockForUpdate()->findOrFail($page->id);
            $locked->update(['access_token' => null, 'verified_at' => null]);
        });
        return to_route('admin.social-media.index')->with('status', 'Page disconnected. Publication history retained.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['page_id' => ['required', 'integer', 'exists:social_publishing_pages,id'], 'body' => ['required', 'string', 'max:3000']]);
        $page = SocialPublishingPage::findOrFail($data['page_id']);
        abort_unless($page->connected(), 422, 'Connect the Page first.');
        $post = SocialPublishingPost::create(['public_id' => (string) Str::ulid(), 'social_publishing_page_id' => $page->id, 'body' => $data['body'], 'created_by' => $request->user()->id, 'status' => 'draft']);
        return to_route('admin.social-media.posts.review', $post)->with('status', 'Draft saved. Nothing has been published.');
    }

    public function review(SocialPublishingPost $post): View
    {
        return view('workspace.admin.social-media.review', ['post' => $post->load('page')]);
    }

    public function update(Request $request, SocialPublishingPost $post): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:3000']]);
        abort_unless(SocialPublishingPost::whereKey($post->id)->where('status', 'draft')->update(['body' => $data['body']]) === 1, 409);
        return to_route('admin.social-media.posts.review', $post)->with('status', 'Draft updated.');
    }

    public function publish(Request $request, SocialPublishingPost $post, PagePublishing $provider): RedirectResponse
    {
        $this->confirmed($request);
        abort_unless(config('social-publishing.enabled'), 403, 'Live publishing is disabled.');
        $data = $request->validate(['confirm' => ['accepted'], 'revision' => ['required', 'string', 'size:64']]);
        // Claim once, before any provider write. An interrupted attempt is never retried automatically.
        [$page, $body, $token] = DB::transaction(function () use ($post, $request, $data): array {
            $locked = SocialPublishingPost::lockForUpdate()->findOrFail($post->id);
            abort_unless($locked->status === 'draft' && hash_equals(hash('sha256', $locked->body), $data['revision']), 409, 'Draft changed or already submitted.');
            $page = SocialPublishingPage::lockForUpdate()->findOrFail($locked->social_publishing_page_id);
            abort_unless($page->connected(), 409, 'Page disconnected.');
            $token = $page->access_token;
            $locked->update(['status' => 'publishing', 'published_by' => $request->user()->id, 'attempted_at' => now()]);
            return [$page, $locked->body, $token];
        }, 3);
        try {
            $provider->verify($page->provider, $page->page_id, $token);
        } catch (Throwable) {
            $post->update(['status' => 'rejected']);
            return to_route('admin.social-media.posts.review', $post)->withErrors(['publish' => 'Page access could not be reverified. No publication request was sent.']);
        }
        try {
            [$status, $remote] = $provider->publish($page->provider, $page->page_id, $token, $body);
        } catch (Throwable) {
            $status = 'uncertain'; $remote = null;
        }
        $post->update(['status' => $status, 'remote_id' => $remote, 'published_at' => $status === 'published' ? now() : null]);
        return to_route('admin.social-media.posts.review', $post)->with('status', $status === 'published' ? 'Page post published.' : 'Publication not confirmed. Check the Page before creating another post.');
    }
}
