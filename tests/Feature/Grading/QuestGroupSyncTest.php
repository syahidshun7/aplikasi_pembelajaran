<?php

use App\Models\QuestGroup;
use App\Models\StudyGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeQuestGroupClass(): array
{
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $group = StudyGroup::query()->create([
        'name' => 'Sync Group',
        'invite_code' => 'SYNC-GROUP-CODE',
        'max_members' => 30,
    ]);

    return [$admin, $group];
}

test('admin can sync quest groups whose weights total 100', function () {
    [$admin, $group] = makeQuestGroupClass();

    $response = $this->actingAs($admin)->put(route('groups.quest-groups.sync', $group->uuid), [
        'groups' => [
            ['name' => 'Kelompok 1', 'weight_percent' => 70],
            ['name' => 'Kelompok 2', 'weight_percent' => 30],
        ],
    ]);

    $response->assertRedirect();

    $groups = QuestGroup::query()
        ->where('study_group_id', $group->id)
        ->ordered()
        ->get();

    expect($groups)->toHaveCount(2);
    expect((int) $groups->sum('weight_percent'))->toBe(100);
    expect($groups->first()->name)->toBe('Kelompok 1');
    expect((int) $groups->first()->sort_order)->toBe(1);
});

test('quest group sync rejects weights that do not total 100', function () {
    [$admin, $group] = makeQuestGroupClass();

    $response = $this->actingAs($admin)->put(route('groups.quest-groups.sync', $group->uuid), [
        'groups' => [
            ['name' => 'Kelompok 1', 'weight_percent' => 60],
        ],
    ]);

    $response->assertSessionHasErrors('groups');
    expect(QuestGroup::query()->where('study_group_id', $group->id)->count())->toBe(0);
});

test('quest group sync rejects duplicate names', function () {
    [$admin, $group] = makeQuestGroupClass();

    $response = $this->actingAs($admin)->put(route('groups.quest-groups.sync', $group->uuid), [
        'groups' => [
            ['name' => 'Sama', 'weight_percent' => 50],
            ['name' => 'sama', 'weight_percent' => 50],
        ],
    ]);

    $response->assertSessionHasErrors('groups');
    expect(QuestGroup::query()->where('study_group_id', $group->id)->count())->toBe(0);
});

test('quest group sync updates existing rows and removes omitted rows', function () {
    [$admin, $group] = makeQuestGroupClass();

    $keep = QuestGroup::query()->create([
        'study_group_id' => $group->id,
        'name' => 'Lama',
        'weight_percent' => 40,
        'sort_order' => 1,
    ]);
    $remove = QuestGroup::query()->create([
        'study_group_id' => $group->id,
        'name' => 'Hapus',
        'weight_percent' => 60,
        'sort_order' => 2,
    ]);

    $this->actingAs($admin)->put(route('groups.quest-groups.sync', $group->uuid), [
        'groups' => [
            ['id' => $keep->id, 'name' => 'Baru', 'weight_percent' => 100],
        ],
    ])->assertRedirect();

    expect(QuestGroup::query()->whereKey($keep->id)->first()->name)->toBe('Baru');
    expect(QuestGroup::query()->whereKey($remove->id)->exists())->toBeFalse();
});
