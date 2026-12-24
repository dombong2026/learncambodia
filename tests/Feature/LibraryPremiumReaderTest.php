<?php

namespace Tests\Feature;

use App\Models\EditorMedia;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LibraryPremiumReaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_audio_is_scoped_to_the_published_item_and_its_access(): void
    {
        config()->set('filesystems.managed', 'local');
        $disk = Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $disk->put('editor-media/book.pdf', "%PDF-1.4\n%%EOF");
        $disk->put('editor-media/book.wav', 'RIFF'.pack('V', 36).'WAVEfmt '.pack('VvvVVvv',16,1,1,8000,16000,2,16).'data'.pack('V',0));
        $file = EditorMedia::create(['context'=>'student-library','uploaded_by'=>$admin->id,'path'=>'editor-media/book.pdf','mime'=>'application/pdf','original_name'=>'Book.pdf','size'=>14]);
        $audio = EditorMedia::create(['context'=>'student-library','uploaded_by'=>$admin->id,'path'=>'editor-media/book.wav','mime'=>'audio/wav','original_name'=>'Track','size'=>44]);
        $book = new LibraryItem(['title'=>'Reference book','kind'=>'book','access'=>'open','status'=>'published','language'=>'English','page_count'=>3,'reader_sections'=>[['page'=>1,'title'=>'Introduction']]]);
        $book->public_id = (string) Str::ulid();
        $book->file()->associate($file);
        $book->save();
        $track = $book->audioTracks()->create(['lesson'=>1,'position'=>1,'title'=>'First track','media_id'=>$audio->id]);
        $url = route('library.audio', [$book,$track]);
        $this->get(route('library.show',$book))->assertOk()->assertSee('Read now')->assertSee('Introduction')->assertSee('Audio lessons');
        $this->get(route('library.reader',$book))->assertOk()->assertSee('Full screen')->assertSee('First track')->assertSee('data-book-reader',false)->assertDontSee('Download PDF');
        $this->get($url)->assertOk()->assertHeader('Content-Type','audio/wav');
        $other = $book->replicate(['public_id']);
        $other->public_id = (string) Str::ulid();
        $other->save();
        $this->get(route('library.audio',[$other,$track]))->assertNotFound();
        $book->update(['access'=>'students']);
        $this->get($url)->assertForbidden();
        $this->get(route('library.reader',$book))->assertForbidden();
        $book->update(['status'=>'draft']);
        $this->get($url)->assertNotFound();
        $this->actingAs($admin)->get(route('admin.library.audio',[$book,$track]))->assertOk();
        $this->delete(route('admin.library.audio.remove',[$book,$track]))->assertRedirect();
        $this->get(route('admin.library.audio',[$book,$track]))->assertNotFound();
    }
}
