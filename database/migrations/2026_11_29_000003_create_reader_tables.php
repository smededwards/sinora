<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('feeds', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('xml_url', 768)->unique();
            $table->string('html_url', 768)->nullable();
            $table->string('format')->nullable();
            $table->timestamp('last_fetched_at')->nullable();
            $table->unsignedSmallInteger('failure_count')->default(0);
            $table->string('health_status')->default('unknown');
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('feed_tag', function (Blueprint $table) {
            $table->foreignId('feed_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['feed_id', 'tag_id']);
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feed_id')->constrained()->cascadeOnDelete();
            $table->string('guid');
            $table->string('title');
            $table->string('url', 768);
            $table->text('author')->nullable();
            $table->longText('content')->nullable();
            $table->string('image_url', 768)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['feed_id', 'guid']);
            $table->index(['published_at']);
        });

        Schema::create('article_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_read')->default(false);
            $table->boolean('is_saved')->default(false);
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'article_id']);
        });

        Schema::create('captures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('url', 768);
            $table->string('url_hash', 64);
            $table->string('title')->nullable();
            $table->string('status')->default('queued');
            $table->timestamps();
            $table->unique(['user_id', 'url_hash']);
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('captures');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('article_states');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('feed_tag');
        Schema::dropIfExists('feeds');
        Schema::dropIfExists('tags');
    }
};
