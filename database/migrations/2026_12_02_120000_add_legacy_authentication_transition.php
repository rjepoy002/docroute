<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legacy_identity_mappings', function (Blueprint $table) {
            $table->boolean('legacy_login_enabled')->default(false)->index();
            $table->unsignedInteger('legacy_login_generation')->default(0);
            $table->dateTime('legacy_credential_migrated_at')->nullable();
            $table->dateTime('email_migrated_at')->nullable();
        });

        Schema::create('pending_transition_emails', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->char('token_hash', 64)->nullable();
            $table->dateTime('expires_at');
        });
    }

    public function down(): void
    {
        if (DB::table('legacy_identity_mappings')->where('legacy_login_enabled', true)
            ->orWhereNotNull('legacy_credential_migrated_at')->orWhereNotNull('email_migrated_at')->exists()) {
            throw new RuntimeException('Applied authentication transitions require an approved recovery plan.');
        }

        Schema::dropIfExists('pending_transition_emails');
        Schema::table('legacy_identity_mappings', function (Blueprint $table) {
            $table->dropIndex(['legacy_login_enabled']);
            $table->dropColumn(['legacy_login_enabled', 'legacy_login_generation', 'legacy_credential_migrated_at', 'email_migrated_at']);
        });
    }
};
