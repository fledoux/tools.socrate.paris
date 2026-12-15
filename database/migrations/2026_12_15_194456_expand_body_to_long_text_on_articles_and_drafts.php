<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['articles', 'article_drafts'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->longText('body')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (DB::table($name)->whereRaw('LENGTH(body) > 16777215')->exists()) {
                throw new RuntimeException("Retour à MEDIUMTEXT impossible sans tronquer des contenus dans {$name}.");
            }
        }

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->mediumText('body')->nullable()->change();
            });
        }
    }
};
