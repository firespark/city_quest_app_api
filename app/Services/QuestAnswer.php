<?php

namespace App\Services;

class QuestAnswer
{
    public static function check(array $answers, string $expected): array
    {
        $inputResults = array_fill_keys(array_keys($answers), 0);
        $errors = 0;
        $submitted = array_map(fn ($answer) => is_string($answer) ? self::normalize($answer) : '', $answers);

        foreach (explode('|', $expected) as $group) {
            $variants = array_map([self::class, 'normalize'], explode(',', $group));
            $matched = false;

            foreach ($submitted as $index => $answer) {
                if ($answer !== '' && !$inputResults[$index] && in_array($answer, $variants, true)) {
                    $inputResults[$index] = 1;
                    $matched = true;
                    break;
                }
            }

            if (!$matched) {
                $errors++;
            }
        }

        return ['inputResults' => $inputResults, 'errors' => $errors];
    }

    public static function countFields(string $answer): int
    {
        return substr_count($answer, '|') + 1;
    }

    public static function display(string $answer): string
    {
        $firstVariants = array_map(fn ($group) => trim(explode(',', $group, 2)[0]), explode('|', $answer));
        return trim(implode(' ', $firstVariants));
    }

    private static function normalize(string $answer): string
    {
        $answer = str_replace(['-', 'ё'], ['', 'е'], mb_strtolower($answer));
        return trim(preg_replace('/\s+/u', ' ', $answer) ?? $answer);
    }
}
