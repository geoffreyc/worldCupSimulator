<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wc2026_groups', function (Blueprint $table) {
            $table->id();
            $table->char('group_letter', 1)->index();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->unsignedTinyInteger('seed_position'); // 1..4 pot/position within group
            $table->timestamps();

            $table->unique(['group_letter', 'team_id'], 'wc_groups_unique');
        });

        Schema::create('wc2026_fixtures', function (Blueprint $table) {
            $table->id();
            $table->string('stage', 16);                 // group, R32, R16, QF, SF, third, final
            $table->char('group_letter', 1)->nullable();
            $table->foreignId('home_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('away_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('home_placeholder')->nullable(); // e.g. "Winner Group A" for knockouts
            $table->string('away_placeholder')->nullable();
            $table->dateTime('kickoff')->nullable();
            $table->string('venue')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wc2026_fixtures');
        Schema::dropIfExists('wc2026_groups');
    }
};
