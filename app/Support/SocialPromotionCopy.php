<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Deterministic, editable plain-text promotional copy using public metadata only. */
final class SocialPromotionCopy
{
    private static function plain(?string $value, int $limit): string
    {
        $value = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~isu', ' ', $value ?? '') ?? '';
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[\s\p{Z}\x{0000}-\x{001F}]+/u', ' ', $value) ?? '';
        return Str::limit(trim($value), $limit, '…');
    }

    private static function language(string $title, string $language): string
    {
        // Script of the actual title takes precedence over a generic locale.
        if (preg_match('/\p{Khmer}/u', $title)) return 'km';
        if (preg_match('/\p{Han}/u', $title)) return 'zh';
        $language = mb_strtolower(trim($language));
        if (in_array($language, ['km','kh','km-kh','khmer','cambodian','ភាសាខ្មែរ','ខ្មែរ'], true)) return 'km';
        if (in_array($language, ['zh','zh-cn','zh-hans','chinese','mandarin','中文','简体中文','汉语'], true)) return 'zh';
        return 'en';
    }

    public static function make(string $kind, Model $record, string $url): string
    {
        $title = self::plain($record->title, 300);
        $lang = self::language($title, (string) ($kind === 'book' ? $record->language : $record->content_language));
        $phrases = match ($lang) {
            'km' => [
                'course'=>['🎓 សិក្សា និងអភិវឌ្ឍជំនាញរបស់អ្នក','ស្វែងយល់ពីវគ្គសិក្សានេះនៅលើ LearnCambodia និងចាប់ផ្តើមដំណើរសិក្សារបស់អ្នក។','ស្វែងយល់អំពីវគ្គសិក្សា'],
                'quiz'=>['📝 សាកល្បងចំណេះដឹងរបស់អ្នក','អនុវត្តជាមួយកម្រងសំណួរនេះ ដើម្បីពង្រឹងការយល់ដឹង និងស្វែងរកចំណុចដែលត្រូវកែលម្អ។','ចូលសាកល្បងកម្រងសំណួរ'],
                'exam'=>['🎯 ត្រៀមខ្លួន និងវាស់ស្ទង់ចំណេះដឹងរបស់អ្នក','សាកល្បងវិញ្ញាសានេះនៅលើ LearnCambodia ដើម្បីវាយតម្លៃចំណេះដឹង និងត្រៀមខ្លួនសម្រាប់ការប្រឡង។','មើលព័ត៌មានវិញ្ញាសា និងចាប់ផ្តើម'],
                'article'=>['📖 ពង្រីកចំណេះដឹងរបស់អ្នក','ស្វែងយល់បន្ថែមតាមរយៈអត្ថបទសិក្សានេះនៅលើ LearnCambodia។','អានអត្ថបទ'],
                'book'=>['📚 ស្វែងយល់ពីសៀវភៅសិក្សា','ស្វែងរកសៀវភៅនេះនៅក្នុងបណ្ណាល័យ LearnCambodia និងបន្តការសិក្សារបស់អ្នក។','មើលព័ត៌មានសៀវភៅ'],
                'facts'=>['ចំនួនសំណួរ','រយៈពេល (នាទី)','ចំនួនដងអនុញ្ញាត','ពិន្ទុជាប់','កម្រិត CEFR','អ្នកនិពន្ធ','ចំនួនទំព័រ'],
            ],
            'zh' => [
                'course'=>['🎓 提升知识与技能','在 LearnCambodia 探索这门课程，开启您的学习之旅。','查看课程详情'],
                'quiz'=>['📝 检验您的知识','通过这份测验巩固所学，发现需要进一步练习的内容。','开始探索测验'],
                'exam'=>['🎯 检验知识，做好考试准备','在 LearnCambodia 探索这份试卷，评估自己的知识掌握情况并为考试做好准备。','查看考试详情'],
                'article'=>['📖 拓展您的知识','通过 LearnCambodia 的这篇学习文章深入了解相关主题。','阅读文章'],
                'book'=>['📚 探索学习书籍','在 LearnCambodia 图书馆了解这本书，继续您的学习之旅。','查看书籍详情'],
                'facts'=>['题目数量','时长（分钟）','允许尝试次数','及格分数','CEFR 等级','作者','页数'],
            ],
            default => [
                'course'=>['🎓 Build your knowledge and skills','Explore this course on LearnCambodia and take the next step in your learning journey.','Explore the course'],
                'quiz'=>['📝 Put your knowledge to the test','Practice with this quiz to reinforce your understanding and identify areas for improvement.','Explore the quiz'],
                'exam'=>['🎯 Prepare with purpose. Test your knowledge.','Explore this examination on LearnCambodia to assess your understanding and prepare for your next challenge.','View exam details and get started'],
                'article'=>['📖 Expand your knowledge','Discover a new perspective through this learning article on LearnCambodia.','Read the article'],
                'book'=>['📚 Discover your next learning resource','Explore this book in the LearnCambodia library and continue your learning journey.','View book details'],
                'facts'=>['Questions','Duration (minutes)','Allowed attempts','Passing score','CEFR level','Author','Pages'],
            ],
        };
        [$hook,$intro,$action] = $phrases[$kind];
        $labels = $phrases['facts'];
        $parts = [$hook."\n".$title];
        $summary = match ($kind) {
            'course','article' => self::plain($record->summary, 450),
            'book' => self::plain($record->description, 450),
            default => '',
        };
        $parts[] = $summary !== '' ? $summary : $intro;
        $facts = [];
        if (in_array($kind, ['quiz','exam'], true)) {
            foreach ([[$record->public_question_count,$labels[0]],[$record->time_limit,$labels[1]],[$record->attempt_limit,$labels[2]]] as [$value,$label]) {
                if (is_numeric($value) && (int)$value > 0) $facts[] = '• '.$label.': '.(int)$value;
            }
            if (is_numeric($record->passing_percent) && (int)$record->passing_percent > 0 && (int)$record->passing_percent <= 100) {
                $facts[] = '• '.$labels[3].': '.(int)$record->passing_percent.'%';
            }
        } elseif ($kind === 'course' && in_array($record->cefr_level, ['A1','A2','B1','B2','C1','C2'], true)) {
            $facts[] = '• '.$labels[4].': '.$record->cefr_level;
        } elseif ($kind === 'book') {
            if ($author = self::plain($record->author, 120)) $facts[] = '• '.$labels[5].': '.$author;
            if ((int)$record->page_count > 0) $facts[] = '• '.$labels[6].': '.(int)$record->page_count;
        }
        if ($facts !== []) $parts[] = implode("\n", $facts);
        $parts[] = '👉 '.$action.":\n".$url;
        $parts[] = '#LearnCambodia #Education #'.match ($kind) {
            'course'=>'OnlineLearning','quiz'=>'QuizPractice','exam'=>'ExamPreparation','article'=>'LearningResources','book'=>'DigitalLibrary',
        };
        return implode("\n\n", $parts);
    }
}
