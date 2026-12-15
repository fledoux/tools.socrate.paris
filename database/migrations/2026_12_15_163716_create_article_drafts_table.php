<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('article_version')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('articles')->nullOnDelete();
            $table->string('title');
            $table->mediumText('body')->nullable();
            $table->json('applications');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['user_id', 'article_id']);
        });
    }
};
