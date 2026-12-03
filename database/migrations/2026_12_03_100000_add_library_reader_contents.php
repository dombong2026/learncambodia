<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('library_items', function (Blueprint $table): void {
            $table->string('language', 100)->nullable();
            $table->unsignedInteger('page_count')->nullable();
            $table->json('reader_sections')->nullable();
        });
        Schema::create('library_audio_tracks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('library_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('editor_media')->restrictOnDelete();
            $table->unsignedSmallInteger('lesson');
            $table->unsignedSmallInteger('position');
            $table->string('title', 180);
            $table->timestamps();
            $table->unique(['library_item_id', 'lesson', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_audio_tracks');
        Schema::table('library_items', fn (Blueprint $table) => $table->dropColumn(['language', 'page_count', 'reader_sections']));
    }
};
