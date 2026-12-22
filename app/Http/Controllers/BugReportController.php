<?php

namespace App\Http\Controllers;

use App\Models\BugReport;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BugReportController extends Controller
{
    public function form(): Response
    {
        return response()->view('bugs.form')->header('Cache-Control', 'private, no-store');
    }

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(url()->query(route('bugs.form'), $request->query()), 301);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'category' => ['required', Rule::in(BugReport::CATEGORIES)],
            'description' => ['required', 'string', 'min:10', 'max:4000'],
            'page_url' => ['nullable', 'url:http,https', 'max:2048'],
            'website' => ['prohibited'],
        ]);

        $report = new BugReport();
        $report->category = $input['category'];
        $report->description = $input['description'];
        $report->reference = (string) Str::ulid();
        $report->user_id = $request->user()?->id;
        $report->email = $request->user()?->email;
        if (!empty($input['page_url'])) {
            // Keep the page path only. Query strings can contain private data.
            $report->page_url = parse_url($input['page_url'], PHP_URL_PATH) ?: '/';
        }
        $report->save();

        return redirect()->route('bugs.form', ['lang' => app()->getLocale()])->with('bug_reference', $report->reference);
    }

    public function mine(Request $request): View
    {
        return view('bugs.list', [
            'manage' => false,
            'reports' => BugReport::where('user_id', $request->user()->id)
                ->latest('id')->paginate(15)->withQueryString(),
        ]);
    }

    public function index(): View
    {
        return view('bugs.list', [
            'manage' => true,
            'admins' => User::where('role', 'admin')->orderBy('name')->pluck('name', 'id'),
            'reports' => BugReport::latest('id')->paginate(15)->withQueryString(),
        ]);
    }

    public function update(Request $request, BugReport $report): RedirectResponse
    {
        $data = $request->validate([
            'priority' => ['required', Rule::in(BugReport::PRIORITIES)],
            'status' => ['required', Rule::in(BugReport::STATUSES)],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'admin')],
            'resolution_notes' => ['nullable', 'string', 'max:4000'],
        ]);
        $report->forceFill($data)->save();

        return back()->with('status', __('bugs.updated'));
    }
}
