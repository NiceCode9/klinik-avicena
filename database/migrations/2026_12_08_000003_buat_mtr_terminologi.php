<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mtr_terminologi', function (Blueprint $table) {
            $table->id();
            $table->enum('sistem', ['kfa', 'loinc', 'snomed', 'ucum']);
            $table->string('kode', 50);
            $table->string('display', 500);
            $table->json('metadata')->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();

            $table->unique(['sistem', 'kode'], 'uk_mtr_terminologi');
            $table->index(['sistem', 'aktif'], 'idx_mtr_terminologi_sistem_aktif');
            $table->index(['sistem', 'display'], 'idx_mtr_terminologi_display');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mtr_terminologi');
    }
};
