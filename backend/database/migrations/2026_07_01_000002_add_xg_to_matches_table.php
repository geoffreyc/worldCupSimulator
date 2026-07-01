<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Match-level expected goals (StatsBomb Open Data) where available — a
        // low-noise alternative to raw goals for the attack/defense strengths.
        // Only ~230 tournament matches are covered, so both columns are nullable
        // and the builders fall back to actual goals when xG is absent.
        Schema::table('matches', function (Blueprint $table) {
            $table->decimal('home_xg', 5, 3)->nullable()->after('away_score');
            $table->decimal('away_xg', 5, 3)->nullable()->after('home_xg');
        });
    }

    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn(['home_xg', 'away_xg']);
        });
    }
};
