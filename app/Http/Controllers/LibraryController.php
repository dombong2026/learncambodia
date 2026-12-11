<?php

namespace App\Http\Controllers;

use App\Models\LibraryItem;
use App\Models\LibraryAudioTrack;
use App\Models\LibraryLoan;
use App\Support\LibraryFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class LibraryController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', Rule::in(array_keys(LibraryItem::KINDS))],
            'access' => ['nullable', Rule::in(array_keys(LibraryItem::ACCESS))],
            'sort' => ['nullable', Rule::in(['latest', 'title'])],
            'topic' => ['nullable', 'string', 'max:100'],
            'format' => ['nullable', Rule::in(array_values(LibraryItem::FORMATS))],
        ]);
        $search = trim($filters['q'] ?? '');
        $topic = trim($filters['topic'] ?? '');
        $topics = LibraryItem::published()->whereNotNull('topic')->where('topic', '!=', '')
            ->distinct()->orderBy('topic')->limit(100)->pluck('topic');
        if ($topic !== '' && !$topics->contains($topic)) $topics->push($topic);
        $filters['topic'] = $topic;
        $mime = array_search($filters['format'] ?? '', LibraryItem::FORMATS, true);
        $items = LibraryItem::published()->matching($search)->with('file')
            ->withCount(['loans as active_loans_count' => fn ($loans) => $loans->active()])
            ->when($filters['kind'] ?? null, fn ($items, $kind) => $items->where('kind', $kind))
            ->when($filters['access'] ?? null, fn ($items, $access) => $items->where('access', $access))
            ->when($topic !== '', fn ($items) => $items->where('topic', $topic))
            ->when($mime !== false, fn ($items) => $items->whereHas('file', fn ($files) => $files->where('mime', $mime)))
            ->when(($filters['sort'] ?? '') === 'title', fn ($items) => $items->orderBy('title'))
            ->latest('id')->paginate(12)->withQueryString()->fragment('collection');

        if ($items->currentPage() > $items->lastPage()) {
            return redirect()->to($items->url($items->lastPage()));
        }

        return view('learning.library-catalog', compact('items', 'search', 'filters', 'topics'));
    }

    public function show(Request $request, LibraryItem $item): View
    {
        $this->published($item);
        $student = LibraryItem::isStudent($request->user());
        $loan = $this->currentLoan($request, $item);
        $canAccess = $item->hasAccess($request->user(), $loan);
        $item->load('audioTracks');
        $saved = $student && $item->savedBy()->whereKey($request->user()->id)->exists();
        $available = $item->access === 'loan' ? max(0, $item->copies - $item->loans()->active()->count()) : null;

        return view('learning.library-item', compact('item', 'student', 'loan', 'canAccess', 'saved', 'available'));
    }

    public function reader(Request $request, LibraryItem $item): Response
    {
        abort_unless($this->published($item)->readable(), 404);
        $loan = $this->currentLoan($request, $item);
        abort_unless($item->hasAccess($request->user(), $loan), 403);

        // Browser-only state: authorized viewer and immutable file version, no account ID in the key.
        $readingKey = $item->format() === 'PDF' ? hash_hmac('sha256',
            'library-ui42:'.($request->user()?->id ?? 'guest').':'.$item->public_id.':'.$item->file_id,
            (string) config('app.key')) : null;
        $initialPage = filter_var($request->query('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]) ?: null;

        return response()->view('learning.library-reader', [
            'item' => $item,
            'source' => route('library.content', $item),
            'back' => route('library.show', [$item, 'lang' => app()->getLocale()]),
            'readingKey' => $readingKey,
            'initialPage' => $initialPage,
            'download' => $item->canDownload() ? route('library.download', $item) : null,
            'accessUntil' => $loan?->due_at->toIso8601String(),
            'tracks' => $item->audioTracks()->get(),
            'trackRoute' => 'library.audio',
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function content(Request $request, LibraryItem $item): Response
    {
        abort_unless($this->published($item)->readable(), 404);
        abort_unless($item->hasAccess($request->user(), $this->currentLoan($request, $item)), 403);

        return LibraryFiles::response($request, $item->file, inline: true);
    }

    public function audio(Request $request, LibraryItem $item, int $track): Response
    {
        abort_unless($this->published($item)->format() === 'PDF', 404);
        abort_unless($item->hasAccess($request->user(), $this->currentLoan($request, $item)), 403);
        $media = $item->audioTracks()->with('media')->findOrFail($track)->media;
        abort_unless($media->context === 'student-library' && in_array($media->mime, LibraryAudioTrack::MIMES, true), 404);

        return LibraryFiles::response($request, $media, inline: true);
    }

    public function download(Request $request, LibraryItem $item): Response
    {
        abort_unless($this->published($item)->canDownload()
            && $item->hasAccess($request->user(), $this->currentLoan($request, $item)), 403);

        return LibraryFiles::response($request, $item->file);
    }

    public function cover(Request $request, LibraryItem $item): Response
    {
        abort_unless($this->published($item)->cover, 404);

        return LibraryFiles::response($request, $item->cover, inline: true);
    }

    private function published(LibraryItem $item): LibraryItem
    {
        abort_unless($item->status === 'published', 404);

        return $item;
    }

    private function currentLoan(Request $request, LibraryItem $item): ?LibraryLoan
    {
        if ($item->access !== 'loan' || !LibraryItem::isStudent($request->user())) {
            return null;
        }

        return $item->loans()->active()->where('user_id', $request->user()->id)->first();
    }
}
