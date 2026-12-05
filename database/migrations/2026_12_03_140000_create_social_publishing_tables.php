<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('social_publishing_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 20);
            $table->string('page_id', 40);
            $table->string('name', 255);
            $table->text('access_token')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['provider', 'page_id']);
        });
        Schema::create('social_publishing_posts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('social_publishing_page_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->json('photos')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->string('status', 24)->default('draft')->index();
            $table->string('remote_id', 100)->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('social_publishing_posts');
        Schema::dropIfExists('social_publishing_pages');
    }
};
