<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('legacy_record_associations')->whereIn('status', ['confirmed', 'linked'])
            ->where(fn ($q) => $q->whereNull('reserved_user_id')->orWhereNull('reserved_legacy_user_id')
                ->orWhereColumn('user_id', '!=', 'reserved_user_id')->orWhereColumn('legacy_user_id', '!=', 'reserved_legacy_user_id'))->exists()) {
            throw new RuntimeException('Active legacy associations require reconciliation before migration.');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('association_reset_version')->default(0);
        });
        Schema::create('legacy_link_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('association_id')->constrained('legacy_record_associations');
            $table->integer('legacy_user_id');
            $table->foreignId('historical_user_id')->constrained('users');
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('holder_id')->constrained('users');
            $table->json('submitted_profile');
            $table->string('status', 16)->index();
            $table->unsignedInteger('attempts')->default(1);
            $table->dateTime('first_detected_at');
            $table->dateTime('last_detected_at');
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users');
            $table->string('resolution_method', 30)->nullable();
            $table->text('reason')->nullable();
            $table->unique(['association_id', 'requester_id']);
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        DB::transaction(function () {
            $inactive = DB::table('legacy_record_associations')->whereIn('status', ['unlinked', 'unconfirmed', 'revoked'])
                ->where(fn ($q) => $q->whereNotNull('reserved_user_id')->orWhereNotNull('reserved_legacy_user_id'));
            foreach ((clone $inactive)->lockForUpdate()->get() as $association) {
                DB::table('legacy_operational_audits')->insert([
                    'action' => 'legacy.reservation_released', 'subject_id' => $association->user_id,
                    'details' => json_encode(['association_id' => $association->id, 'legacy_user_id' => $association->legacy_user_id,
                        'previous_status' => $association->status, 'method' => 'reservation_migration'], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }
            $inactive->update(['reserved_user_id' => null, 'reserved_legacy_user_id' => null]);
        });
    }
};
