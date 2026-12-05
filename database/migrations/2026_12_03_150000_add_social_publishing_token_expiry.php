<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('social_publishing_pages', function (Blueprint $table): void {
            $table->timestamp('token_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('social_publishing_pages', function (Blueprint $table): void {
            $table->dropColumn('token_expires_at');
        });
    }
};
