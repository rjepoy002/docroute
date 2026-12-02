<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $trackingCollation = Schema::getConnection()->getDriverName() === 'sqlite' ? 'NOCASE' : 'utf8mb4_general_ci';

        Schema::create('legacy_users', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->integer('id')->primary();
            $table->string('name', 100);
            foreach (['fname', 'mname', 'lname', 'designation'] as $column) {
                $table->string($column, 50);
            }
            $table->string('department', 25)->index();
            $table->string('username', 25);
            $table->string('paleco_username', 100)->nullable();
            $table->integer('paleco_user_id')->nullable();
            $table->string('type', 25)->nullable();
            $table->string('status', 25)->nullable();
            $table->integer('isgroup');
            $table->dateTime('datecreated')->nullable();
            $table->index(['lname', 'fname']);
        });

        Schema::create('legacy_documents', function (Blueprint $table) use ($trackingCollation) {
            $table->engine = 'InnoDB';
            $table->integer('id')->primary();
            $table->string('id_track', 15)->collation($trackingCollation)->index();
            $table->string('title', 150);
            $table->string('description', 500);
            $table->integer('author')->index();
            $table->dateTime('datecreated')->index();
            $table->string('status', 25);
            $table->boolean('tracking_conflict');
            $table->index(['status', 'datecreated']);
        });

        Schema::create('legacy_document_logs', function (Blueprint $table) use ($trackingCollation) {
            $table->engine = 'InnoDB';
            $table->integer('id')->primary();
            $table->string('id_track', 15)->collation($trackingCollation);
            $table->integer('sender');
            $table->string('temp_department', 25)->nullable();
            $table->integer('receiver');
            $table->string('status', 25);
            $table->dateTime('date');
            $table->string('remarks', 500)->nullable();
            $table->integer('legacy_document_id')->nullable();
            $table->foreign('legacy_document_id')->references('id')->on('legacy_documents');
            $table->string('match_status', 10);
            $table->index(['legacy_document_id', 'date', 'id'], 'legacy_logs_document_timeline');
            $table->index(['match_status', 'id_track', 'date', 'id'], 'legacy_logs_exception_timeline');
        });

        Schema::create('legacy_import_runs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->char('fingerprint', 64);
            $table->string('status', 16);
            $table->json('counts');
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->index(['status', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_document_logs');
        Schema::dropIfExists('legacy_documents');
        Schema::dropIfExists('legacy_users');
        Schema::dropIfExists('legacy_import_runs');
    }
};
