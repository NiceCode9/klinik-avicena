<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mtr_obat', function (Blueprint $table) {
            $table->decimal('margin_persen', 5, 2)->nullable()->after('golongan')
                ->comment('margin harga jual per obat, 0-100 (D47)');
        });

        Schema::table('apt_stok_batch', function (Blueprint $table) {
            $table->dropColumn('harga_jual');
        });
    }

    public function down(): void
    {
        Schema::table('apt_stok_batch', function (Blueprint $table) {
            $table->decimal('harga_jual', 15, 2)->default(0)->after('harga_beli');
        });

        Schema::table('mtr_obat', function (Blueprint $table) {
            $table->dropColumn('margin_persen');
        });
    }
};
