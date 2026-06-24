<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shootouts', function (Blueprint $table) {
            $table->id();
            $table->date('match_date')->index();
            $table->foreignId('home_team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('away_team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('winner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->timestamps();

            $table->unique(['match_date', 'home_team_id', 'away_team_id'], 'shootouts_natural_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shootouts');
    }
};
