<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedBigInteger('document_number_id')->nullable()->change();
            $table->integer('legacy_document_id')->nullable()->unique();
            $table->foreign('legacy_document_id')->references('id')->on('legacy_documents');
            $table->string('original_tracking_number', 15)->nullable()->index();
            $table->string('legacy_state', 16)->nullable()->index();
        });

        Schema::create('legacy_identity_mappings', function (Blueprint $table) {
            $table->integer('legacy_user_id')->primary();
            $table->foreign('legacy_user_id')->references('id')->on('legacy_users');
            $table->foreignId('user_id')->unique()->constrained();
            $table->string('state', 16);
        });

        Schema::create('legacy_log_resolutions', function (Blueprint $table) {
            $table->integer('legacy_log_id')->primary();
            $table->foreign('legacy_log_id')->references('id')->on('legacy_document_logs');
            $table->foreignId('document_id')->constrained();
        });

        Schema::create('legacy_operational_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('action', 40)->index();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('details');
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('documents')->whereNotNull('legacy_document_id')->exists()
            || DB::table('legacy_identity_mappings')->exists()) {
            throw new RuntimeException('Integrated records require a verified recovery plan before schema rollback.');
        }

        Schema::dropIfExists('legacy_operational_audits');
        Schema::dropIfExists('legacy_log_resolutions');
        Schema::dropIfExists('legacy_identity_mappings');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['legacy_document_id']);
            $table->dropUnique(['legacy_document_id']);
            $table->dropIndex(['original_tracking_number']);
            $table->dropIndex(['legacy_state']);
            $table->dropColumn(['legacy_document_id', 'original_tracking_number', 'legacy_state']);
            $table->unsignedBigInteger('document_number_id')->nullable(false)->change();
        });
    }
};
