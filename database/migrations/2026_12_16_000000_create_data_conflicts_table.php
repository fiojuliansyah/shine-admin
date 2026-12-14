<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Data bentrok dari import (mis. Import Data Pegawai) yang diselesaikan admin di menu Validasi Data. */
    public function up(): void
    {
        Schema::create('data_conflicts', function (Blueprint $table) {
            $table->id();
            $table->string('source', 50)->default('import_pegawai');
            $table->string('file_name')->nullable();
            $table->unsignedInteger('row_number')->nullable();
            $table->string('type', 40);               // email_nik_split | email_taken
            $table->string('employee_name')->nullable();
            $table->string('employee_nik')->nullable();
            $table->string('email')->nullable();
            $table->json('payload');                  // data baris file (siap diterapkan)
            $table->unsignedBigInteger('email_user_id')->nullable();
            $table->unsignedBigInteger('nik_user_id')->nullable();
            $table->text('message')->nullable();
            $table->string('status', 20)->default('pending'); // pending | resolved | ignored
            $table->string('resolution', 40)->nullable();
            $table->text('resolution_note')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_conflicts');
    }
};
