<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('article_share_views', function (Blueprint $table): void {
            $table->boolean('revoked')->default(false);
        });
    }

    public function down(): void
    {
        DB::table('article_share_views')->where('revoked', true)->delete();
        Schema::table('article_share_views', function (Blueprint $table): void {
            $table->dropColumn('revoked');
        });
    }
};
