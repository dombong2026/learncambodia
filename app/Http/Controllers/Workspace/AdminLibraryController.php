<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\EditorMedia;
use App\Models\LibraryItem;
use App\Models\LibraryAudioTrack;
use App\Models\LibraryLoan;
use App\Support\LibraryFiles;
use App\Support\ManagedFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class AdminLibraryController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(LibraryItem::STATUSES))],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? '';
        $items = LibraryItem::matching($search)->with('file')
            ->withCount(['loans as active_loans_count' => fn ($loans) => $loans->active()])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(20)->withQueryString();

        return view('workspace.admin.library.index', compact('items', 'search', 'status'));
    }

    public function create(): View
    {
        return view('workspace.admin.library.form', ['item' => new LibraryItem]);
    }

    public function edit(LibraryItem $item): View
    {
        return view('workspace.admin.library.form', ['item' => $item->load('file', 'audioTracks.media')]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new LibraryItem);
    }

    public function update(Request $request, LibraryItem $item): RedirectResponse
    {
        return $this->save($request, $item);
    }

    public function loans(): View
    {
        $loans = LibraryLoan::with(['item', 'user:id,name'])
            ->orderByRaw('CASE WHEN returned_at IS NULL AND due_at > ? THEN 0 ELSE 1 END', [now()])
            ->latest('id')->paginate(25)->withQueryString();

        return view('workspace.admin.library.loans', compact('loans'));
    }

    public function reader(LibraryItem $item): View
    {
        abort_unless($item->readable(), 404);

        return view('learning.library-reader', [
            'item' => $item,
            'source' => route('admin.library.file', [$item, 'inline' => 1]),
            'back' => route('admin.library.edit', $item),
            'download' => route('admin.library.file', $item),
            'tracks' => $item->audioTracks()->get(),
            'trackRoute' => 'admin.library.audio',
        ]);
    }

    public function file(Request $request, LibraryItem $item): Response
    {
        $inline = $request->boolean('inline');
        abort_if($inline && !$item->readable(), 404);

        return LibraryFiles::response($request, $item->file, inline: $inline);
    }

    public function audio(LibraryItem $item, int $track, Request $request): Response
    {
        abort_unless($item->format() === 'PDF', 404);
        $media = $item->audioTracks()->with('media')->findOrFail($track)->media;
        abort_unless($media->context === 'student-library' && in_array($media->mime, LibraryAudioTrack::MIMES, true), 404);

        return LibraryFiles::response($request, $media, inline: true);
    }

    public function storeAudio(Request $request, LibraryItem $item): RedirectResponse
    {
        abort_unless($item->format() === 'PDF', 404);
        $data = $request->validate([
            'lesson' => ['required', 'integer', 'between:1,999'],
            'position' => ['required', 'integer', 'between:1,999'],
            'title' => ['required', 'string', 'max:180'],
            'audio' => ['required', 'file', 'max:40960', 'mimetypes:'.implode(',', LibraryAudioTrack::MIMES)],
        ]);
        $upload = $request->file('audio');
        $mime = $upload->getMimeType();
        $path = ManagedFiles::store($upload, 'editor-media/student-library/audio');
        abort_unless($path, 503);
        try {
            DB::transaction(function () use ($item, $request, $data, $upload, $mime, $path): void {
                $entry = LibraryItem::query()->lockForUpdate()->findOrFail($item->id);
                abort_unless($entry->format() === 'PDF', 404);
                if ($entry->audioTracks()->count() >= 1000 || $entry->audioTracks()->where('lesson', $data['lesson'])->where('position', $data['position'])->exists()) {
                    throw ValidationException::withMessages(['position' => 'Choose a unique track number within the lesson. Maximum 1000 tracks per item.']);
                }
                $media = EditorMedia::create([
                    'uploaded_by' => $request->user()->id, 'context' => 'student-library',
                    'path' => $path, 'mime' => $mime, 'size' => $upload->getSize(),
                    'original_name' => $data['title'],
                ]);
                $entry->audioTracks()->create(collect($data)->only(['lesson', 'position', 'title'])->all() + ['media_id' => $media->id]);
            }, 3);
        } catch (Throwable $error) {
            try { ManagedFiles::disk()->delete($path); } catch (Throwable $cleanup) { report($cleanup); }
            throw $error;
        }
        return redirect()->route('admin.library.edit', $item)->with('status', 'Audio track added.');
    }

    public function removeAudio(LibraryItem $item, int $track): RedirectResponse
    {
        DB::transaction(function () use ($item, $track): void {
            $entry = LibraryItem::query()->lockForUpdate()->findOrFail($item->id);
            $entry->audioTracks()->findOrFail($track)->delete();
            // Retain the private media record/file; unlinking revokes the track endpoint.
        });
        return redirect()->route('admin.library.edit', $item)->with('status', 'Audio track removed.');
    }

    private function save(Request $request, LibraryItem $item): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'author' => ['nullable', 'string', 'max:150'],
            'topic' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'language' => ['nullable', 'string', 'max:100'],
            'page_count' => ['nullable', 'integer', 'between:1,10000'],
            'reader_sections' => ['nullable', 'string', 'max:12000'],
            'kind' => ['required', Rule::in(array_keys(LibraryItem::KINDS))],
            'access' => ['required', Rule::in(array_keys(LibraryItem::ACCESS))],
            'status' => ['required', Rule::in(array_keys(LibraryItem::STATUSES))],
            'allow_download' => ['nullable', 'boolean'],
            'loan_days' => ['required_if:access,loan', 'nullable', 'integer', 'between:1,90'],
            'copies' => ['required_if:access,loan', 'nullable', 'integer', 'between:1,1000'],
            'file' => [$item->exists ? 'nullable' : 'required', 'file', 'max:40960',
                'mimetypes:'.implode(',', array_keys(LibraryItem::FORMATS))],
            'cover' => ['nullable', 'image', 'max:5120', 'mimetypes:'.implode(',', LibraryFiles::COVER_MIMES)],
            'remove_cover' => ['nullable', 'boolean'],
        ]);
        $sections = [];
        foreach (preg_split('/\R/u', $data['reader_sections'] ?? '') as $line) {
            if (trim($line) === '') continue;
            if (!preg_match('/^\s*([1-9][0-9]{0,4})\s*\|\s*(.{1,180})$/u', trim($line), $matches)
                || (int) $matches[1] > ($data['page_count'] ?? 10000) || count($sections) >= 200) {
                throw ValidationException::withMessages(['reader_sections' => 'Use one page | chapter title per line (maximum 200). Pages must be within the document.']);
            }
            $sections[] = ['page' => (int) $matches[1], 'title' => trim($matches[2])];
        }
        usort($sections, fn ($a, $b) => $a['page'] <=> $b['page']);
        $upload = $request->file('file');
        $cover = $request->file('cover');
        $download = $data['access'] !== 'loan' && $request->boolean('allow_download');
        $this->validateAccess($data, $upload?->getMimeType() ?? $item->file?->mime, $download);

        $files = [];
        try {
            if ($upload) {
                $files['file'] = LibraryFiles::store($upload, array_keys(LibraryItem::FORMATS), 'file');
            }
            if ($cover) {
                $files['cover'] = LibraryFiles::store($cover, LibraryFiles::COVER_MIMES, 'cover');
            }
            $item = DB::transaction(function () use ($request, $item, $data, $files, $download, $sections): LibraryItem {
                $entry = $item->exists
                    ? LibraryItem::query()->lockForUpdate()->findOrFail($item->id)
                    : new LibraryItem(['copies' => 1, 'loan_days' => 14]);

                $this->validateAccess($data, $files['file']['mime'] ?? $entry->file?->mime, $download);

                if ($entry->exists && ($files['file']['mime'] ?? $entry->file?->mime) !== 'application/pdf' && $entry->audioTracks()->exists()) {
                    throw ValidationException::withMessages(['file' => 'Remove audio tracks before replacing this PDF with another format.']);
                }
                $entry->public_id ??= (string) Str::ulid();
                $entry->fill([
                    ...collect($data)->only(['title', 'author', 'topic', 'description', 'kind', 'access', 'status', 'language', 'page_count'])->all(),
                    'reader_sections' => $sections,
                    'allow_download' => $download, 'copies' => $data['copies'] ?? 1, 'loan_days' => $data['loan_days'] ?? 14,
                ]);

                if ($entry->access === 'loan' && $entry->loans()->active()->count() > $entry->copies) {
                    throw ValidationException::withMessages(['copies' => 'Copy count cannot be lower than the number of active loans.']);
                }

                foreach ($files as $relation => $file) {
                    $entry->{$relation}()->associate(EditorMedia::create($file + ['uploaded_by' => $request->user()->id]));
                }

                if (!$request->hasFile('cover') && $request->boolean('remove_cover')) {
                    $entry->cover()->dissociate();
                }

                $entry->save();

                return $entry;
            }, 3);
        } catch (Throwable $error) {
            foreach ($files as $file) {
                try {
                    ManagedFiles::disk()->delete($file['path']);
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }
            throw $error;
        }

        return redirect()->route('admin.library.edit', $item)->with('status', 'Library item saved.');
    }

    private function validateAccess(array $data, ?string $mime, bool $download): void
    {
        if (in_array($mime, LibraryItem::READABLE, true)) {
            return;
        }
        if ($data['access'] === 'loan') {
            throw ValidationException::withMessages(['file' => 'Borrowable items require a PDF or TXT for the online reader.']);
        }
        if ($data['status'] === 'published' && !$download) {
            throw ValidationException::withMessages(['allow_download' => 'Enable downloads to publish this file format.']);
        }
    }
}
