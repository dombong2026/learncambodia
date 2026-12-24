<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class EmailTemplates
{
    public const LOCALES = ['en', 'km', 'zh'];
    public const VARIABLES = ['platform_name', 'recipient_email', 'website_url', 'current_year'];
    public const SECTIONS = ['header', 'body', 'footer'];

    public static function defaults(string $key, string $locale): array
    {
        abort_unless($key === 'smtp_test' && in_array($locale, self::LOCALES, true), 404);

        return match ($locale) {
            'km' => [
                'subject' => '[[platform_name]] — សាកល្បង SMTP',
                'header_html' => '<p><strong>ការតភ្ជាប់អ៊ីមែលបានជោគជ័យ</strong></p>',
                'body_html' => '<p>នេះជាអ៊ីមែលសាកល្បងពីការកំណត់ប្រព័ន្ធ [[platform_name]]។</p>',
                'footer_html' => '<p>© [[current_year]] [[platform_name]]។ រក្សាសិទ្ធិគ្រប់យ៉ាង។</p>',
            ],
            'zh' => [
                'subject' => '[[platform_name]] SMTP 测试',
                'header_html' => '<p><strong>邮件连接成功</strong></p>',
                'body_html' => '<p>这是一封来自 [[platform_name]] 系统设置的测试邮件。</p>',
                'footer_html' => '<p>© [[current_year]] [[platform_name]]。保留所有权利。</p>',
            ],
            default => [
                'subject' => '[[platform_name]] SMTP test',
                'header_html' => '<p><strong>Email connection successful</strong></p>',
                'body_html' => '<p>This is a test email from [[platform_name]] System Settings.</p>',
                'footer_html' => '<p>© [[current_year]] [[platform_name]]. All rights reserved.</p>',
            ],
        };
    }

    public static function get(string $key, string $locale): array
    {
        $default = self::defaults($key, $locale);
        if (! Schema::hasTable('email_templates')) {
            return $default;
        }
        $row = DB::table('email_templates')->where('template_key', $key)->where('locale', $locale)->first();

        return $row ? array_replace($default, array_intersect_key((array) $row, $default)) : $default;
    }

    public static function cleanSection(string $html, string $field): string
    {
        $clean = EditorHtml::clean($html) ?? '';
        // Email templates never include private editor media or active media elements.
        $clean = preg_replace('~<(video|audio)\b[^>]*>.*?</\1>|<(?:img|source)\b[^>]*>~is', '', $clean) ?? '';
        $parts = preg_split('~(<[^>]+>)~', $clean, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                if (str_contains($part, '[[') || str_contains($part, ']]')) {
                    throw ValidationException::withMessages([$field => 'Variables are allowed in text only, not HTML attributes.']);
                }
                // Drop non-public and unencrypted links. Leave their visible text intact.
                $parts[$i] = preg_replace('~ href="(?!https://|mailto:)[^"]*"~i', '', $part) ?? '';
            } else {
                self::validateVariables($part, $field);
            }
        }

        return implode('', $parts);
    }

    public static function validateVariables(string $value, string $field): void
    {
        preg_match_all('~\[\[([a-z_]+)\]\]~', $value, $matches);
        $remaining = preg_replace('~\[\[([a-z_]+)\]\]~', '', $value);
        if (array_diff($matches[1], self::VARIABLES) || str_contains($remaining, '[[') || str_contains($remaining, ']]')) {
            throw ValidationException::withMessages([$field => 'Use only the listed template variables.']);
        }
    }

    public static function render(array $template, string $locale, string $recipient): array
    {
        $brand = trim(str_replace(["\r", "\n"], ' ', PlatformBranding::name()));
        if ($brand === 'LearnCambodia') {
            $brand = 'Learn Cambodia';
        }
        $website = rtrim(config('app.url'), '/');
        $variables = [
            'platform_name' => $brand,
            'recipient_email' => $recipient,
            'website_url' => $website,
            'current_year' => now()->format('Y'),
        ];
        $replace = static function (string $value, bool $escape) use ($variables): string {
            return preg_replace_callback('~\[\[([a-z_]+)\]\]~', static function ($match) use ($variables, $escape) {
                $text = $variables[$match[1]] ?? '';
                return $escape ? e($text) : $text;
            }, $value) ?? '';
        };
        self::validateVariables($template['subject'], 'subject');
        $subject = trim(preg_replace('/[\x00-\x1f\x7f]/u', ' ', $replace($template['subject'], false)) ?? '');
        $result = compact('brand', 'website', 'locale', 'subject');
        foreach (self::SECTIONS as $section) {
            $clean = self::cleanSection($template[$section.'_html'], $section.'_html');
            $parts = preg_split('~(<[^>]+>)~', $clean, -1, PREG_SPLIT_DELIM_CAPTURE);
            foreach ($parts as $i => $part) {
                if ($i % 2 === 0) {
                    $parts[$i] = $replace($part, true);
                }
            }
            $result[$section] = implode('', $parts);
        }

        // Only the active, explicitly uploaded light logo is used. Never use a bundled legacy wordmark.
        $logo = PlatformBranding::asset('logo-light');
        $result['logo'] = $logo['custom'] ? $website.route('brand.asset', ['slot' => 'logo-light', 'version' => $logo['version']], false) : null;
        $result['plain'] = implode("\n\n", array_filter([
            $brand,
            EditorHtml::courseText($result['header']),
            EditorHtml::courseText($result['body']),
            EditorHtml::courseText($result['footer']),
            $website,
        ]));

        return $result;
    }
}
