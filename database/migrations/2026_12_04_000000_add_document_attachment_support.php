<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('document_type', 32)->nullable();
            $table->string('priority', 16)->default('Normal');
            $table->uuid('creation_token')->nullable();
            $table->unique(['created_by', 'creation_token']);
        });

        Schema::create('document_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('original_filename');
            $table->string('storage_path')->unique();
            $table->string('mime_type', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->string('source', 16);
            $table->unsignedInteger('display_order');
            $table->timestamp('created_at');
            $table->unique(['document_id', 'display_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_attachments');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropUnique(['created_by', 'creation_token']);
            $table->dropColumn(['document_type', 'priority', 'creation_token']);
        });
    }
};
