<?php
namespace Tests\Feature;

use App\Support\LearningDuration;
use Tests\TestCase;

final class LearningDurationTest extends TestCase
{
    public function test_compact_duration_in_supported_languages(): void
    {
        foreach ([
            'en' => ['0 min', '45 min', '1 hr', '2 hr 5 min', '2 hr 45 min'],
            'km' => ['0 នាទី', '45 នាទី', '1 ម៉ោង', '2 ម៉ោង 5 នាទី', '2 ម៉ោង 45 នាទី'],
            'zh' => ['0 分钟', '45 分钟', '1 小时', '2 小时 5 分钟', '2 小时 45 分钟'],
        ] as $locale => $expected) {
            app()->setLocale($locale);
            $this->assertSame($expected, array_map(LearningDuration::format(...), [0,45,60,125,165]));
        }
    }
}
