<?php

use App\Services\Grading\QuestGradeAggregator;

uses(Tests\TestCase::class);

function quest(int $id, ?int $classId = null, ?int $groupId = null): array
{
    return ['id' => $id, 'study_group_id' => $classId, 'quest_group_id' => $groupId];
}

test('kelas tanpa kelompok memakai rata-rata datar', function () {
    $result = (new QuestGradeAggregator())->compute(
        [quest(1, 10), quest(2, 10), quest(3, 10)],
        [1 => 100, 2 => 50],
        [],
    );

    expect($result['weighted'])->toBeFalse();
    expect($result['total'])->toBe(50.0); // (100 + 50 + 0) / 3
    expect($result['classes'][10]['groups'])->toBe([]);
});

test('nilai kelas mengikuti bobot kelompok 70 dan 30', function () {
    $result = (new QuestGradeAggregator())->compute(
        [quest(1, 10, 1), quest(2, 10, 1), quest(3, 10, 1), quest(4, 10, 2), quest(5, 10, 2)],
        [1 => 100, 2 => 100, 3 => 100, 4 => 0, 5 => 0],
        [10 => [
            ['id' => 1, 'name' => 'Kelompok 1', 'weight_percent' => 70, 'sort_order' => 1],
            ['id' => 2, 'name' => 'Kelompok 2', 'weight_percent' => 30, 'sort_order' => 2],
        ]],
    );

    expect($result['weighted'])->toBeTrue();
    expect($result['total'])->toBe(70.0);

    $groups = $result['classes'][10]['groups'];
    expect($groups[0]['score'])->toBe(100.0);
    expect($groups[0]['contribution'])->toBe(70.0);
    expect($groups[1]['score'])->toBe(0.0);
    expect($groups[1]['contribution'])->toBe(0.0);
});

test('quest tanpa kelompok tidak dihitung ke nilai kelas tetapi dilaporkan', function () {
    $result = (new QuestGradeAggregator())->compute(
        [quest(1, 10, 1), quest(2, 10, 1), quest(3, 10)],
        [1 => 80, 2 => 80, 3 => 100],
        [10 => [['id' => 1, 'name' => 'Utama', 'weight_percent' => 100, 'sort_order' => 1]]],
    );

    expect($result['total'])->toBe(80.0);
    expect($result['classes'][10]['ungrouped_quest_count'])->toBe(1);
    expect($result['groups'][1]['is_ungrouped'])->toBeTrue();
    expect($result['warnings'])->not->toBeEmpty();
});

test('bobot yang tidak berjumlah 100 memberi peringatan', function () {
    $result = (new QuestGradeAggregator())->compute(
        [quest(1, 10, 1)],
        [1 => 100],
        [10 => [['id' => 1, 'name' => 'Satu', 'weight_percent' => 60, 'sort_order' => 1]]],
    );

    expect($result['classes'][10]['weight_total'])->toBe(60);
    expect($result['warnings'][0])->toContain('bukan 100%');
});

test('nilai total lintas kelas ditimbang jumlah quest tiap kelas', function () {
    $result = (new QuestGradeAggregator())->compute(
        [quest(1, 10, 1), quest(2, 10, 1), quest(3, 20, 2), quest(4, 20, 2), quest(5, 20, 2), quest(6, 20, 2)],
        [1 => 100, 2 => 100, 3 => 50, 4 => 50, 5 => 50, 6 => 50],
        [
            10 => [['id' => 1, 'name' => 'Kelas 10', 'weight_percent' => 100, 'sort_order' => 1]],
            20 => [['id' => 2, 'name' => 'Kelas 20', 'weight_percent' => 100, 'sort_order' => 1]],
        ],
    );

    // (100 × 2 + 50 × 4) / 6 = 66.7
    expect($result['total'])->toBe(66.7);
});

test('kelompok tanpa quest tetap dihitung nol dan tidak menaikkan nilai', function () {
    $result = (new QuestGradeAggregator())->compute(
        [quest(1, 10, 1)],
        [1 => 100],
        [10 => [
            ['id' => 1, 'name' => 'Isi', 'weight_percent' => 50, 'sort_order' => 1],
            ['id' => 2, 'name' => 'Kosong', 'weight_percent' => 50, 'sort_order' => 2],
        ]],
    );

    expect($result['total'])->toBe(50.0);
    expect($result['classes'][10]['groups'][1]['quest_count'])->toBe(0);
});
