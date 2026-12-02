<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survey_responses', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('doop_news_post_id')->constrained('doop_news_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('answers_json');
            $table->decimal('sus_score', 5, 2)->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['doop_news_post_id', 'user_id'], 'survey_responses_post_user_unique');
            $table->index(['doop_news_post_id', 'sus_score'], 'survey_responses_post_score_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_responses');
    }
};
