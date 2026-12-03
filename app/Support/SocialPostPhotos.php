<?php

namespace App\Support;

use App\Models\EditorMedia;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class SocialPostPhotos
{
    public const MIMES = ['image/jpeg', 'image/png'];
    private const MAX = 5 * 1024 * 1024;

    public function snapshot(array $uploads, array $ids, User $user): array
    {
        if (count($uploads) + count($ids) > 4) throw ValidationException::withMessages(['photos' => 'Choose up to four photos.']);
        if (!$uploads && !$ids) return [];
        $disk = ManagedFiles::disk();
        $files = [];
        try {
            if ($ids && !AdminAccess::can($user, 'media')) abort(403);
            foreach (array_merge($uploads, $ids) as $source) {
                if ($source instanceof UploadedFile) {
                    $data = file_get_contents($source->getRealPath(), false, null, 0, self::MAX + 1);
                } else {
                    $media = EditorMedia::query()->where('context', 'library')->whereIn('mime', self::MIMES)->findOrFail($source);
                    if ($disk->size($media->path) > self::MAX) throw ValidationException::withMessages(['photos' => 'Each photo must be 5 MB or smaller.']);
                    $stream = $disk->readStream($media->path);
                    try { $data = is_resource($stream) ? stream_get_contents($stream, self::MAX + 1) : false; }
                    finally { if (is_resource($stream)) fclose($stream); }
                }
                $info = is_string($data) && strlen($data) <= self::MAX ? @getimagesizefromstring($data) : false;
                if (!$info || !in_array($info['mime'], self::MIMES, true) || $info[0] * $info[1] > 20000000) throw ValidationException::withMessages(['photos' => 'Use JPEG or PNG photos up to 5 MB and 20 megapixels.']);
                $ext = $info['mime'] === 'image/png' ? 'png' : 'jpg';
                $path = 'editor-media/social-publishing/'.Str::uuid().'.'.$ext;
                if (!ManagedFiles::put($disk, $path, $data, true)) throw new RuntimeException('Photo storage failed.');
                $files[] = ['path' => $path, 'mime' => $info['mime'], 'sha256' => hash('sha256', $data), 'size' => strlen($data)];
            }
            return $files;
        } catch (Throwable $e) {
            $this->discard($files);
            throw $e;
        }
    }

    public function discard(array $files): void
    {
        foreach ($files as $file) {
            try { ManagedFiles::disk()->delete($file['path']); } catch (Throwable) { /* retain private orphan, never expose it */ }
        }
    }

    public function bytes(array $file): string
    {
        if (!preg_match('/\Aeditor-media\/social-publishing\/[0-9a-f-]{36}\.(jpg|png)\z/', $file['path'] ?? '') || !in_array($file['mime'] ?? '', self::MIMES, true)) throw new RuntimeException('Invalid photo.');
        $stream = ManagedFiles::disk()->readStream($file['path']);
        try { $data = is_resource($stream) ? stream_get_contents($stream, self::MAX + 1) : false; }
        finally { if (is_resource($stream)) fclose($stream); }
        if (!is_string($data) || strlen($data) > self::MAX || strlen($data) !== $file['size'] || !hash_equals($file['sha256'], hash('sha256', $data))) throw new RuntimeException('Photo snapshot changed.');
        return $data;
    }
}
