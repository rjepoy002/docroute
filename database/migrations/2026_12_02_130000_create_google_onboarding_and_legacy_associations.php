<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_record_associations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->integer('legacy_user_id');
            $table->foreign('legacy_user_id')->references('legacy_user_id')->on('legacy_identity_mappings')->restrictOnDelete();
            $table->foreignId('reserved_user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->integer('reserved_legacy_user_id')->nullable()->unique();
            $table->foreign('reserved_legacy_user_id', 'legacy_association_reserved_legacy_fk')->references('legacy_user_id')->on('legacy_identity_mappings')->restrictOnDelete();
            $table->foreignId('authorized_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 16);
            $table->text('evidence');
            $table->dateTime('linked_at');
            $table->dateTime('unlinked_at')->nullable();
            $table->index(['user_id', 'status']);
        });

        Schema::create('google_onboarding_requests', function (Blueprint $table) {
            $table->id();
            $table->string('google_subject')->unique();
            $table->string('email')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->integer('legacy_user_id')->nullable();
            $table->foreign('legacy_user_id')->references('id')->on('legacy_users')->restrictOnDelete();
            $table->json('profile');
            $table->string('status', 16)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('legacy_record_associations')->exists() || DB::table('google_onboarding_requests')->exists()) {
            throw new RuntimeException('Existing onboarding decisions require a recovery plan before rollback.');
        }
        Schema::dropIfExists('google_onboarding_requests');
        Schema::dropIfExists('legacy_record_associations');
    }
};
