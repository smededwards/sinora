<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the client timestamp used to resolve offline state conflicts.
     */
    public function up(): void
    {
        Schema::table('article_states', function (Blueprint $table): void {
            $table->timestamp('client_updated_at')->nullable()->after('downloaded_at');
            $table->index(['user_id', 'client_updated_at']);
        });
    }

    /**
     * Remove the client conflict-resolution timestamp.
     */
    public function down(): void
    {
        Schema::table('article_states', function (Blueprint $table): void {
            $table->dropIndex('article_states_user_id_client_updated_at_index');
            $table->dropColumn('client_updated_at');
        });
    }
};
