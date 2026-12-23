<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Akun nonaktif tidak bisa login (web manage, portal pelamar, API mobile). */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('is_employee')->index();
            $table->timestamp('deactivated_at')->nullable()->after('is_active');
            $table->unsignedBigInteger('deactivated_by')->nullable()->after('deactivated_at');
            $table->string('deactivation_reason')->nullable()->after('deactivated_by');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
            $table->dropColumn(['is_active', 'deactivated_at', 'deactivated_by', 'deactivation_reason']);
        });
    }
};
