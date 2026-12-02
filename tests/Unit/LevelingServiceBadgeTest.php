<?php

use App\Services\LevelingService;

test('badge maps level to five families and three tiers', function () {
    $cases = [
        1 => ['Pemula', 1, 'Novice'],
        4 => ['Pemula', 1, 'Novice'],
        5 => ['Pemula', 2, 'Apprentice'],
        10 => ['Pemula', 3, 'Journeyman'],
        14 => ['Pemula', 3, 'Journeyman'],
        15 => ['Advance', 1, 'Adept'],
        25 => ['Advance', 3, 'Expert'],
        30 => ['Mahir', 1, 'Specialist'],
        40 => ['Mahir', 3, 'Master'],
        50 => ['Ahli', 1, 'Grandmaster'],
        70 => ['Ahli', 3, 'Hero'],
        80 => ['Legenda', 1, 'Legend'],
        100 => ['Legenda', 3, 'Transcendent'],
    ];

    foreach ($cases as $level => [$family, $stars, $title]) {
        $badge = LevelingService::badgeForLevel($level);

        expect($badge['family'])->toBe($family)
            ->and($badge['stars'])->toBe($stars)
            ->and($badge['title'])->toBe($title)
            ->and($badge['label'])->toBe($family.' '.str_repeat('★', $stars));
    }
});

test('badge exposes the next upgrade and max level state', function () {
    $badge = LevelingService::badgeForLevel(7);

    expect($badge['next']['level'])->toBe(10)
        ->and($badge['next']['family'])->toBe('Pemula')
        ->and($badge['next']['stars'])->toBe(3)
        ->and($badge['next']['title'])->toBe('Journeyman')
        ->and($badge['next']['exp'])->toBe(LevelingService::expForLevel(10))
        ->and($badge['is_max'])->toBeFalse();

    $max = LevelingService::badgeForLevel(100);

    expect($max['is_max'])->toBeTrue()
        ->and($max['next'])->toBeNull();
});

test('badge clamps levels outside the valid range', function () {
    expect(LevelingService::badgeForLevel(0)['family'])->toBe('Pemula')
        ->and(LevelingService::badgeForLevel(-20)['stars'])->toBe(1)
        ->and(LevelingService::badgeForLevel(999)['is_max'])->toBeTrue();
});

test('level progress payload includes the badge', function () {
    $progress = LevelingService::progress(LevelingService::expForLevel(15));

    expect($progress['level'])->toBe(15)
        ->and($progress['badge']['family'])->toBe('Advance')
        ->and($progress['badge']['title'])->toBe('Adept')
        ->and($progress['badge']['next']['level'])->toBe(20);
});
