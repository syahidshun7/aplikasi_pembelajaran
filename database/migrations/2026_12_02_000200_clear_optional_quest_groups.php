<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Kelompok nilai hanya untuk quest main. Bersihkan assignment lama pada quest optional.
        DB::table('quests')
            ->where('quest_type', 'optional')
            ->whereNotNull('quest_group_id')
            ->update(['quest_group_id' => null]);
    }

    public function down(): void
    {
        // Data assignment lama tidak dapat dikembalikan.
    }
};
