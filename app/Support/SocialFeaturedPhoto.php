<?php

namespace App\Support;

use App\Models\ContentEntry;
use App\Models\Course;
use App\Models\EditorMedia;
use App\Models\LibraryItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class SocialFeaturedPhoto
{
    public const MIMES = ['image/jpeg','image/png','image/webp'];
    public const MAX = 5 * 1024 * 1024;
    public const REF_PATTERN = '/\A(course|quiz|exam|article|book):([1-9][0-9]{0,18}):([1-9][0-9]{0,18}):([a-f0-9]{64})\z/';

    public static function query(string $kind): Builder
    {
        return match ($kind) {
            'course' => Course::discoverable(),
            'quiz','exam' => AssessmentCatalog::published($kind),
            'article' => ContentEntry::publishedArticles(),
            'book' => LibraryItem::published()->where('kind','book'),
        };
    }

    public static function relation(string $kind): string
    {
        return $kind === 'book' ? 'cover' : 'featuredMedia';
    }

    private static function eligible(string $kind, Model $record): ?EditorMedia
    {
        if ($kind !== 'book' && $record->featured_kind !== 'image') return null;
        $media = $record->{self::relation($kind)};
        if (!$media || $media->context !== ($kind === 'book' ? 'student-library' : 'library')
            || !in_array($media->mime,self::MIMES,true) || (int)$media->size <= 0 || (int)$media->size > self::MAX) return null;
        if ($media->mime === 'image/webp' && (!function_exists('imagecreatefromwebp') || !function_exists('imagejpeg'))) return null;
        return $media;
    }

    private static function revision(EditorMedia $media): string
    {
        return hash('sha256',json_encode([$media->id,$media->path,$media->mime,$media->size,$media->getRawOriginal('updated_at')],JSON_THROW_ON_ERROR));
    }

    public static function describe(string $kind, Model $record): ?array
    {
        if (!$media = self::eligible($kind,$record)) return null;
        return [
            'ref'=>$kind.':'.$record->id.':'.$media->id.':'.self::revision($media),
            'media_id'=>(int)$media->id,
            'title'=>$record->title,
            'preview_url'=>$kind === 'book' ? route('library.cover',$record,false) : route('editor-media.show',$media,false),
            'mime'=>$media->mime,
        ];
    }

    /** Resolve again at save, never accept an arbitrary private media id or remote URL. */
    public static function resolve(string $ref): array
    {
        if (!preg_match(self::REF_PATTERN,$ref,$parts)) self::unavailable();
        [, $kind,$id,$mediaId,$revision]=$parts;
        $record=self::query($kind)->with(self::relation($kind))->find($id);
        $media=$record ? self::eligible($kind,$record) : null;
        if (!$media || (string)$media->id !== $mediaId || !hash_equals(self::revision($media),$revision)) self::unavailable();
        return ['media'=>$media,'description'=>self::describe($kind,$record)];
    }

    private static function unavailable(): never
    {
        throw ValidationException::withMessages(['featured_refs'=>'A selected cover changed or is unavailable. Remove it and select the published content again.']);
    }

    public static function restore(mixed $refs): array
    {
        if (!is_array($refs)) return [];
        $result=[];
        foreach (array_slice($refs,0,4) as $ref) {
            if (!is_string($ref)) continue;
            try {
                $item=self::resolve($ref)['description'];
                $result[$item['media_id']]=$item;
            } catch (ValidationException) { /* stale selection must be selected again */ }
        }
        return array_values($result);
    }
}
