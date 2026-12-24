<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\AppearanceRevision;
use App\Models\Course;
use App\Support\Appearance;
use App\Support\FooterColumns;
use App\Support\ApprovalAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminAppearanceController extends Controller
{
    public function index(): View
    {
        $sections = collect(array_keys(Appearance::SECTIONS))
            ->map(fn ($section) => [
                'key' => $section,
                'approved' => AppearanceRevision::approved()->where('section', $section)->exists(),
                'pending' => $section !== 'footer' && AppearanceRevision::where('section', $section)
                    ->where('status', 'pending_review')->exists(),
            ]);

        return view('workspace.admin.appearance-index', [
            'role' => 'admin', 'sections' => $sections,
        ]);
    }

    public function edit(string $section): View
    {
        Appearance::fields($section);

        $revision = AppearanceRevision::query()->where('section', $section)
            ->where('status', 'draft')->orderByDesc('id')->first();

        $pendingRevision = AppearanceRevision::query()->where('section', $section)
            ->where('status', 'pending_review')->latest('id')->first();

        $footerSource = null;
        if ($section === 'footer') {
            $footerSource = AppearanceRevision::where('section', 'footer')
                ->whereIn('status', ['draft', 'pending_review', 'approved'])->latest('id')->first();
            $revision = $footerSource && $footerSource->status !== 'approved' ? $footerSource : null;
            // Legacy pending footer changes remain editable, without publishing on GET.
            $pendingRevision = null;
        }

        return view($section === 'home' ? 'workspace.admin.home-studio-settings' : 'workspace.admin.appearance-form', [
            'approvedVersion' => $section === 'home' ? (AppearanceRevision::approved()->where('section','home')->max('id') ?? 0) : 0,
            'pendingRevision' => $pendingRevision,
            'footerColumns' => $section==='footer'
                ? ($footerSource?->settings['footer_columns'] ?? FooterColumns::approved() ?? FooterColumns::defaults()) : null,
            'footerVersion' => $section==='footer' ? ($footerSource?->id ?? 0) : 0,
            'role' => 'admin', 'section' => $section, 'revision' => $revision,
            'settings' => array_replace(Appearance::approved($section), $revision?->settings ?? []),
            'fields' => Appearance::fields($section),
        ]);
    }

    public function activateHomeLayout(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'home_layout' => ['required', 'in:classic,sunrise'],
        ]);

        DB::transaction(function () use ($request, $data): void {
            $activation = AppearanceRevision::create([
                'section' => 'home_layout',
                'settings' => ['home_layout' => $data['home_layout']],
                'status' => 'approved',
                'created_by' => $request->user()->id,
                'review_note' => 'Direct administrator homepage layout activation.',
            ]);

            AppearanceRevision::query()->approved()
                ->where('section', 'home_layout')
                ->where('id', '<', $activation->id)
                ->update(['status' => 'superseded']);

            ApprovalAudit::record(
                'appearance',
                $activation->id,
                $request->user(),
                'activate',
                null,
                'approved',
                'Homepage layout activated: '.$data['home_layout']
            );
        });

        return redirect()->route('admin.appearance.edit', 'home')
            ->with('status', ucfirst($data['home_layout']).' homepage is now active.');
    }

    public function store(Request $request, string $section): RedirectResponse
    {
        $data = $request->validate(Appearance::rules($section));
        if ($section === 'home' && !array_key_exists('home_layout', $data)) {
            $data['home_layout'] = Appearance::value('home', 'home_layout');
        }
        foreach (Appearance::fields($section) as $field => $kind) {
            if (str_starts_with($kind, 'text:')) {
                $data[$field] = (string) ($data[$field] ?? '');
            }
        }

        if ($section === 'footer') {
            return $this->saveFooter($request, $data);
        }

        DB::transaction(function () use ($section, $data, $request): void {
            if (AppearanceRevision::query()->where('section', $section)
                ->where('status', 'pending_review')->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'appearance' => 'A revision for this section is awaiting independent review. Your new draft was not saved.',
                ])->redirectTo(route('admin.appearance.edit', $section));
            }

            if ($section === 'home') {
                $source = AppearanceRevision::where('section','home')->where('status','draft')->latest('id')->lockForUpdate()->first()
                    ?? AppearanceRevision::approved()->where('section','home')->latest('id')->lockForUpdate()->first();
                if ((string)$request->input('home_settings_version') !== (string)($source?->id ?? 0)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['appearance'=>'Home appearance changed. Reload the page to save the current version.']);
                }
                $data['campaign_playlist'] = $source?->settings['campaign_playlist'] ?? '[]';
                $data['home_layout'] = $data['home_layout']
                    ?? $source?->settings['home_layout']
                    ?? Appearance::value('home', 'home_layout');

            }


            AppearanceRevision::create([
                'section' => $section,
                'settings' => $data,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
        });

        return redirect()->route('admin.appearance.edit', $section)
            ->with('status', 'Appearance draft saved; public pages are unchanged.');
    }

    private function saveFooter(Request $request, array $data): RedirectResponse
    {
        $action = $request->validate([
            'footer_action' => ['sometimes', 'required', 'in:save,publish'],
        ])['footer_action'] ?? 'save';
        $publish = $action === 'publish';
        if ($request->has('footer_columns') || $publish) {
            $data['footer_columns'] = FooterColumns::validate($request->input('footer_columns'));
            $request->validate(['footer_settings_version' => ['required', 'integer', 'min:0']]);
        }

        DB::transaction(function () use ($request, $data, $publish): void {
            $source = AppearanceRevision::where('section', 'footer')
                ->whereIn('status', ['draft', 'pending_review', 'approved'])
                ->latest('id')->lockForUpdate()->first();
            if (isset($data['footer_columns']) && (string)$request->input('footer_settings_version') !== (string)($source?->id ?? 0)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'appearance' => 'Footer changed. Reload the page before saving.',
                ]);
            }
            // Keep old note-only clients compatible without clearing configured links.
            if (!isset($data['footer_columns'])) {
                $existing = $source?->settings['footer_columns'] ?? FooterColumns::approved();
                if ($existing !== null) $data['footer_columns'] = FooterColumns::validate($existing);
            }

            $revision = AppearanceRevision::create([
                'section' => 'footer',
                'settings' => $data,
                'status' => $publish ? 'approved' : 'draft',
                'created_by' => $request->user()->id,
                'reviewed_by' => $publish ? $request->user()->id : null,
                'reviewed_at' => $publish ? now() : null,
                'review_note' => $publish ? 'Direct administrator footer publication.' : null,
            ]);

            // Retain history, including old pending revisions, without requiring a reviewer.
            AppearanceRevision::where('section', 'footer')->where('id', '<', $revision->id)
                ->whereIn('status', $publish ? ['draft', 'pending_review', 'approved'] : ['draft', 'pending_review'])
                ->update(['status' => 'superseded']);

            ApprovalAudit::record('appearance', $revision->id, $request->user(),
                $publish ? 'activate' : 'save', null, $revision->status,
                $publish ? 'Footer published by administrator.' : 'Footer draft saved.');
        }, 3);

        return redirect()->route('admin.appearance.edit', 'footer')
            ->with('status', $publish ? 'Footer is now live.' : 'Footer saved. Click Go Live to publish your changes.');
    }

    public function submit(Request $request, AppearanceRevision $revision): RedirectResponse
    {
        DB::transaction(function () use ($request, $revision): void {
            $locked = AppearanceRevision::query()->whereKey($revision->id)
                ->lockForUpdate()->firstOrFail();
            abort_if($locked->section === 'footer', 409, 'Use Go Live in Footer Appearance.');
            abort_unless($locked->status === 'draft', 409);
            abort_if(AppearanceRevision::where('section', $locked->section)
                ->where('status', 'pending_review')->exists(), 409);

            $locked->update(['status' => 'pending_review', 'submitted_at' => now()]);
            ApprovalAudit::record('appearance', $locked->id, $request->user(),
                'submitted', 'draft', 'pending_review');
        });

        return redirect()->route('admin.appearance.index')
            ->with('status', 'Appearance changes submitted for independent review.');
    }
}
