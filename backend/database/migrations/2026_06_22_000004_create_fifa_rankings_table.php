<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fifa_rankings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->unsignedSmallInteger('rank');
            $table->decimal('total_points', 8, 2)->default(0);
            $table->string('confederation', 8)->nullable();
            $table->date('rank_date')->index();
            $table->timestamps();

            $table->unique(['team_id', 'rank_date'], 'fifa_rankings_natural_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fifa_rankings');
    }
};
