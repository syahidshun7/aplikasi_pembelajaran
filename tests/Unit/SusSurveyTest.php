<?php

use App\Support\SusSurvey;

test('sus score follows positive and negative item rules', function () {
    $perfect = [];
    $worst = [];
    $neutral = [];

    foreach (SusSurvey::questionNumbers() as $number) {
        $perfect[$number] = $number % 2 === 1 ? 5 : 1;
        $worst[$number] = $number % 2 === 1 ? 1 : 5;
        $neutral[$number] = 3;
    }

    expect(SusSurvey::score($perfect))->toBe(100.0)
        ->and(SusSurvey::score($worst))->toBe(0.0)
        ->and(SusSurvey::score($neutral))->toBe(50.0);
});

test('sus answers normalize string keys and missing values', function () {
    $answers = [];

    foreach (SusSurvey::questionNumbers() as $number) {
        $answers[(string) $number] = $number % 2 === 1 ? 5 : 1;
    }

    expect(SusSurvey::normalizeAnswers($answers))->toBe([
        1 => 5, 2 => 1, 3 => 5, 4 => 1, 5 => 5,
        6 => 1, 7 => 5, 8 => 1, 9 => 5, 10 => 1,
    ])->and(SusSurvey::score($answers))->toBe(100.0);
});

test('sus interpretation maps score bands', function () {
    expect(SusSurvey::interpretation(100)['key'])->toBe('excellent')
        ->and(SusSurvey::interpretation(80.3)['key'])->toBe('excellent')
        ->and(SusSurvey::interpretation(80)['key'])->toBe('good')
        ->and(SusSurvey::interpretation(68)['key'])->toBe('good')
        ->and(SusSurvey::interpretation(67.5)['key'])->toBe('poor')
        ->and(SusSurvey::interpretation(51)['key'])->toBe('poor')
        ->and(SusSurvey::interpretation(50)['key'])->toBe('awful');
});
