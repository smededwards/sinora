<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the idempotency ledger for client mutations.
     */
    public function up(): void
    {
        Schema::create('sync_mutations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mutation_id', 100);
            $table->string('type', 50);
            $table->json('payload');
            $table->timestamp('applied_at');
            $table->timestamps();
            $table->unique(['user_id', 'mutation_id']);
            $table->index(['user_id', 'updated_at']);
        });
    }

    /**
     * Remove the client mutation ledger.
     */
    public function down(): void
    {
        Schema::dropIfExists('sync_mutations');
    }
};
