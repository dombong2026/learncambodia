<?php
namespace App\Support;

final class LearningDuration
{
    public static function format(int|string|null $minutes): string
    {
        $minutes = max(0, (int) $minutes);
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;
        if ($hours === 0) return __('detail.duration_minutes', ['count' => $rest]);
        $result = __('detail.duration_hours', ['count' => $hours]);
        return $rest === 0 ? $result : $result.' '.__('detail.duration_minutes', ['count' => $rest]);
    }
}
