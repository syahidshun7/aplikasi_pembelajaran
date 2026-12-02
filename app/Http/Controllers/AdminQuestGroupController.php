<?php

namespace App\Http\Controllers;

use App\Models\QuestGroup;
use App\Models\StudyGroup;
use App\Services\StudyGroupStaffAccessService;
use App\Support\Cache\CacheVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminQuestGroupController extends Controller
{
    /**
     * Simpan seluruh daftar kelompok nilai sebuah kelas sekaligus.
     * Bobot total harus 100% kecuali daftar dikosongkan.
     */
    public function sync(Request $request, string $uuid, StudyGroupStaffAccessService $access)
    {
        $group = StudyGroup::query()->where('uuid', $uuid)->firstOrFail();

        if (! $access->canAccess($request->user(), $group)) {
            abort(403, 'STUDY_GROUP_STAFF_ACCESS_DENIED');
        }

        $validated = $request->validate([
            'groups' => ['array'],
            'groups.*.id' => ['nullable', 'integer'],
            'groups.*.name' => ['required', 'string', 'max:100'],
            'groups.*.weight_percent' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        $rows = collect($validated['groups'] ?? [])
            ->map(fn (array $row) => [
                'id' => isset($row['id']) ? (int) $row['id'] : null,
                'name' => trim((string) $row['name']),
                'weight_percent' => (int) $row['weight_percent'],
            ])
            ->values();

        $duplicateNames = $rows
            ->pluck('name')
            ->map(fn (string $name) => mb_strtolower($name))
            ->duplicates()
            ->values()
            ->all();

        if (! empty($duplicateNames)) {
            throw ValidationException::withMessages([
                'groups' => 'Nama kelompok tidak boleh sama: ' . implode(', ', $duplicateNames) . '.',
            ]);
        }

        $weightTotal = (int) $rows->sum('weight_percent');
        if ($rows->isNotEmpty() && $weightTotal !== 100) {
            throw ValidationException::withMessages([
                'groups' => "Total bobot harus 100%. Saat ini {$weightTotal}%.",
            ]);
        }

        $existingIds = QuestGroup::query()
            ->where('study_group_id', (int) $group->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $keptIds = $rows
            ->pluck('id')
            ->filter(fn ($id) => $id !== null && in_array($id, $existingIds, true))
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $removedIds = array_values(array_diff($existingIds, $keptIds));

        DB::transaction(function () use ($rows, $group, $existingIds, $removedIds) {
            // Hapus dulu agar rename kelompok tidak bentrok dengan unique (study_group_id, name).
            if (! empty($removedIds)) {
                QuestGroup::query()->whereIn('id', $removedIds)->delete();
            }

            foreach ($rows as $index => $row) {
                $attributes = [
                    'name' => $row['name'],
                    'weight_percent' => $row['weight_percent'],
                    'sort_order' => $index + 1,
                ];

                if ($row['id'] !== null && in_array($row['id'], $existingIds, true)) {
                    QuestGroup::query()
                        ->where('study_group_id', (int) $group->id)
                        ->whereKey($row['id'])
                        ->update($attributes);
                } else {
                    QuestGroup::create($attributes + ['study_group_id' => (int) $group->id]);
                }
            }
        });

        CacheVersion::bump('quests');
        CacheVersion::bump('home');
        CacheVersion::bump('dashboard');

        return redirect()->back()->with('message', 'Kelompok nilai berhasil disimpan.');
    }
}
