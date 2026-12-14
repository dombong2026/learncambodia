<?php

// Invoked only by the isolated PHPUnit parent. No production operations.
require __DIR__.'/IndependentSocialContentionFixture.php';
IndependentSocialContentionFixture::guard();
require dirname(__DIR__,2).'/vendor/autoload.php';
$app = require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
IndependentSocialContentionFixture::databaseGuard();
$input = json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
IndependentSocialContentionFixture::configure($input['legacy'],$input['social']);
// Only the disposable public verification key is needed by this worker.
config()->set('passport.public_key',$input['verification_key']);
$dir=$input['barrier'];
if (!is_dir($dir) || !str_starts_with($dir,sys_get_temp_dir().'/smm7d5c-')) {
    throw new RuntimeException('Invalid isolated barrier.');
}
$id=(int) \Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
file_put_contents($dir.'/ready-'.$input['index'],(string)$id);
$deadline=microtime(true)+10;
while (!is_file($dir.'/go')) {
    if (microtime(true)>$deadline) throw new RuntimeException('Barrier timed out.');
    usleep(20000);
}
$request=\Illuminate\Http\Request::create('https://learncambodia.com'.IndependentSocialContentionFixture::PATH,
    'POST',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json',
        'HTTP_AUTHORIZATION'=>'Bearer '.$input['fixture_bearer']],
    json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>[
        'name'=>'schedule_social_posts','arguments'=>['approval_code'=>$input['approval']]]],JSON_THROW_ON_ERROR));
$kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
$response=$kernel->handle($request);
$kernel->terminate($request,$response);
$body=json_decode((string)$response->getContent(),true);
$data=$body['result']['structuredContent'] ?? [];
\Illuminate\Support\Facades\Http::assertNothingSent();
echo json_encode(['http'=>$response->getStatusCode(),'status'=>$data['http_status'] ?? $response->getStatusCode(),
    'error'=>$body['result']['isError'] ?? true,'receipt'=>$data['receipt_id'] ?? null,
    'replayed'=>$data['replayed'] ?? null],JSON_THROW_ON_ERROR).PHP_EOL;
