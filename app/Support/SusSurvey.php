<?php

namespace App\Support;

use Illuminate\Support\Collection;

class SusSurvey
{
    public const SCALE_MIN = 1;

    public const SCALE_MAX = 5;

    /**
     * Fixed SUS statements. Odd numbers are positive statements, even numbers
     * are negative statements.
     */
    private const QUESTIONS = [
        1 => 'Saya berpikir bahwa saya akan sering menggunakan sistem ini.',
        2 => 'Saya merasa sistem ini terlalu rumit padahal tidak perlu.',
        3 => 'Saya berpikir sistem ini mudah digunakan.',
        4 => 'Saya berpikir saya akan membutuhkan bantuan teknis untuk dapat menggunakan sistem ini.',
        5 => 'Saya merasa fitur-fitur dalam sistem ini berjalan dengan baik dan terintegrasi.',
        6 => 'Saya merasa terlalu banyak ketidakkonsistenan dalam sistem ini.',
        7 => 'Saya membayangkan sebagian besar orang akan cepat belajar menggunakan sistem ini.',
        8 => 'Saya merasa sistem ini sangat canggung untuk digunakan.',
        9 => 'Saya merasa percaya diri saat menggunakan sistem ini.',
        10 => 'Saya perlu belajar banyak hal sebelum bisa menggunakan sistem ini.',
    ];

    public static function questions(): array
    {
        return collect(self::QUESTIONS)
            ->map(fn (string $text, int $number): array => [
                'number' => $number,
                'text' => $text,
                'positive' => $number % 2 === 1,
            ])
            ->values()
            ->all();
    }

    public static function questionNumbers(): array
    {
        return array_keys(self::QUESTIONS);
    }

    public static function scale(): array
    {
        return [
            ['value' => 1, 'label' => 'Sangat tidak setuju', 'short' => 'STS'],
            ['value' => 2, 'label' => 'Tidak setuju', 'short' => 'TS'],
            ['value' => 3, 'label' => 'Netral', 'short' => 'N'],
            ['value' => 4, 'label' => 'Setuju', 'short' => 'S'],
            ['value' => 5, 'label' => 'Sangat setuju', 'short' => 'SS'],
        ];
    }

    public static function normalizeAnswers(array $answers): array
    {
        $normalized = [];

        foreach (self::questionNumbers() as $number) {
            $normalized[$number] = (int) ($answers[$number] ?? $answers[(string) $number] ?? 0);
        }

        return $normalized;
    }

    public static function score(array $answers): float
    {
        $answers = self::normalizeAnswers($answers);
        $sum = 0;

        foreach (self::questionNumbers() as $number) {
            $answer = max(self::SCALE_MIN, min(self::SCALE_MAX, (int) $answers[$number]));
            $sum += $number % 2 === 1 ? $answer - 1 : self::SCALE_MAX - $answer;
        }

        return round($sum * 2.5, 2);
    }

    public static function interpretation(float $score): array
    {
        return match (true) {
            $score >= 80.3 => ['key' => 'excellent', 'label' => 'Excellent', 'grade' => 'A', 'tone' => 'excellent'],
            $score >= 68 => ['key' => 'good', 'label' => 'Good', 'grade' => 'B', 'tone' => 'good'],
            $score >= 51 => ['key' => 'poor', 'label' => 'Poor', 'grade' => 'C', 'tone' => 'poor'],
            default => ['key' => 'awful', 'label' => 'Awful', 'grade' => 'F', 'tone' => 'awful'],
        };
    }

    public static function bands(): array
    {
        return [
            ['key' => 'excellent', 'label' => 'Excellent', 'range' => '> 80,3'],
            ['key' => 'good', 'label' => 'Good', 'range' => '68 – 80,3'],
            ['key' => 'poor', 'label' => 'Poor', 'range' => '51 – 67,9'],
            ['key' => 'awful', 'label' => 'Awful', 'range' => '< 51'],
        ];
    }

    public static function summarize(iterable $responses): array
    {
        $responses = $responses instanceof Collection ? $responses : collect($responses);
        $total = $responses->count();
        $average = $total > 0 ? round((float) $responses->avg('sus_score'), 2) : 0.0;
        $interpretation = $total > 0
            ? self::interpretation($average)
            : ['key' => 'none', 'label' => 'Belum ada data', 'grade' => '-', 'tone' => 'neutral'];

        $bandCounts = array_fill_keys(array_column(self::bands(), 'key'), 0);
        $questionTotals = array_fill_keys(self::questionNumbers(), 0);
        $questionCounts = array_fill_keys(self::questionNumbers(), 0);

        foreach ($responses as $response) {
            $score = (float) ($response->sus_score ?? 0);
            $bandKey = self::interpretation($score)['key'];
            $bandCounts[$bandKey]++;

            $answers = self::normalizeAnswers((array) ($response->answers_json ?? []));
            foreach (self::questionNumbers() as $number) {
                if ($answers[$number] > 0) {
                    $questionTotals[$number] += $answers[$number];
                    $questionCounts[$number]++;
                }
            }
        }

        $bands = array_map(fn (array $band): array => [
            ...$band,
            'count' => $bandCounts[$band['key']] ?? 0,
            'percentage' => $total > 0 ? round(($bandCounts[$band['key']] ?? 0) / $total * 100, 1) : 0.0,
        ], self::bands());

        $questions = array_map(fn (array $question): array => [
            ...$question,
            'average' => $questionCounts[$question['number']] > 0
                ? round($questionTotals[$question['number']] / $questionCounts[$question['number']], 2)
                : null,
        ], self::questions());

        return [
            'total' => $total,
            'average' => $average,
            'max' => $total > 0 ? round((float) $responses->max('sus_score'), 2) : null,
            'min' => $total > 0 ? round((float) $responses->min('sus_score'), 2) : null,
            'interpretation' => $interpretation,
            'bands' => $bands,
            'questions' => $questions,
        ];
    }
}
