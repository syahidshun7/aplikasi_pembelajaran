<?php

namespace App\Services\Grading;

/**
 * Menghitung nilai kelas dari quest, dengan dukungan kelompok berbobot.
 *
 * Aturan (lihat docs/fitur-kelompok-nilai-quest.md):
 * - nilai kelompok = rata-rata nilai quest di kelompok itu; quest tanpa nilai = 0
 * - nilai kelas = Σ (nilai kelompok × bobot / 100)
 * - quest tanpa kelompok tidak masuk nilai berbobot, tetapi dilaporkan terpisah
 * - kelas tanpa kelompok memakai rata-rata datar (perilaku lama)
 * - nilai total lintas kelas = rata-rata nilai kelas, ditimbang jumlah quest kelas
 */
class QuestGradeAggregator
{
    /**
     * @param  array<int, array{id:int|string, study_group_id:int|string|null, quest_group_id:int|string|null}>  $quests
     * @param  array<int|string, float|int>  $gradesByQuestId
     * @param  array<int|string, array<int, array{id:int|string, name:string, weight_percent:int|string, sort_order:int|string}>>  $groupsByStudyGroupId
     * @return array{total:float, weighted:bool, classes:array<int, array<string, mixed>>, groups:array<int, array<string, mixed>>, warnings:array<int, string>}
     */
    public function compute(array $quests, array $gradesByQuestId, array $groupsByStudyGroupId = []): array
    {
        $questsByClass = [];
        foreach ($quests as $quest) {
            $classKey = $this->classKey($quest['study_group_id'] ?? null);
            $questsByClass[$classKey][] = $quest;
        }

        $warnings = [];
        $classes = [];
        $flatGroups = [];

        foreach ($questsByClass as $classKey => $classQuests) {
            $groups = $this->normalizeGroups($groupsByStudyGroupId[$classKey] ?? []);
            $questCount = count($classQuests);

            $gradeSum = 0.0;
            $completed = 0;
            foreach ($classQuests as $quest) {
                $questId = (int) $quest['id'];
                if (array_key_exists($questId, $gradesByQuestId)) {
                    $gradeSum += (float) $gradesByQuestId[$questId];
                    $completed++;
                }
            }

            $classResult = [
                'study_group_id' => $classKey === 0 ? null : $classKey,
                'quest_count' => $questCount,
                'completed_count' => $completed,
                'weighted' => false,
                'weight_total' => 0,
                'total' => $questCount > 0 ? round($gradeSum / $questCount, 1) : 0.0,
                'groups' => [],
            ];

            if (! empty($groups)) {
                $classResult = $this->computeWeightedClass($classKey, $classQuests, $gradesByQuestId, $groups, $classResult);
                if ($classResult['weight_total'] !== 100) {
                    $warnings[] = "Bobot kelompok kelas {$classKey} berjumlah {$classResult['weight_total']}%, bukan 100%.";
                }
                if (($classResult['ungrouped_quest_count'] ?? 0) > 0) {
                    $warnings[] = "Kelas {$classKey} memiliki {$classResult['ungrouped_quest_count']} quest tanpa kelompok yang tidak masuk nilai berbobot.";
                }
            }

            $classes[$classKey] = $classResult;
            foreach ($classResult['groups'] as $groupRow) {
                $flatGroups[] = $groupRow;
            }
        }

        $weighted = false;
        $weightedSum = 0.0;
        $questWeight = 0;
        foreach ($classes as $classResult) {
            if ($classResult['weighted']) {
                $weighted = true;
            }
            $weightedSum += (float) $classResult['total'] * (int) $classResult['quest_count'];
            $questWeight += (int) $classResult['quest_count'];
        }

        return [
            'total' => $questWeight > 0 ? round($weightedSum / $questWeight, 1) : 0.0,
            'weighted' => $weighted,
            'classes' => $classes,
            'groups' => $flatGroups,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $classQuests
     * @param  array<int|string, float|int>  $gradesByQuestId
     * @param  array<int, array{id:int, name:string, weight_percent:int, sort_order:int}>  $groups
     * @param  array<string, mixed>  $classResult
     * @return array<string, mixed>
     */
    private function computeWeightedClass(int $classKey, array $classQuests, array $gradesByQuestId, array $groups, array $classResult): array
    {
        $questsByGroup = [];
        $ungrouped = [];
        foreach ($classQuests as $quest) {
            $groupId = (int) ($quest['quest_group_id'] ?? 0);
            if ($groupId > 0) {
                $questsByGroup[$groupId][] = $quest;
            } else {
                $ungrouped[] = $quest;
            }
        }

        $rows = [];
        $total = 0.0;
        $weightTotal = 0;

        foreach ($groups as $group) {
            $groupId = (int) $group['id'];
            $groupQuests = $questsByGroup[$groupId] ?? [];
            $weight = max(0, min(100, (int) $group['weight_percent']));
            $weightTotal += $weight;

            $score = 0.0;
            $completed = 0;
            if (! empty($groupQuests)) {
                $sum = 0.0;
                foreach ($groupQuests as $quest) {
                    $questId = (int) $quest['id'];
                    if (array_key_exists($questId, $gradesByQuestId)) {
                        $sum += (float) $gradesByQuestId[$questId];
                        $completed++;
                    }
                }
                $score = round($sum / count($groupQuests), 1);
            }

            $contribution = round($score * $weight / 100, 1);
            $total += $contribution;

            $rows[] = [
                'study_group_id' => $classKey === 0 ? null : $classKey,
                'group_id' => $groupId,
                'name' => (string) $group['name'],
                'weight_percent' => $weight,
                'quest_count' => count($groupQuests),
                'completed_count' => $completed,
                'score' => $score,
                'contribution' => $contribution,
                'is_ungrouped' => false,
            ];
        }

        if (! empty($ungrouped)) {
            $sum = 0.0;
            $completed = 0;
            foreach ($ungrouped as $quest) {
                $questId = (int) $quest['id'];
                if (array_key_exists($questId, $gradesByQuestId)) {
                    $sum += (float) $gradesByQuestId[$questId];
                    $completed++;
                }
            }
            $rows[] = [
                'study_group_id' => $classKey === 0 ? null : $classKey,
                'group_id' => null,
                'name' => 'Tanpa kelompok',
                'weight_percent' => 0,
                'quest_count' => count($ungrouped),
                'completed_count' => $completed,
                'score' => round($sum / count($ungrouped), 1),
                'contribution' => 0.0,
                'is_ungrouped' => true,
            ];
        }

        $classResult['weighted'] = true;
        $classResult['weight_total'] = $weightTotal;
        $classResult['ungrouped_quest_count'] = count($ungrouped);
        $classResult['total'] = round(min(100.0, max(0.0, $total)), 1);
        $classResult['groups'] = $rows;

        return $classResult;
    }

    /**
     * @param  array<int, array<string, mixed>>  $groups
     * @return array<int, array{id:int, name:string, weight_percent:int, sort_order:int}>
     */
    private function normalizeGroups(array $groups): array
    {
        $normalized = [];
        foreach ($groups as $group) {
            $normalized[] = [
                'id' => (int) $group['id'],
                'name' => (string) $group['name'],
                'weight_percent' => (int) $group['weight_percent'],
                'sort_order' => (int) ($group['sort_order'] ?? 0),
            ];
        }

        usort($normalized, fn (array $a, array $b) => [$a['sort_order'], $a['id']] <=> [$b['sort_order'], $b['id']]);

        return $normalized;
    }

    private function classKey(int|string|null $studyGroupId): int
    {
        return $studyGroupId === null ? 0 : (int) $studyGroupId;
    }
}
