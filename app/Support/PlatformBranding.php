<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use PDOException;

final class PlatformBranding
{
    public const ASSETS = [
        'logo-light' => ['file' => 'logo-light.png', 'width' => 1924, 'height' => 383, 'label' => 'Light logo'],
        'logo-dark' => ['file' => 'logo-dark.png', 'width' => 1902, 'height' => 375, 'label' => 'Dark logo'],
        'favicon-16' => ['file' => 'favicon-16.png', 'width' => 16, 'height' => 16, 'label' => 'Favicon'],
        'favicon-32' => ['file' => 'favicon-32.png', 'width' => 32, 'height' => 32, 'label' => 'Favicon'],
        'touch-icon' => ['file' => 'apple-touch-icon.png', 'width' => 180, 'height' => 180, 'label' => 'Apple touch icon'],
        'app-icon-192' => ['file' => 'android-chrome-192x192.png', 'width' => 192, 'height' => 192, 'label' => 'App icon'],
        'app-icon-512' => ['file' => 'android-chrome-512x512.png', 'width' => 512, 'height' => 512, 'label' => 'App icon'],
        'share-image' => ['file' => null, 'width' => 1200, 'height' => 630, 'label' => 'Default sharing image'],
        'share-image-km' => ['file' => 'social-km.jpg', 'width' => 1200, 'height' => 630, 'label' => 'Default sharing image'],
        'share-image-en' => ['file' => 'social-en.jpg', 'width' => 1200, 'height' => 630, 'label' => 'Default sharing image'],
        'share-image-zh' => ['file' => 'social-zh.jpg', 'width' => 1200, 'height' => 630, 'label' => 'Default sharing image'],
    ];

    public static function settings(): array
    {
        $request = app('request');

        if (! $request->attributes->has(self::class)) {
            try {
                $stored = DB::table('platform_branding')->where('id', 1)->value('settings');
            } catch (PDOException) {
                // The bundled identity is available during installation.
                $stored = null;
            }

            $request->attributes->set(self::class, json_decode($stored ?? '{}', true) ?? []);
        }

        return $request->attributes->get(self::class);
    }

    public static function name(): string
    {
        return self::displayText(self::settings()['name'] ?? config('learning.site_name', 'Learn Cambodia'));
    }

    public static function shortName(): string
    {
        return self::displayText(self::settings()['short_name'] ?? 'Learn Cambodia');
    }

    public static function text(string $key, ?string $locale = null): ?string
    {
        $value = self::settings()['translations'][$locale ?? app()->getLocale()][$key] ?? null;

        return $value !== null && in_array($key, ['tagline', 'meta_title', 'meta_description'], true)
            ? self::displayText($value)
            : $value;
    }

    public static function asset(string $slot): array
    {
        $custom = self::settings()['assets'][$slot] ?? null;
        $default = self::ASSETS[$slot];
        $url = $custom
            ? route('brand.asset', ['slot' => $slot, 'version' => $custom['version']])
            : ($default['file'] ? asset('brand/'.$default['file']).'?v=20261114' : null);

        return ['url' => $url, 'custom' => $custom !== null] + ($custom ?? []) + $default;
    }

    public static function sharingImage(string $locale): array
    {
        $shared = self::asset('share-image');
        $slot = 'share-image-'.$locale;

        if (! array_key_exists($slot, self::ASSETS)) {
            return $shared;
        }

        $localized = self::asset($slot);

        return $localized['custom'] || ! $shared['custom'] ? $localized : $shared;
    }

    public static function usesCustomManifest(): bool
    {
        $settings = self::settings();

        return isset($settings['name'])
            || isset($settings['short_name'])
            || isset($settings['assets']['app-icon-192'])
            || isset($settings['assets']['app-icon-512']);
    }

    public static function assetPath(string $slot, string $version): string
    {
        return 'site-branding/'.$slot.'/'.$version;
    }

    public static function pageMeta(?string $pageTitle, ?string $pageDescription, ?string $pageImage = null): array
    {
        $name = self::name();
        $defaultTitle = self::text('meta_title');
        $defaultDescription = self::text('meta_description');
        $pageTitle = self::plainText($pageTitle);
        $pageDescription = self::plainText($pageDescription);
        $home = request()->routeIs('home');

        return [
            'title' => match (true) {
                $home && $defaultTitle !== null => $defaultTitle,
                $pageTitle !== '' => $pageTitle.' · '.$name,
                default => $defaultTitle ?? $name,
            },
            'description' => match (true) {
                $home && $defaultDescription !== null => $defaultDescription,
                $pageDescription !== '' => $pageDescription,
                default => $defaultDescription ?? $name.' — English learning, international exam preparation and teacher development.',
            },
            'image' => filled($pageImage) ? $pageImage : self::sharingImage(app()->getLocale())['url'],
        ];
    }

    // Only normalize curated display fields, never application identifiers or user content.
    private static function displayText(string $value): string
    {
        return preg_replace('~(?<![\p{L}\p{N}_@#./\x5c-])LearnCambodia(?![\p{L}\p{N}_@/\x5c-]|\.[\p{L}\p{N}])~u', 'Learn Cambodia', $value) ?? $value;
    }

    private static function plainText(?string $value): string
    {
        return trim(strip_tags(html_entity_decode($value ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
