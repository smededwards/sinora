<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add an index for scheduled idempotency-ledger cleanup.
     */
    public function up(): void
    {
        Schema::table('sync_mutations', function (Blueprint $table): void {
            $table->index('applied_at');
        });
    }

    /**
     * Remove the idempotency-ledger cleanup index.
     */
    public function down(): void
    {
        Schema::table('sync_mutations', function (Blueprint $table): void {
            $table->dropIndex('sync_mutations_applied_at_index');
        });
    }
};
