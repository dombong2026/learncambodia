<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->string('template_key', 64);
            $table->string('locale', 8);
            $table->text('subject');
            $table->text('header_html');
            $table->text('body_html');
            $table->text('footer_html');
            $table->timestamps();
            $table->primary(['template_key', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_templates');
    }
};
