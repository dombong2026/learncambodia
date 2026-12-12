<?php

// CLI-only, isolated MySQL concurrency acceptance. No HTTP/provider calls.
use App\Models\User;
use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Support\McpOAuthSocialScheduleWriter as Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

if (PHP_SAPI !== 'cli' || getenv('CI') !== 'true' || getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_DATABASE') !== 'mcp_smm6_qa' || getenv('DB_URL') !== ''
    || getenv('MCP_SMM6_CONCURRENCY') !== '1') {
    fwrite(STDERR, "Isolated CI fixture guard rejected execution.\n"); exit(1);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || DB::connection()->getDatabaseName() !== 'mcp_smm6_qa'
    || config('database.connections.mysql.url')) {
    throw new RuntimeException('Effective database isolation failed.');
}
config()->set([
    'mcp.gateway_enabled' => true, 'mcp.oauth_provider_staging_enabled' => true,
    'mcp.oauth_ready' => true, 'mcp.oauth_provider_accepted' => true,
    'mcp.oauth_social_read_rehearsal' => true, 'mcp.oauth_social_draft_rehearsal' => true,
    'mcp.oauth_social_media_rehearsal' => true, 'mcp.oauth_social_schedule_rehearsal' => true,
    'social-publishing.enabled' => true, 'social-publishing.scheduler_enabled' => true,
    'social-publishing.timezone' => 'Asia/Phnom_Penh',
]);
Http::fake();
DB::statement('SET SESSION innodb_lock_wait_timeout=10');

function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

if (($argv[1] ?? '') === 'worker') {
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $dir = $input['dir'];
    check(is_dir($dir) && str_starts_with($dir, sys_get_temp_dir().'/mcp-smm6-'), 'Worker barrier isolation failed.');
    $actor = User::findOrFail($input['actor']);
    file_put_contents($dir.'/ready-'.$input['worker'], 'ready');
    $deadline = microtime(true) + 8;
    while (!is_file($dir.'/go')) {
        check(microtime(true) < $deadline, 'Worker barrier timed out.');
        usleep(20000);
    }
    try {
        $r = Writer::execute($actor, 'fixture-token', 'schedule_social_posts', ['approval_code' => $input['approval']]);
        $result = ['http' => 200, 'receipt' => $r['receipt_id'], 'replayed' => $r['replayed']];
    } catch (HttpExceptionInterface $e) {
        $result = ['http' => $e->getStatusCode()];
    }
    Http::assertNothingSent();
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

check(SocialPublishingPost::count() === 0, 'The acceptance database must be empty.');
$actor = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
$actor->forceFill(['two_factor_secret' => encrypt('TEST-ONLY-BASE32-SECRET'), 'two_factor_confirmed_at' => now()])->save();
$page = SocialPublishingPage::create(['provider' => 'facebook', 'page_id' => '123', 'name' => 'Concurrency fixture',
    'access_token' => 'isolated-token', 'verified_at' => now(), 'connected_by' => $actor->id]);
$posts = [];
for ($i = 0; $i < 2; $i++) {
    $post = SocialPublishingPost::create(['public_id' => (string) Str::ulid(), 'social_publishing_page_id' => $page->id,
        'created_by' => $actor->id, 'body' => 'Isolated concurrency fixture '.$i, 'status' => 'draft']);
    $posts[] = ['post_id' => $post->public_id, 'expected_revision' => $post->revision(),
        'scheduled_at' => now()->addDay()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i')];
}
$first = Writer::execute($actor, 'fixture-token', 'preview_social_post_schedule', ['posts' => $posts]);
$second = Writer::execute($actor, 'fixture-token', 'preview_social_post_schedule', ['posts' => [$posts[0]]]);
$codes = [
    Writer::review($actor, $first['preview_code'], true)['approval_code'],
    Writer::review($actor, $second['preview_code'], true)['approval_code'],
];
$dir = sys_get_temp_dir().'/mcp-smm6-'.bin2hex(random_bytes(12));
mkdir($dir, 0700);
$workers = [];
try {
    // Hold the same actor lock used by the native scheduling service until
    // both independent processes have reached the contention barrier.
    DB::beginTransaction();
    User::query()->lockForUpdate()->findOrFail($actor->id);
    foreach ($codes as $i => $code) {
        $process = new Process([PHP_BINARY, __FILE__, 'worker'], dirname(__DIR__, 2));
        $process->setTimeout(25);
        $process->setInput(json_encode(['dir' => $dir, 'worker' => $i, 'actor' => $actor->id, 'approval' => $code], JSON_THROW_ON_ERROR));
        $process->start();
        $workers[] = $process;
    }
    $deadline = microtime(true) + 8;
    while (!is_file($dir.'/ready-0') || !is_file($dir.'/ready-1')) {
        check($workers[0]->isRunning() && $workers[1]->isRunning(), 'Worker exited before contention barrier.');
        check(microtime(true) < $deadline, 'Workers did not reach contention barrier.');
        usleep(20000);
    }
    file_put_contents($dir.'/go', 'go');
    usleep(500000);
    check($workers[0]->isRunning() && $workers[1]->isRunning(), 'Expected two outstanding scheduling requests.');
    DB::commit();
    $results = [];
    foreach ($workers as $process) {
        $process->wait();
        check($process->isSuccessful(), 'Concurrency worker failed.');
        $results[] = json_decode(trim($process->getOutput()), true, 512, JSON_THROW_ON_ERROR);
    }
    $statuses = array_column($results, 'http');
    sort($statuses);
    check($statuses === [200, 409], 'Overlapping approval race must yield one success and one conflict.');
    $winner = $results[0]['http'] === 200 ? 0 : 1;
    $winnerPreview = $winner === 0 ? $first : $second;
    $loserPreview = $winner === 0 ? $second : $first;
    check($results[$winner]['receipt'] === $winnerPreview['preview_id'] && !$results[$winner]['replayed'], 'Winner receipt mismatch.');
    check(SocialPublishingPost::where('status', 'scheduled')->count() === ($winner === 0 ? 2 : 1), 'Partial or duplicate batch mutation.');
    check(DB::table('mcp_oauth_draft_receipts')->where('id', $winnerPreview['preview_id'])->count() === 1, 'Missing winner receipt.');
    check(DB::table('mcp_oauth_draft_receipts')->where('id', $loserPreview['preview_id'])->count() === 0, 'Loser receipt was not rolled back.');
    check(DB::table('mcp_action_audits')->where('tool', 'schedule_social_posts')->where('operation', 'UPDATE')->count() === 1, 'Duplicate scheduling success audit.');
    $retry = Writer::execute($actor, 'fixture-token', 'schedule_social_posts', ['approval_code' => $codes[$winner]]);
    check($retry['replayed'] && $retry['receipt_id'] === $winnerPreview['preview_id'], 'Idempotent winner replay failed.');
    check(SocialPublishingPost::whereNotNull('attempted_at')->orWhereNotNull('published_at')->orWhereNotNull('remote_id')->count() === 0, 'Unexpected provider state mutation.');
    Http::assertNothingSent();
    echo "MYSQL_TWO_PROCESS_CONTENTION=PASS\nMYSQL_OVERLAPPING_APPROVAL_ATOMICITY=PASS\nMYSQL_SINGLE_SUCCESS_RECEIPT=PASS\nMYSQL_IDEMPOTENT_REPLAY=PASS\nNO_PROVIDER_OPERATIONS=PASS\n";
} finally {
    if (DB::transactionLevel() > 0) DB::rollBack();
    foreach ($workers as $process) if ($process->isRunning()) $process->stop(1);
    foreach (glob($dir.'/*') ?: [] as $file) unlink($file);
    rmdir($dir);
}
