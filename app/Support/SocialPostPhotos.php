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

    public function snapshot(array $uploads, array $ids, User $user, array $featuredRefs = []): array
    {
        if (count($uploads) + count($ids) + count($featuredRefs) > 4) throw ValidationException::withMessages(['photos' => 'Choose up to four photos.']);
        if (!$uploads && !$ids && !$featuredRefs) return [];
        $disk = ManagedFiles::disk();
        $files = [];
        try {
            if ($ids && !AdminAccess::can($user, 'media')) abort(403);
            if ($featuredRefs && !AdminAccess::can($user,'social-publishing')) abort(403);
            $featured=[];
            foreach ($featuredRefs as $ref) {
                $media=SocialFeaturedPhoto::resolve($ref)['media'];
                if (in_array((int)$media->id,array_map('intval',$ids),true) || isset($featured[$media->id])) {
                    throw ValidationException::withMessages(['featured_refs'=>'The same image is selected more than once. Remove the duplicate attachment.']);
                }
                $featured[$media->id]=$media;
            }
            foreach (array_merge($uploads, $ids, array_values($featured)) as $source) {
                if ($source instanceof UploadedFile) {
                    $data = file_get_contents($source->getRealPath(), false, null, 0, self::MAX + 1);
                } else {
                    $media = $source instanceof EditorMedia ? $source : EditorMedia::query()->where('context', 'library')->whereIn('mime', self::MIMES)->findOrFail($source);
                    if ($disk->size($media->path) > self::MAX) throw ValidationException::withMessages(['photos' => 'Each photo must be 5 MB or smaller.']);
                    $stream = $disk->readStream($media->path);
                    try { $data = is_resource($stream) ? stream_get_contents($stream, self::MAX + 1) : false; }
                    finally { if (is_resource($stream)) fclose($stream); }
                }
                $info = is_string($data) && strlen($data) <= self::MAX ? @getimagesizefromstring($data) : false;
                if ($source instanceof EditorMedia && (!$info || $info['mime'] !== $source->mime)) {
                    throw ValidationException::withMessages(['featured_refs'=>'The selected cover is not a valid image.']);
                }
                if ($source instanceof EditorMedia && $info['mime'] === 'image/webp') {
                    $data=$this->webpToJpeg($data,$info);
                    $info=@getimagesizefromstring($data);
                }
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

    private function webpToJpeg(string $data, array $info): string
    {
        if (!function_exists('imagecreatefromwebp') || !function_exists('imagejpeg') || $info[0] < 1 || $info[1] < 1
            || $info[0] > 4096 || $info[1] > 4096 || $info[0]*$info[1] > 12000000) {
            throw ValidationException::withMessages(['featured_refs'=>'This WebP cover cannot be converted safely. Choose a JPEG or PNG photo.']);
        }
        $source=@imagecreatefromstring($data);
        if (!$source) throw ValidationException::withMessages(['featured_refs'=>'The WebP cover could not be decoded.']);
        $scale=min(1,1920/max($info[0],$info[1]));
        $width=max(1,(int)round($info[0]*$scale));
        $height=max(1,(int)round($info[1]*$scale));
        $image=imagecreatetruecolor($width,$height);
        if (!$image) throw ValidationException::withMessages(['featured_refs'=>'The cover could not be converted.']);
        imagefill($image,0,0,imagecolorallocate($image,255,255,255));
        imagealphablending($image,true);
        if (!imagecopyresampled($image,$source,0,0,0,0,$width,$height,$info[0],$info[1])) {
            throw ValidationException::withMessages(['featured_refs'=>'The cover could not be resized.']);
        }
        ob_start();
        try {
            if (!imagejpeg($image,null,90)) throw ValidationException::withMessages(['featured_refs'=>'The cover could not be encoded.']);
            $jpeg=ob_get_contents();
        } finally { ob_end_clean(); }
        if (!is_string($jpeg) || strlen($jpeg)>self::MAX) throw ValidationException::withMessages(['featured_refs'=>'The converted photo exceeds 5 MB.']);
        return $jpeg;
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
