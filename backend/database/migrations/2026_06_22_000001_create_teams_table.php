<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('code', 3)->nullable()->unique();   // FIFA 3-letter code
            $table->string('name')->unique();                  // canonical name
            $table->json('aliases')->nullable();               // alternate spellings across sources
            $table->string('confederation', 8)->nullable();    // UEFA, CONMEBOL, ...
            $table->string('flag_emoji', 16)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teams');
    }
};
