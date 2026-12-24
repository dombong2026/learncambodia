<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\SocialPublishingPage;
use App\Models\EditorMedia;
use App\Support\AdminAccess;
use App\Support\SocialPostPhotos;
use App\Support\SocialFeaturedPhoto;
use App\Support\SocialPostVideo;
use App\Support\ManagedFiles;
use Illuminate\Validation\ValidationException;
use App\Support\SocialPostDelivery;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;
use App\Models\SocialPublishingPost;
use App\Support\PagePublishing;
use App\Support\SocialPageConnectionFailure;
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
        abort_unless($request->user()->isActiveAccount() && time() - (int) $request->session()->get('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800), 403, 'Confirm your password again before managing Page publishing.');
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:draft,scheduled,processing,publishing,published,rejected,uncertain,cancelled'],
            'post_search' => ['nullable', 'string', 'max:150'],
            'destination' => ['nullable', 'integer', 'min:1'],
            'calendar' => ['nullable', 'in:month,week'],
            'calendar_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'],
        ]);
        // Preserve bookmarked legacy filtered URLs, but render only the relevant page.
        $section = match ($request->route()->getName()) {
            'admin.social-media.create' => 'create',
            'admin.social-media.posts.index' => 'posts',
            'admin.social-media.calendar' => 'calendar',
            'admin.social-media.destinations' => 'destinations',
            default => !empty($filters['calendar']) ? 'calendar' : ($request->hasAny(['status','post_search','destination','page']) ? 'posts' : 'overview'),
        };
        if ($section === 'calendar') $filters['calendar'] ??= 'month';
        $status = $filters['status'] ?? '';
        $postSearch = trim($filters['post_search'] ?? '');
        $destination = isset($filters['destination']) ? (int) $filters['destination'] : null;
        $pageQuery = SocialPublishingPage::query()->manageableBy($request->user()->id)->orderBy('provider')->orderBy('name');
        if ($section === 'destinations') {
            $size = $request->query('per_page', '10');
            $perPage = is_scalar($size) && in_array((string) $size, ['5','10','25','50'], true) ? (int) $size : 10;
            $requested = $request->query('page', '1');
            $number = is_scalar($requested) ? filter_var($requested, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
            $last = max(1, (int) ceil($pageQuery->count() / $perPage));
            $pages = $pageQuery->orderBy('id')->paginate($perPage, ['*'], 'page', min($number ?: 1, $last))
                ->appends(['per_page'=>$perPage]);
            if (is_string($request->query('lang'))) $pages->appends(['lang'=>$request->query('lang')]);
        } else {
            $pages = $pageQuery->get();
        }
        $query = SocialPublishingPost::with('page')->manageableBy($request->user()->id)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($destination !== null, fn ($q) => $q->where('social_publishing_page_id', $destination));
        if ($postSearch !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $postSearch).'%';
            $query->whereRaw("body LIKE ? ESCAPE '!'", [$pattern]);
        }
        if ($status === 'scheduled') {
            $query->orderBy('scheduled_at')->orderBy('id');
        } else {
            $query->latest('id');
        }
        $posts = in_array($section, ['overview','posts'], true) ? $query->paginate($section === 'overview' ? 5 : 15)->withQueryString() : null;
        $counts = SocialPublishingPost::query()->manageableBy($request->user()->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $media = $section === 'create' && AdminAccess::can($request->user(),'media') ? EditorMedia::where('context','library')->whereIn('mime',SocialPostPhotos::MIMES)->where('size','<=',5242880)->latest('id')->limit(50)->get() : collect();
        $videos = $section === 'create' && AdminAccess::can($request->user(),'media') ? EditorMedia::where('context','library')->where('mime','video/mp4')->where('size','<=',SocialPostVideo::MAX)->latest('id')->limit(50)->get() : collect();
        // Preserve valid older selections after validation redirects, even beyond the recent library page.
        if ($section === 'create' && AdminAccess::can($request->user(),'media')) {
            $oldIds = array_slice(array_values(array_filter((array)$request->old('media_ids',[]), fn($id)=>is_scalar($id) && ctype_digit((string)$id))),0,4);
            if ($oldIds !== []) {
                $media = $media->merge(EditorMedia::where('context','library')->whereIn('mime',SocialPostPhotos::MIMES)->where('size','<=',5242880)->whereIn('id',$oldIds)->get())->unique('id')->values();
            }
            $oldVideo = $request->old('video_media_id');
            if (is_scalar($oldVideo) && ctype_digit((string)$oldVideo)) {
                $videos = $videos->merge(EditorMedia::where('context','library')->where('mime','video/mp4')->where('size','<=',SocialPostVideo::MAX)->whereKey($oldVideo)->get())->unique('id')->values();
            }
        }
        $featuredSelections = $section === 'create' ? SocialFeaturedPhoto::restore($request->old('featured_refs',[])) : [];
        $calendar = null;
        if ($section === 'calendar') {
            $zone = config('social-publishing.timezone', 'Asia/Phnom_Penh');
            $anchor = Carbon::parse($filters['calendar_date'] ?? now($zone)->toDateString(), $zone)->startOfDay();
            $weekly = $filters['calendar'] === 'week';
            $start = $weekly ? $anchor->copy()->startOfWeek(1) : $anchor->copy()->startOfMonth();
            $end = $weekly ? $start->copy()->addWeek() : $start->copy()->addMonth();
            $from = $start->copy()->timezone(config('app.timezone'));
            $until = $end->copy()->timezone(config('app.timezone'));
            $events = SocialPublishingPost::with('page')->manageableBy($request->user()->id)
                ->when($destination !== null, fn ($q) => $q->where('social_publishing_page_id', $destination))
                ->where(function ($q) use ($from, $until) {
                    $q->where(fn ($s) => $s->where('status','scheduled')->where('scheduled_at','>=',$from)->where('scheduled_at','<',$until))
                      ->orWhere(fn ($p) => $p->where('status','published')->where('published_at','>=',$from)->where('published_at','<',$until));
                })->orderByRaw("CASE WHEN status = 'published' THEN published_at ELSE scheduled_at END")->orderBy('id')->limit(501)->get();
            $truncated = $events->count() > 500;
            $grouped = $events->take(500)->groupBy(fn ($post) => ($post->status === 'published' ? $post->published_at : $post->scheduled_at)->copy()->timezone($zone)->toDateString());
            $days = [];
            for ($day = $start->copy(); $day->lt($end); $day->addDay()) {
                $days[] = ['date'=>$day->copy(), 'posts'=>$grouped->get($day->toDateString(), collect())];
            }
            $calendar = ['mode'=>$filters['calendar'], 'anchor'=>$anchor, 'start'=>$start, 'end'=>$end,
                'previous'=>$weekly ? $start->copy()->subWeek() : $start->copy()->subMonth(),
                'next'=>$end->copy(), 'days'=>$days, 'truncated'=>$truncated];
        }
        return view('workspace.admin.social-media.index', compact('pages', 'posts', 'counts', 'status','media','videos','postSearch','destination','calendar','section','featuredSelections'));
    }

    public function mediaSearch(Request $request): \Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()?->isActiveAccount() && AdminAccess::can($request->user(),'social-publishing') && AdminAccess::can($request->user(),'media'),403);
        $input = $request->validate(['type'=>['required','in:photo,video'],'q'=>['nullable','string','max:100'],'page'=>['nullable','integer','min:1','max:100']]);
        $video = $input['type'] === 'video';
        $term = trim($input['q'] ?? '');
        $page = (int)($input['page'] ?? 1);
        $query = EditorMedia::where('context','library')->whereIn('mime',$video ? ['video/mp4'] : SocialPostPhotos::MIMES)->where('size','<=',$video ? SocialPostVideo::MAX : 5242880);
        if ($term !== '') $query->whereRaw("original_name LIKE ? ESCAPE '!'", ['%'.str_replace(['!','%','_'],['!!','!%','!_'],$term).'%']);
        $items = $query->latest('id')->offset(($page-1)*24)->limit(25)->get(['id','original_name','mime']);
        return response()->json(['items'=>$items->take(24)->map(fn($item)=>['id'=>$item->id,'name'=>$item->original_name,'url'=>route('editor-media.show',$item)])->values(),'has_more'=>$items->count()>24 && $page<100])->header('Cache-Control','private, no-store');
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
                'name' => $name, 'access_token' => $data['password'], 'verified_at' => now(), 'connected_by' => $request->user()->id, 'token_expires_at' => null,
            ]);
        } catch (Throwable $error) {
            return to_route('admin.social-media.connect')->withErrors(['connection' => SocialPageConnectionFailure::safeMessage($error, 'Page verification failed. Check the Page ID, token and provider permissions.')]);
        }
        return to_route('admin.social-media.index')->with('status', 'Page connection verified.');
    }

    public function disconnect(Request $request, SocialPublishingPage $page): RedirectResponse
    {
        $this->confirmed($request);
        DB::transaction(function () use ($page): void {
            $locked = SocialPublishingPage::lockForUpdate()->findOrFail($page->id);
            abort_unless($locked->manageableBy(auth()->id()),404);
            $locked->update(['access_token' => null, 'verified_at' => null, 'token_expires_at' => null]);
        });
        return to_route('admin.social-media.index')->with('status', 'Page disconnected. Publication history retained.');
    }

    public function store(Request $request, SocialPostPhotos $photos, SocialPostVideo $video): RedirectResponse
    {
        if (!$request->has('page_ids') && $request->has('page_id')) $request->merge(['page_ids'=>[$request->input('page_id')]]);
        $data = $request->validate([
            'page_ids'=>['required','array','min:1','max:10'], 'page_ids.*'=>['required','integer','distinct','exists:social_publishing_pages,id'],
            'body'=>['required','string','max:3000'],
            'photos'=>['nullable','array','max:4'], 'photos.*'=>['required','image','mimetypes:image/jpeg,image/png','max:5120'],
            'media_ids'=>['nullable','array','max:4'], 'media_ids.*'=>['required','integer','distinct'],
            'featured_refs'=>['nullable','array','max:4'], 'featured_refs.*'=>['required','string','distinct','regex:'.SocialFeaturedPhoto::REF_PATTERN],
            'video'=>['nullable','file','mimetypes:video/mp4','max:20480'], 'video_media_id'=>['nullable','integer','min:1'],
        ]);
        $pages = SocialPublishingPage::whereIn('id',$data['page_ids'])->get();
        abort_unless($pages->every(fn ($page)=>$page->manageableBy($request->user()->id)),404);
        abort_unless($pages->every(fn ($page)=>$page->connected()),422,'Connect all selected Pages first.');
        if ($pages->contains(fn ($page)=>$page->provider==='linkedin-member')) {
            $photoCount=count($request->file('photos',[]) ?? [])+count($data['media_ids'] ?? [])+count($data['featured_refs'] ?? []);
            if (($request->hasFile('video') || !empty($data['video_media_id'])) && (!config('social-publishing.linkedin_member_video_enabled') || !config('social-publishing.scheduler_enabled'))) {
                throw ValidationException::withMessages(['body'=>'LinkedIn personal profiles do not support video yet. Remove the video or select Pages only.']);
            }
            if ($photoCount && !config('social-publishing.linkedin_member_images_enabled')) {
                throw ValidationException::withMessages(['body'=>'LinkedIn personal profiles currently support text and links only. Remove attachments or select Pages only.']);
            }
            if ($photoCount>1) {
                throw ValidationException::withMessages(['body'=>'LinkedIn personal profiles support one photo per post. Remove extra photos or select Pages only.']);
            }
        }
        if (($request->hasFile('video') || !empty($data['video_media_id'])) && ($request->hasFile('photos') || !empty($data['media_ids']) || !empty($data['featured_refs']))) {
            throw ValidationException::withMessages(['video'=>'Choose photos or one video, not both.']);
        }
        $files = []; $clip = null;
        try {
            $files = $photos->snapshot($request->file('photos',[]),$data['media_ids'] ?? [],$request->user(),$data['featured_refs'] ?? []);
            $clip = $video->snapshot($request->file('video'),isset($data['video_media_id']) ? (int)$data['video_media_id'] : null,$request->user());
            $posts = DB::transaction(function () use ($pages,$data,$files,$clip,$request): array {
                $result = [];
                $batch = $pages->count()>1 ? (string)Str::ulid() : null;
                foreach ($pages as $page) {
                    $result[] = SocialPublishingPost::create(['public_id'=>(string)Str::ulid(),'batch_id'=>$batch,'social_publishing_page_id'=>$page->id,'body'=>$data['body'],'photos'=>$files ?: null,'video'=>$clip,'created_by'=>$request->user()->id,'status'=>'draft']);
                }
                return $result;
            },3);
        } catch (Throwable $e) { $photos->discard($files); $video->discard($clip); throw $e; }
        return count($posts) === 1
            ? to_route('admin.social-media.posts.review',$posts[0])->with('status','Draft saved. Nothing has been published.')
            : to_route('admin.social-media.index',['status'=>'draft'])->with('status',count($posts).' Page drafts saved. Review all destinations together or individually.');
    }

    public function batchReview(Request $request, string $batch): View
    {
        $posts=SocialPublishingPost::with('page')->where('batch_id',$batch)->where('status','draft')->orderBy('id')->get();
        abort_if($posts->isEmpty() || !$posts->every(fn ($post)=>$post->page->manageableBy($request->user()->id)),404);
        return view('workspace.admin.social-media.batch-review',compact('posts','batch'));
    }

    public function batchConfirm(Request $request, string $batch): RedirectResponse
    {
        $this->confirmed($request);
        abort_unless(config('social-publishing.enabled') && config('social-publishing.scheduler_enabled'),403,'Enable publishing and its scheduler first.');
        $data=$request->validate([
            'confirm'=>['accepted'],'revisions'=>['required','array','min:1','max:10'],
            'revisions.*'=>['required','string','size:64'],'scheduled_at'=>['nullable','date_format:Y-m-d\TH:i'],
        ]);
        $when=now();
        if (!empty($data['scheduled_at'])) {
            $when=Carbon::createFromFormat('Y-m-d\TH:i',$data['scheduled_at'],config('social-publishing.timezone'))->timezone(config('app.timezone'));
            if ($when->lte(now()) || $when->gt(now()->addDays(90))) return back()->withErrors(['scheduled_at'=>'Choose a future time within 90 days.']);
        }
        DB::transaction(function () use ($batch,$data,$request,$when): void {
            $posts=SocialPublishingPost::where('batch_id',$batch)->where('status','draft')->orderBy('id')->lockForUpdate()->get();
            abort_unless($posts->isNotEmpty() && $posts->count()===count($data['revisions']),409,'The draft selection changed. Review again.');
            $pages=SocialPublishingPage::whereIn('id',$posts->pluck('social_publishing_page_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($posts as $post) {
                abort_unless(isset($data['revisions'][$post->public_id])
                    && hash_equals($post->revision(),$data['revisions'][$post->public_id])
                    && $pages->get($post->social_publishing_page_id)?->publishable()
                    && $pages->get($post->social_publishing_page_id)?->manageableBy($request->user()->id),409,'Draft changed or a Page disconnected. Review again.');
            }
            foreach ($posts as $post) {
                $post->update(['status'=>'scheduled','scheduled_at'=>$when,'published_by'=>$request->user()->id]);
            }
        },3);
        return to_route('admin.social-media.index',['status'=>'scheduled'])->with('status',empty($data['scheduled_at'])
            ? 'Approved Pages queued for immediate scheduler processing.' : 'Approved Pages scheduled. Nothing has been published yet.');
    }

    public function photo(SocialPublishingPost $post, int $photo, SocialPostPhotos $photos): Response
    {
        abort_unless($post->page->manageableBy(auth()->id()),404);
        $file = ($post->photos ?? [])[$photo] ?? null;
        abort_unless($file,404);
        return response($photos->bytes($file),200,['Content-Type'=>$file['mime'],'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function video(Request $request, SocialPublishingPost $post, SocialPostVideo $video): Response
    {
        abort_unless($post->page->manageableBy(auth()->id()),404);
        abort_unless($post->video,404);
        return ManagedFiles::response($request,$video->path($post->video),['Content-Type'=>'video/mp4','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'],true);
    }

    public function review(SocialPublishingPost $post): View
    {
        abort_unless($post->page->manageableBy(auth()->id()),404);
        return view('workspace.admin.social-media.review', ['post' => $post->load('page')]);
    }

    public function update(Request $request, SocialPublishingPost $post): RedirectResponse
    {
        abort_unless($post->page->manageableBy(auth()->id()),404);
        $data = $request->validate(['body' => ['required', 'string', 'max:3000']]);
        abort_unless(SocialPublishingPost::whereKey($post->id)->where('status', 'draft')->update(['body' => $data['body']]) === 1, 409);
        return to_route('admin.social-media.posts.review', $post)->with('status', 'Draft updated.');
    }

    public function publish(Request $request, SocialPublishingPost $post, SocialPostDelivery $delivery): RedirectResponse
    {
        abort_unless($post->page->manageableBy(auth()->id()),404);
        $this->confirmed($request);
        abort_unless(config('social-publishing.enabled'),403,'Live publishing is disabled.');
        $data = $request->validate(['confirm'=>['accepted'],'revision'=>['required','string','size:64'],'scheduled_at'=>['nullable','date_format:Y-m-d\TH:i']]);
        if (!empty($data['scheduled_at'])) {
            abort_unless(config('social-publishing.scheduler_enabled'),403,'Scheduled publishing is disabled.');
            $when = Carbon::createFromFormat('Y-m-d\TH:i',$data['scheduled_at'],config('social-publishing.timezone'))->timezone(config('app.timezone'));
            if ($when->lte(now()) || $when->gt(now()->addDays(90))) return back()->withErrors(['scheduled_at'=>'Choose a future time within 90 days.']);
            DB::transaction(function () use ($post,$request,$data,$when): void {
                $locked = SocialPublishingPost::lockForUpdate()->findOrFail($post->id);
                abort_unless($locked->status==='draft' && hash_equals($locked->revision(),$data['revision']) && $locked->page->publishable() && $locked->page->manageableBy($request->user()->id),409);
                $locked->update(['status'=>'scheduled','scheduled_at'=>$when,'published_by'=>$request->user()->id]);
            },3);
            return to_route('admin.social-media.posts.review',$post)->with('status','Post scheduled. Nothing has been published yet.');
        }
        $status = $delivery->deliver($post,$request->user(),$data['revision']);
        $redirect=to_route('admin.social-media.posts.review',$post);
        if (in_array($status,['rejected','uncertain'],true)) {
            return $redirect->withErrors(['publication'=>$delivery->failureGuidance()??'Publication not confirmed. Check the Page before creating another post.']);
        }
        return $redirect->with('status',match($status) {'published'=>'Page post published.','processing'=>'Video uploaded. Waiting for provider processing.',default=>'Publication not confirmed. Check the Page before creating another post.'});
    }

    public function destroyDraft(Request $request, SocialPublishingPost $post): RedirectResponse
    {
        abort_unless($post->page->manageableBy(auth()->id()),404);
        $this->confirmed($request);
        $data=$request->validate(['confirm'=>['accepted'],'revision'=>['required','string','size:64']]);
        DB::transaction(function () use ($post,$data): void {
            $locked=SocialPublishingPost::lockForUpdate()->findOrFail($post->id);
            abort_unless($locked->status==='draft' && hash_equals($locked->revision(),$data['revision']),409);
            // Snapshots can be shared by other destinations and duplicated drafts.
            // Retain them privately rather than deleting shared content.
            $locked->delete();
        },3);
        return to_route('admin.social-media.index',['status'=>'draft'])->with('status','Draft deleted. No public post was removed.');
    }

    public function duplicateDraft(Request $request, SocialPublishingPost $post): RedirectResponse
    {
        abort_unless($post->page->manageableBy(auth()->id()),404);
        $this->confirmed($request);
        $copy=DB::transaction(function () use ($post,$request): SocialPublishingPost {
            $locked=SocialPublishingPost::lockForUpdate()->findOrFail($post->id);
            abort_unless(in_array($locked->status,['draft','published','cancelled'],true),409,'Review the original publication outcome first.');
            $page=SocialPublishingPage::lockForUpdate()->findOrFail($locked->social_publishing_page_id);
            abort_unless($page->connected(),409,'Reconnect the destination Page first.');
            return SocialPublishingPost::create([
                'public_id'=>(string)Str::ulid(),'social_publishing_page_id'=>$page->id,
                'body'=>$locked->body,'photos'=>$locked->photos,'video'=>$locked->video,
                'created_by'=>$request->user()->id,'status'=>'draft',
            ]);
        },3);
        return to_route('admin.social-media.posts.review',$copy)->with('status','Copied to a new draft. Nothing has been published.');
    }

    public function reschedule(Request $request, SocialPublishingPost $post): RedirectResponse
    {
        abort_unless($post->page->manageableBy(auth()->id()),404);
        $this->confirmed($request);
        abort_unless(config('social-publishing.enabled') && config('social-publishing.scheduler_enabled'),403);
        $data=$request->validate(['confirm'=>['accepted'],'revision'=>['required','string','size:64'],'scheduled_at'=>['required','date_format:Y-m-d\TH:i'],'previous_schedule'=>['required','integer']]);
        $when=Carbon::createFromFormat('Y-m-d\TH:i',$data['scheduled_at'],config('social-publishing.timezone'))->timezone(config('app.timezone'));
        if ($when->lte(now()) || $when->gt(now()->addDays(90))) return back()->withErrors(['scheduled_at'=>'Choose a future time within 90 days.']);
        DB::transaction(function () use ($post,$request,$data,$when): void {
            $locked=SocialPublishingPost::lockForUpdate()->findOrFail($post->id);
            abort_unless($locked->status==='scheduled' && $locked->scheduled_at?->isFuture()
                && $locked->scheduled_at->timestamp===(int)$data['previous_schedule']
                && hash_equals($locked->revision(),$data['revision']),409,'Schedule changed or already processing.');
            $page=SocialPublishingPage::lockForUpdate()->findOrFail($locked->social_publishing_page_id);
            abort_unless($page->connected(),409,'Reconnect the destination Page first.');
            abort_unless($page->publishable() && $page->manageableBy($request->user()->id),409);
            $locked->update(['scheduled_at'=>$when,'published_by'=>$request->user()->id]);
        },3);
        return to_route('admin.social-media.posts.review',$post)->with('status','Publication rescheduled. Nothing has been published yet.');
    }

    public function checkVideo(Request $request, SocialPublishingPost $post, SocialPostDelivery $delivery): RedirectResponse
    {
        abort_unless($post->page->manageableBy(auth()->id()),404);
        $this->confirmed($request);
        abort_unless(config('social-publishing.enabled'),403);
        abort_unless($post->video && in_array($post->status,['processing','uncertain'],true),409);
        $status=$post->status==='processing' ? $delivery->resumeVideo($post) : $delivery->checkFacebookVideo($post);
        return to_route('admin.social-media.posts.review',$post)->with('status',match($status) {
            'published'=>'Video publication confirmed.',
            'processing'=>'Provider is still processing the video.',
            'rejected'=>'Video processing stopped. Review the details before creating another draft.',
            default=>'Publication is not yet confirmed. No duplicate post was submitted.',
        });
    }

    public function cancel(Request $request, SocialPublishingPost $post): RedirectResponse
    {
        abort_unless($post->page->manageableBy(auth()->id()),404);
        $this->confirmed($request);
        abort_unless(SocialPublishingPost::whereKey($post->id)->whereIn('status',['scheduled','processing'])->update(['status'=>'cancelled'])===1,409);
        return to_route('admin.social-media.posts.review',$post)->with('status','Scheduled post cancelled.');
    }
}
