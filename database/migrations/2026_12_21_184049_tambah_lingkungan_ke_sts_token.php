<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Token disimpan per lingkungan (sandbox/production) agar pergantian
     * SATUSEHAT_ENV tidak memakai token lingkungan lain yang masih berlaku.
     * Baris lama tanpa lingkungan diperlakukan sebagai lingkungan aktif
     * oleh TokenSatuSehatService (tidak dimigrasi di sini).
     */
    public function up(): void
    {
        Schema::table('sts_token', function (Blueprint $table) {
            $table->string('lingkungan', 20)->nullable()->after('token');
            $table->index('lingkungan', 'idx_sts_token_lingkungan');
        });
    }

    public function down(): void
    {
        Schema::table('sts_token', function (Blueprint $table) {
            $table->dropIndex('idx_sts_token_lingkungan');
            $table->dropColumn('lingkungan');
        });
    }
};
