<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table): void {
            $table->boolean('knowledge_only')->default(false);
        });

        foreach (['article', 'article_draft'] as $type) {
            Schema::create($type.'_group', function (Blueprint $table) use ($type): void {
                $table->foreignId($type.'_id')->constrained()->cascadeOnDelete();
                $table->foreignId('group_id')->constrained()->restrictOnDelete();
                $table->primary([$type.'_id', 'group_id']);
            });
        }
    }
};
