<?php

namespace Tests\Feature;

use App\Models\EditorMedia;
use App\Models\LibraryItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DigitalLibraryUi42Test extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_filters_and_reader_state_are_scoped_without_changing_access(): void
    {
        config()->set('filesystems.managed', 'local');
        Storage::fake('local')->put('editor-media/ui42.pdf', "%PDF-1.4\n%%EOF");
        $admin = User::factory()->create(['role' => 'admin']);
        $media = EditorMedia::create(['context' => 'student-library', 'uploaded_by' => $admin->id,
            'path' => 'editor-media/ui42.pdf', 'mime' => 'application/pdf', 'original_name' => 'UI42.pdf', 'size' => 14]);
        $make = function (string $title, string $topic, string $access, string $status = 'published') use ($media): LibraryItem {
            $item = new LibraryItem(['title' => $title, 'author' => 'UI42 Author', 'topic' => $topic,
                'kind' => 'book', 'access' => $access, 'status' => $status, 'allow_download' => $access !== 'loan',
                'language' => 'English', 'page_count' => 3, 'reader_sections' => [['page' => 2, 'title' => 'Second chapter']]]);
            $item->public_id = (string) Str::ulid();
            $item->file()->associate($media);
            $item->save();
            return $item;
        };
        $open = $make('UI42 Open book', 'Grammar', 'open');
        $restricted = $make('UI42 Student book', 'Vocabulary', 'students');
        $loan = $make('UI42 Loan book', 'Grammar', 'loan');
        $draft = $make('UI42 Private draft', 'Private draft topic', 'open', 'draft');
        $this->get(route('learning.library', ['topic' => 'Grammar', 'format' => 'PDF']))->assertOk()
            ->assertSee('UI42 Open book')->assertSee('UI42 Loan book')->assertSee('2 items')
            ->assertDontSee('UI42 Student book')->assertDontSee('UI42 Private draft')->assertDontSee('Private draft topic');
        $this->get(route('learning.library', ['format' => 'TXT']))->assertOk()->assertSee('No library items match your search.');
        $this->get(route('library.show', [$open, 'lang' => 'en']))->assertOk()->assertSee('Read now')->assertSee('Download PDF')
            ->assertSee(route('library.reader', [$open, 'page' => 2, 'lang' => 'en']));
        $reader = $this->get(route('library.reader', [$open, 'page' => 2]))->assertOk()
            ->assertSee('data-initial-page="2"', false)->assertSee('My bookmarks')->assertSee('data-bookmark', false);
        $this->assertStringContainsString('no-store', $reader->headers->get('Cache-Control'));
        $key = function ($response): string {
            $this->assertSame(1, preg_match('/data-reading-key="([a-f0-9]{64})"/', $response->getContent(), $matches));
            return $matches[1];
        };
        $guestKey = $key($reader);
        $this->get(route('library.reader', $restricted))->assertForbidden();
        $this->get(route('library.download', $restricted))->assertForbidden();
        $this->get(route('library.reader', $draft))->assertNotFound();
        $student = User::factory()->create(['role' => 'student']);
        $this->actingAs($student);
        $studentKey = $key($this->get(route('library.reader', $open))->assertOk());
        $this->assertNotSame($guestKey, $studentKey);
        $this->assertSame($studentKey, $key($this->get(route('library.reader', $open))->assertOk()));
        $this->assertNotSame($studentKey, $key($this->get(route('library.reader', $restricted))->assertOk()));
        $this->get(route('library.download', $restricted))->assertOk();
        $this->post(route('account.library.save', $open))->assertRedirect();
        $this->get(route('account.library.index'))->assertOk()->assertSee('UI42 Open book');
        $this->get(route('library.reader', $loan))->assertForbidden();
        $this->post(route('account.library.borrow', $loan))->assertRedirect();
        $this->get(route('library.reader', $loan))->assertOk();
        $this->get(route('library.download', $loan))->assertForbidden();
        $loan->loans()->where('user_id', $student->id)->update(['due_at' => now()->subMinute()]);
        $this->get(route('library.reader', $loan))->assertForbidden();
        $this->get(route('library.content', $loan))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'student']));
        $this->assertNotSame($studentKey, $key($this->get(route('library.reader', $open))->assertOk()));
        $this->actingAs($admin)->get(route('admin.library.preview', $open))->assertOk()->assertDontSee('data-reading-key', false);
    }
}
