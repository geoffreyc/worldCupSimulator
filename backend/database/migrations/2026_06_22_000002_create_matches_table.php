<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('matches', function (Blueprint $table) {
            $table->id();
            $table->date('match_date')->index();
            $table->foreignId('home_team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('away_team_id')->constrained('teams')->cascadeOnDelete();
            $table->unsignedTinyInteger('home_score');
            $table->unsignedTinyInteger('away_score');
            $table->string('tournament')->index();
            $table->boolean('neutral')->default(false);
            $table->string('source', 32)->default('martj42');
            $table->timestamps();

            $table->unique(['match_date', 'home_team_id', 'away_team_id'], 'matches_natural_unique');
            $table->index('home_team_id');
            $table->index('away_team_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matches');
    }
};
