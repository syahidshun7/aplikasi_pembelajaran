<?php

use App\Models\Quest;
use App\Models\QuestGroup;
use App\Models\StudyGroup;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

function seedWeightedQuestGroupsForUser(User $student): StudyGroup
{
    $group = StudyGroup::query()->create([
        'name' => 'Weighted Class',
        'description' => 'Class with weighted quest groups',
        'invite_code' => 'WEIGHTED-CODE',
        'max_members' => 30,
    ]);

    $student->studyGroups()->attach($group->id, ['role' => 'member']);

    $groupOne = QuestGroup::query()->create([
        'study_group_id' => $group->id,
        'name' => 'Kelompok 1',
        'weight_percent' => 70,
        'sort_order' => 1,
    ]);
    $groupTwo = QuestGroup::query()->create([
        'study_group_id' => $group->id,
        'name' => 'Kelompok 2',
        'weight_percent' => 30,
        'sort_order' => 2,
    ]);

    foreach (range(1, 3) as $index) {
        $quest = Quest::query()->create([
            'title' => "Group 1 Quest {$index}",
            'study_group_id' => $group->id,
            'quest_group_id' => $groupOne->id,
            'quest_type' => Quest::TYPE_MAIN,
            'status' => Quest::STATUS_AVAILABLE,
        ]);

        Submission::query()->create([
            'quest_id' => $quest->id,
            'user_id' => $student->id,
            'content' => 'Done',
            'status' => Submission::STATUS_APPROVED,
            'grade' => 100,
        ]);
    }

    foreach (range(1, 2) as $index) {
        Quest::query()->create([
            'title' => "Group 2 Quest {$index}",
            'study_group_id' => $group->id,
            'quest_group_id' => $groupTwo->id,
            'quest_type' => Quest::TYPE_MAIN,
            'status' => Quest::STATUS_AVAILABLE,
        ]);
    }

    // Quest tanpa kelompok tidak boleh masuk nilai berbobot.
    Quest::query()->create([
        'title' => 'Ungrouped Quest',
        'study_group_id' => $group->id,
        'quest_type' => Quest::TYPE_MAIN,
        'status' => Quest::STATUS_AVAILABLE,
    ]);

    return $group;
}

test('profile shows weighted class grade with group breakdown', function () {
    $student = User::factory()->create(['role' => User::ROLE_USER]);

    seedWeightedQuestGroupsForUser($student);

    $response = $this->actingAs($student)->get(route('profile.dashboard'));

    $response->assertOk();

    $props = $response->inertiaProps();
    $classAverages = collect($props['classAverages'] ?? []);
    $classRow = $classAverages->firstWhere('class_name', 'Weighted Class');

    expect($classRow)->not->toBeNull();
    expect((float) $classRow['average_grade'])->toBe(70.0);
    expect((bool) $classRow['weighted'])->toBeTrue();
    expect((int) $classRow['weight_total'])->toBe(100);
    expect($classRow['groups'])->toHaveCount(3);

    $firstGroup = collect($classRow['groups'])->firstWhere('group_id', 1);
    expect((float) $firstGroup['score'])->toBe(100.0);
    expect((float) $firstGroup['contribution'])->toBe(70.0);
});

test('class student dashboard uses weighted quest grade', function () {
    $student = User::factory()->create(['role' => User::ROLE_USER]);
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

    $group = seedWeightedQuestGroupsForUser($student);

    $response = $this->actingAs($admin)->get(route('redesign.study-groups.show', $group->uuid));

    $response->assertOk();

    $props = $response->inertiaProps();
    $dashboard = collect($props['studentDashboard'] ?? []);
    $row = $dashboard->firstWhere('id', $student->id);

    expect($row)->not->toBeNull();
    expect((float) $row['main_quest_average'])->toBe(70.0);
    expect((bool) $row['quest_weighted'])->toBeTrue();
    expect($row['quest_groups'])->toHaveCount(3);
});

test('quest list shows the quest group for each quest', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $student = User::factory()->create(['role' => User::ROLE_USER]);

    $group = seedWeightedQuestGroupsForUser($student);

    $response = $this->actingAs($admin)->get(route('redesign.study-groups.quests', $group->uuid));

    $response->assertOk();

    $props = $response->inertiaProps();
    $quests = collect(data_get($props, 'quests.data', []));

    $groupedQuest = $quests->firstWhere('title', 'Group 1 Quest 1');
    $ungroupedQuest = $quests->firstWhere('title', 'Ungrouped Quest');

    expect($groupedQuest)->not->toBeNull();
    expect($groupedQuest['quest_group']['name'])->toBe('Kelompok 1');
    expect((int) $groupedQuest['quest_group']['weight_percent'])->toBe(70);

    expect($ungroupedQuest)->not->toBeNull();
    expect($ungroupedQuest['quest_group'])->toBeNull();
});

test('quest list can filter by quest group and ungrouped quests', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $student = User::factory()->create(['role' => User::ROLE_USER]);

    $group = seedWeightedQuestGroupsForUser($student);
    $groupOneId = (int) QuestGroup::query()
        ->where('study_group_id', $group->id)
        ->where('name', 'Kelompok 1')
        ->value('id');

    $ungroupedResponse = $this->actingAs($admin)->get(route('redesign.study-groups.quests', [
        'groupUuid' => $group->uuid,
        'quest_group_id' => 'ungrouped',
    ]));
    $ungroupedResponse->assertOk();
    $ungroupedTitles = collect(data_get($ungroupedResponse->inertiaProps(), 'quests.data', []))->pluck('title');

    expect($ungroupedTitles)->toContain('Ungrouped Quest');
    expect($ungroupedTitles)->not->toContain('Group 1 Quest 1');

    $groupedResponse = $this->actingAs($admin)->get(route('redesign.study-groups.quests', [
        'groupUuid' => $group->uuid,
        'quest_group_id' => (string) $groupOneId,
    ]));
    $groupedResponse->assertOk();
    $groupedTitles = collect(data_get($groupedResponse->inertiaProps(), 'quests.data', []))->pluck('title');

    expect($groupedTitles)->toContain('Group 1 Quest 1');
    expect($groupedTitles)->not->toContain('Ungrouped Quest');
});

test('only main quests can be assigned to a quest group', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $student = User::factory()->create(['role' => User::ROLE_USER]);

    $group = seedWeightedQuestGroupsForUser($student);
    $questGroupId = (int) QuestGroup::query()
        ->where('study_group_id', $group->id)
        ->where('name', 'Kelompok 1')
        ->value('id');

    $this->actingAs($admin)->post(route('quests.store'), [
        'title' => 'Optional with group',
        'difficulty' => 'C-Rank',
        'quest_type' => 'optional',
        'study_group_id' => $group->id,
        'quest_group_id' => $questGroupId,
        'redesign_form' => 1,
        'redesign_scope' => $group->uuid,
    ])->assertRedirect();

    $optionalQuest = Quest::query()->where('title', 'Optional with group')->firstOrFail();
    expect($optionalQuest->quest_group_id)->toBeNull();

    $this->actingAs($admin)->post(route('quests.store'), [
        'title' => 'Main with group',
        'difficulty' => 'C-Rank',
        'quest_type' => 'main',
        'study_group_id' => $group->id,
        'quest_group_id' => $questGroupId,
        'redesign_form' => 1,
        'redesign_scope' => $group->uuid,
    ])->assertRedirect();

    $mainQuest = Quest::query()->where('title', 'Main with group')->firstOrFail();
    expect((int) $mainQuest->quest_group_id)->toBe($questGroupId);
});

test('attendance weight is configurable per class', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $student = User::factory()->create(['role' => User::ROLE_USER]);

    $group = seedWeightedQuestGroupsForUser($student);
    $group->update(['attendance_weight_percent' => 20]);

    // Tidak ada event → kehadiran 0. Nilai quest 70. Bobot 20/80 → 56.
    $response = $this->actingAs($admin)->get(route('redesign.study-groups.show', $group->uuid));
    $response->assertOk();
    $dashboard = collect($response->inertiaProps()['studentDashboard'] ?? []);
    $row = $dashboard->firstWhere('id', $student->id);

    expect($row)->not->toBeNull();
    expect((float) $row['performance_average'])->toBe(56.0);

    $detail = $this->actingAs($admin)->get(route('redesign.study-groups.students.detail', [
        'uuid' => $group->uuid,
        'userId' => $student->id,
    ]));
    $detail->assertOk();
    $summary = $detail->inertiaProps()['summary'] ?? [];

    expect((float) $summary['performance_average'])->toBe(56.0);
    expect((int) $summary['attendance_weight_percent'])->toBe(20);
    expect((int) $summary['quest_weight_percent'])->toBe(80);
});

test('admin dashboard student list uses weighted quest grade', function () {
    Cache::flush();

    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $student = User::factory()->create(['role' => User::ROLE_USER]);

    seedWeightedQuestGroupsForUser($student);

    $response = $this->actingAs($admin)->get(route('redesign.admin-dashboard'));

    $response->assertOk();

    $props = $response->inertiaProps();
    $students = collect(data_get($props, 'students.data', []));
    $row = $students->firstWhere('id', $student->id);

    expect($row)->not->toBeNull();
    expect((float) $row['avg_grade'])->toBe(70.0);

    $classRow = collect($row['class_averages'] ?? [])->firstWhere('class_name', 'Weighted Class');
    expect($classRow)->not->toBeNull();
    expect((float) $classRow['average_grade'])->toBe(70.0);
    expect((bool) $classRow['weighted'])->toBeTrue();
});
