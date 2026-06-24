<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Precomputed team strength ratings (rebuilt by cache:rebuild cron).
        Schema::create('team_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->unique()->constrained('teams')->cascadeOnDelete();
            $table->double('elo')->default(1500);
            $table->double('attack_strength')->default(1);   // goals scored vs league avg
            $table->double('defense_strength')->default(1);  // goals conceded vs league avg
            $table->unsignedInteger('matches_used')->default(0);
            $table->dateTime('computed_at');
            $table->timestamps();
        });

        // Recent form / streaks (rebuilt by cache:rebuild cron).
        Schema::create('team_form', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->unique()->constrained('teams')->cascadeOnDelete();
            $table->json('last_results')->nullable();        // [{date,opp,gf,ga,result}, ...]
            $table->char('streak_type', 1)->nullable();      // W / D / L
            $table->unsignedTinyInteger('streak_len')->default(0);
            $table->double('form_score')->default(0);        // weighted recent points, ~[-1,1]
            $table->dateTime('computed_at');
            $table->timestamps();
        });

        // Global model parameters / coverage (single rows keyed by name).
        Schema::create('model_meta', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->dateTime('computed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('model_meta');
        Schema::dropIfExists('team_form');
        Schema::dropIfExists('team_ratings');
    }
};
