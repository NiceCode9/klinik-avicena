<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE apt_opname MODIFY status ENUM('draf','final','batal') NOT NULL DEFAULT 'draf'");
    }

    public function down(): void
    {
        DB::table('apt_opname')->where('status', 'batal')->update(['status' => 'draf']);
        DB::statement("ALTER TABLE apt_opname MODIFY status ENUM('draf','final') NOT NULL DEFAULT 'draf'");
    }
};
