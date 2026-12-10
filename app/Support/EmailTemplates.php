<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class EmailTemplates
{
    public const LOCALES = ['en', 'km', 'zh'];
    public const VARIABLES = ['platform_name', 'recipient_email', 'recipient_name', 'website_url', 'current_year', 'reference_title', 'status_detail'];
    public const TEAMS = ['accounts'=>'Accounts & Security', 'learning'=>'Learning & Teaching', 'assessment'=>'Assessments', 'support'=>'Customer Support', 'operations'=>'Platform Operations'];
    public const SECTIONS = ['header', 'body', 'footer'];

    public static function defaults(string $key, string $locale): array
    {
        $definition = self::definition($key);
        abort_unless(in_array($locale, self::LOCALES, true), 404);
        if ($key !== 'smtp_test') {
            [$heading, $body] = $definition['copy'][$locale];
            return [
                'subject' => $heading.' — [[platform_name]]',
                'header_html' => '<p><strong>'.e($heading).'</strong></p>',
                'body_html' => '<p>'.nl2br(e($body)).'</p>',
                'footer_html' => self::defaults('smtp_test', $locale)['footer_html'],
            ];
        }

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

    public static function catalog(): array
    {
        return config('email_templates', []);
    }

    public static function definition(string $key): array
    {
        $definition = self::catalog()[$key] ?? null;
        abort_unless($definition !== null, 404);

        return $definition;
    }

    public static function settings(string $key): array
    {
        $definition = self::definition($key);
        $default = ['enabled' => $definition['live'], 'team' => $definition['team'], 'assigned_user_id' => null];
        if (! Schema::hasTable('email_template_settings')) {
            return $default;
        }
        $row = DB::table('email_template_settings')->where('template_key', $key)->first();

        return $row ? array_replace($default, array_intersect_key((array) $row, $default)) : $default;
    }

    public static function effective(string $key, string $locale): array
    {
        // Disabling custom content never suppresses a critical account/security email.
        return self::settings($key)['enabled'] ? self::get($key, $locale) : self::defaults($key, $locale);
    }

    public static function locale(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return in_array($locale, self::LOCALES, true) ? $locale : 'en';
    }

    public static function renderKey(string $key, string $locale, string $recipient, array $context = [], ?string $actionUrl = null, bool $preview = false): array
    {
        $definition = self::definition($key);
        $locale = self::locale($locale);
        $data = self::render($preview ? self::get($key, $locale) : self::effective($key, $locale), $locale, $recipient, $context);
        return self::withAction($data, $definition['copy'][$locale][2] ?? null, $actionUrl);
    }

    public static function withAction(array $data, ?string $label, ?string $url): array
    {
        if ($label !== null && $url !== null) {
            // Only application-generated URLs are supplied here. Administrators cannot edit security targets.
            $data['action_label'] = $label;
            $data['action_url'] = $url;
            $data['plain'] .= "\n\n".$label.": ".$url;
        }
        return $data;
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

    public static function render(array $template, string $locale, string $recipient, array $context = []): array
    {
        $brand = trim(str_replace(["\r", "\n"], ' ', PlatformBranding::name()));
        if ($brand === 'LearnCambodia') {
            $brand = 'Learn Cambodia';
        }
        $website = rtrim(config('app.url'), '/');
        $variables = [
            'platform_name' => $brand,
            'recipient_email' => $recipient,
            'recipient_name' => (string) ($context['recipient_name'] ?? ''),
            'reference_title' => (string) ($context['reference_title'] ?? ''),
            'status_detail' => (string) ($context['status_detail'] ?? ''),
            'website_url' => $website,
            'current_year' => now()->format('Y'),
        ];
        $replace = static function (string $value, bool $escape) use ($variables): string {
            return preg_replace_callback('~\[\[([a-z_]+)\]\]~', static function ($match) use ($variables, $escape) {
                $text = $variables[$match[1]] ?? '';
                return $escape ? nl2br(e($text)) : $text;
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
        $links = match ($locale) {
            'km' => ['ទំព័រដើម', 'វគ្គសិក្សា', 'ជំនួយ'],
            'zh' => ['首页', '课程', '帮助'],
            default => ['Home', 'Courses', 'Help'],
        };
        $result['navigation'] = [
            ['icon' => 'home', 'label' => $links[0], 'url' => $website.'/'],
            ['icon' => 'courses', 'label' => $links[1], 'url' => $website.'/courses'],
            ['icon' => 'help', 'label' => $links[2], 'url' => $website.'/contact'],
        ];
        $result['plain'] = implode("\n\n", array_filter([
            $brand,
            self::plainSection($result['header']),
            self::plainSection($result['body']),
            self::plainSection($result['footer']),
            implode("\n", array_map(fn ($link) => $link['label'].': '.$link['url'], $result['navigation'])),
        ]));

        return $result;
    }

    private static function plainSection(string $html): string
    {
        // Preserve useful link destinations in the text alternative without duplicating visible URLs.
        $html = preg_replace_callback('~<a\b[^>]* href="([^"]+)"[^>]*>(.*?)</a>~is', static function ($match) {
            $label = trim(strip_tags($match[2]));
            return $match[2].($label === $match[1] ? '' : ' ('.$match[1].')');
        }, $html) ?? $html;
        return EditorHtml::courseText($html);
    }
}

