<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('social_publishing_posts', function (Blueprint $table): void {
            $table->ulid('batch_id')->nullable()->index();
            $table->string('video_asset_id', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('social_publishing_posts', function (Blueprint $table): void {
            $table->dropIndex(['batch_id']);
            $table->dropColumn(['batch_id','video_asset_id']);
        });
    }
};
