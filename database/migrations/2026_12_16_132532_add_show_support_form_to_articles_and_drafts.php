<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['articles', 'article_drafts'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('show_support_form')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['articles', 'article_drafts'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('show_support_form');
            });
        }
    }
};
