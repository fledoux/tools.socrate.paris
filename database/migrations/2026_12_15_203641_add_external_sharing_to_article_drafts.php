<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_drafts', function (Blueprint $table): void {
            $table->boolean('external_sharing')->nullable();
            $table->boolean('children_external_sharing')->nullable();
        });

        $article = DB::table('articles')->whereColumn('articles.id', 'article_drafts.article_id');
        DB::table('article_drafts')->whereNotNull('article_id')->update([
            'external_sharing' => (clone $article)->select('external_sharing'),
            'children_external_sharing' => $article->select('children_external_sharing'),
        ]);
    }

    public function down(): void
    {
        Schema::table('article_drafts', function (Blueprint $table): void {
            $table->dropColumn(['external_sharing', 'children_external_sharing']);
        });
    }
};
