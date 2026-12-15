<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_share_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_share_id')->constrained()->cascadeOnDelete();
            $table->dateTime('viewed_at');
            $table->index(['article_share_id', 'viewed_at']);
        });

        foreach (['first_viewed_at' => 1, 'last_viewed_at' => 2] as $column => $minimumViews) {
            DB::table('article_share_views')->insertUsing(
                ['article_share_id', 'viewed_at'],
                DB::table('article_shares')->select('id', $column)->where('views', '>=', $minimumViews)->whereNotNull($column)
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('article_share_views');
    }
};
