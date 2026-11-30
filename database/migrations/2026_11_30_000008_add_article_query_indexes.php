<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add indexes for the reader's state filters and feed-scoped queues.
     */
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->index(['feed_id', 'id']);
            $table->index(['published_at', 'id']);
        });

        Schema::table('article_states', function (Blueprint $table): void {
            $table->index(['user_id', 'is_read']);
            $table->index(['user_id', 'is_saved']);
            $table->index(['user_id', 'downloaded_at']);
        });
    }

    /**
     * Remove the reader query indexes.
     */
    public function down(): void
    {
        Schema::table('article_states', function (Blueprint $table): void {
            $table->dropIndex('article_states_user_id_is_read_index');
            $table->dropIndex('article_states_user_id_is_saved_index');
            $table->dropIndex('article_states_user_id_downloaded_at_index');
        });

        Schema::table('articles', function (Blueprint $table): void {
            $table->dropIndex('articles_feed_id_id_index');
            $table->dropIndex('articles_published_at_id_index');
        });
    }
};
