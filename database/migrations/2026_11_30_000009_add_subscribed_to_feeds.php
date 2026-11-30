<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the reversible subscription state to feeds.
     */
    public function up(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->boolean('subscribed')->default(true)->after('xml_url');
            $table->index('subscribed');
        });
    }

    /**
     * Remove the subscription state from feeds.
     */
    public function down(): void
    {
        Schema::table('feeds', function (Blueprint $table): void {
            $table->dropIndex(['subscribed']);
            $table->dropColumn('subscribed');
        });
    }
};
