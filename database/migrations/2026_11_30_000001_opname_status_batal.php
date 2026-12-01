<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apt_opname', function (Blueprint $table) {
            $table->timestamp('difinalkan_pada', 6)->nullable()->after('status');
        });

        DB::statement("ALTER TABLE apt_opname MODIFY status ENUM('draf','final','batal') NOT NULL DEFAULT 'draf'");
    }

    public function down(): void
    {
        if (DB::table('apt_opname')->where('status', 'batal')->exists()) {
            throw new RuntimeException('Rollback dibatalkan: ada opname berstatus batal. Arsipkan atau ubah datanya lebih dulu.');
        }

        DB::statement("ALTER TABLE apt_opname MODIFY status ENUM('draf','final') NOT NULL DEFAULT 'draf'");

        Schema::table('apt_opname', function (Blueprint $table) {
            $table->dropColumn('difinalkan_pada');
        });
    }
};
