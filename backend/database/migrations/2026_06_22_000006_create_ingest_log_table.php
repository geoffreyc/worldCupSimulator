<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingest_log', function (Blueprint $table) {
            $table->id();
            $table->string('source', 64)->index();
            $table->dateTime('last_fetched_at');
            $table->unsignedInteger('row_count')->default(0);
            $table->string('status', 16)->default('ok');
            $table->text('message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ingest_log');
    }
};
