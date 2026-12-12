<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Support\McpOAuthSocialScheduleAuthorization;
use App\Support\McpOAuthSocialScheduleWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class AdminMcpSocialScheduleApprovalController extends Controller
{
    private const SESSION_KEY = 'mcp_social_schedule_review';

    public function show(Request $request): Response
    {
        $this->actor($request);
        $request->session()->forget(self::SESSION_KEY);
        return $this->page();
    }

    public function review(Request $request): Response
    {
        $actor = $this->actor($request);
        $request->session()->forget(self::SESSION_KEY);
        $code = $this->code($request);
        try {
            $result = McpOAuthSocialScheduleWriter::review($actor, $code, false);
        } catch (HttpExceptionInterface $error) {
            return $this->page(['error' => 'Preview unavailable or changed. Request a new preview.'], $error->getStatusCode());
        }
        $request->session()->put(self::SESSION_KEY, ['hash' => hash('sha256', $code), 'actor' => (string) $actor->id,
            'expires' => now()->timestamp + 900]);
        return $this->page(['preview' => $code, 'posts' => $result['posts']]);
    }

    public function approve(Request $request): Response
    {
        $actor = $this->actor($request);
        $code = $this->code($request);
        $review = $request->session()->pull(self::SESSION_KEY);
        abort_unless(is_array($review) && ($review['actor'] ?? null) === (string) $actor->id
            && ($review['expires'] ?? 0) > now()->timestamp
            && hash_equals($review['hash'], hash('sha256', $code))
            && $request->input('confirm') === 'yes', 403);
        try {
            $result = McpOAuthSocialScheduleWriter::review($actor, $code, true);
        } catch (HttpExceptionInterface $error) {
            return $this->page(['error' => 'Preview unavailable or changed. Request a new preview.'], $error->getStatusCode());
        }
        return $this->page(['posts' => $result['posts'], 'approval' => $result['approval_code']]);
    }

    private function actor(Request $request): \App\Models\User
    {
        $actor = $request->user('web');
        $confirmed = (int) $request->session()->get('auth.password_confirmed_at', 0);
        abort_unless($actor instanceof \App\Models\User && McpOAuthSocialScheduleAuthorization::eligible($actor)
            && $confirmed > 0 && time() - $confirmed < (int) config('auth.password_timeout', 10800), 403);
        return $actor;
    }

    private function code(Request $request): string
    {
        $code = $request->input('preview_code');
        abort_unless(is_string($code) && strlen($code) > 0 && strlen($code) <= 20000, 422);
        return trim($code);
    }

    private function page(array $data = [], int $status = 200): Response
    {
        return response()->view('workspace.admin.social-media.mcp-schedule-approval', $data, $status, [
            'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'DENY', 'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; media-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
        ]);
    }
}
