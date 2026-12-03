<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_routing_projections', function (Blueprint $table) {
            $table->foreignId('document_id')->primary()->constrained()->restrictOnDelete();
            $table->integer('legacy_document_id')->unique();
            $table->foreign('legacy_document_id')->references('id')->on('legacy_documents')->restrictOnDelete();
            foreach (['sender_id', 'holder_id'] as $column) {
                $table->integer($column)->nullable();
                $table->foreign($column)->references('id')->on('legacy_users')->restrictOnDelete();
            }
            foreach (['assignment_log_id', 'receipt_log_id', 'terminal_log_id'] as $column) {
                $table->integer($column)->nullable();
                $table->foreign($column)->references('id')->on('legacy_document_logs')->restrictOnDelete();
            }
            $table->string('state', 12);
            $table->string('unresolved_reason', 40)->nullable();
            $table->json('evidence');
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->foreignId('native_route_id')->nullable()->constrained('document_routes')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedSmallInteger('reconstruction_version')->default(1);
            $table->timestamps();
            $table->index(['holder_id', 'state', 'document_id']);
            $table->index(['sender_id', 'state', 'document_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('legacy_routing_projections')->where('version', '>', 1)->exists()) {
            throw new RuntimeException('Preserve actual continuation actions before rolling back this table.');
        }

        Schema::dropIfExists('legacy_routing_projections');
    }
};
