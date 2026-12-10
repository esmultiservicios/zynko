<?php
declare(strict_types=1);

final class WebchatSurvey
{
    public const FIELDS = ['rating', 'resolved', 'nivo_helpful'];

    public static function questions(mixed $value): ?array
    {
        if (is_string($value)) $value = json_decode($value, true);
        if (!is_array($value)) return null;
        $questions = [];
        foreach (self::FIELDS as $field) {
            $question = $value[$field] ?? null;
            if (!is_string($question) || trim($question) === '' || mb_strlen(trim($question)) > 160) return null;
            $questions[$field] = trim($question);
        }
        return $questions;
    }
}
