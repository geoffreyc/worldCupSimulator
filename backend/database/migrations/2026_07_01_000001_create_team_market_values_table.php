<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dated national-team squad market value (top-N players by nationality),
        // sourced from the free dcaribou/transfermarkt-datasets raw data. Stored
        // as a timeline so predictions can read the value AS OF a match date
        // (point-in-time / leak-free), the same way FIFA rankings are.
        Schema::create('team_market_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->date('as_of_date');
            $table->unsignedBigInteger('squad_value_eur');   // sum of top-N squad values, EUR
            $table->unsignedSmallInteger('players_counted')->default(0);
            $table->timestamps();

            $table->unique(['team_id', 'as_of_date']);
            $table->index('as_of_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_market_values');
    }
};
