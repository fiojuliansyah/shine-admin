<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** PT yang boleh dilihat akun Direksi di Dashboard Direksi. */
    public function up(): void
    {
        Schema::create('director_companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id')->index();
            $table->timestamps();
            $table->unique(['user_id', 'company_id']);
        });

        // Role Direksi (dipakai menu Direksi & Dashboard Direksi)
        \Spatie\Permission\Models\Role::findOrCreate('Direksi', 'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('director_companies');
    }
};
