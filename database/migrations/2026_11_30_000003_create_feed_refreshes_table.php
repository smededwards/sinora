<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the feed refresh history table.
     */
    public function up(): void
    {
        Schema::create('feed_refreshes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feed_id')->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->unsignedInteger('articles_count')->default(0);
            $table->text('error')->nullable();
            $table->boolean('retryable')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['feed_id', 'created_at']);
            $table->index(['feed_id', 'status']);
        });
    }

    /**
     * Remove the feed refresh history table.
     */
    public function down(): void
    {
        Schema::dropIfExists('feed_refreshes');
    }
};
