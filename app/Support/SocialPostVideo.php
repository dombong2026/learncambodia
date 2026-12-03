<?php

namespace App\Support;

use App\Models\EditorMedia;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class SocialPostVideo
{
    public const MAX = 20 * 1024 * 1024;

    private function invalid(): never
    {
        throw ValidationException::withMessages(['video'=>'Choose one MP4 video up to 20 MB.']);
    }

    public function snapshot(?UploadedFile $upload, ?int $id, User $user): ?array
    {
        if (!$upload && !$id) return null;
        if ($upload && $id) $this->invalid();
        $disk=ManagedFiles::disk();
        if ($upload) {
            if (!$upload->isValid() || $upload->getSize()>self::MAX) $this->invalid();
            $data=file_get_contents($upload->getRealPath(),false,null,0,self::MAX+1);
        } else {
            abort_unless(AdminAccess::can($user,'media'),403);
            $media=EditorMedia::where('context','library')->where('mime','video/mp4')->findOrFail($id);
            if ($disk->size($media->path)>self::MAX) $this->invalid();
            $stream=$disk->readStream($media->path);
            try { $data=is_resource($stream)?stream_get_contents($stream,self::MAX+1):false; }
            finally { if (is_resource($stream)) fclose($stream); }
        }
        if (!is_string($data) || strlen($data)<12 || strlen($data)>self::MAX ||
            substr($data,4,4)!=='ftyp' || (new \finfo(FILEINFO_MIME_TYPE))->buffer($data)!=='video/mp4') $this->invalid();
        $path='editor-media/social-publishing/'.Str::uuid().'.mp4';
        if (!ManagedFiles::put($disk,$path,$data,true)) throw new RuntimeException('Video storage failed.');
        return ['path'=>$path,'mime'=>'video/mp4','sha256'=>hash('sha256',$data),'size'=>strlen($data)];
    }

    public function path(array $file): string
    {
        if (!preg_match('/\Aeditor-media\/social-publishing\/[0-9a-f-]{36}\.mp4\z/',$file['path']??'')
            || ($file['mime']??null)!=='video/mp4') throw new RuntimeException('Invalid video snapshot.');
        return $file['path'];
    }

    public function bytes(array $file): string
    {
        $stream=ManagedFiles::disk()->readStream($this->path($file));
        try { $data=is_resource($stream)?stream_get_contents($stream,self::MAX+1):false; }
        finally { if (is_resource($stream)) fclose($stream); }
        if (!is_string($data)||strlen($data)>self::MAX||strlen($data)!==($file['size']??null)
            || !hash_equals((string)($file['sha256']??''),hash('sha256',$data))) throw new RuntimeException('Video snapshot changed.');
        return $data;
    }

    public function discard(?array $file): void
    {
        if (!$file) return;
        try { ManagedFiles::disk()->delete($this->path($file)); } catch (Throwable) {}
    }
}
