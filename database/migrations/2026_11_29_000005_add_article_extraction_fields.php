<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add state fields for canonical article extraction.
     */
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->string('content_source')->default('feed')->after('content');
            $table->string('extraction_status')->default('pending')->after('content_source');
            $table->text('extraction_error')->nullable()->after('extraction_status');
            $table->timestamp('extracted_at')->nullable()->after('extraction_error');
        });
    }

    /**
     * Remove canonical article extraction state.
     */
    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn(['content_source', 'extraction_status', 'extraction_error', 'extracted_at']);
        });
    }
};
