<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->boolean('external_sharing')->nullable();
            $table->boolean('children_external_sharing')->nullable();
        });

        Schema::create('article_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender_email');
            $table->string('recipient_email');
            $table->char('token_hash', 64)->unique();
            $table->dateTime('created_at');
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('views')->default(0);
            $table->dateTime('first_viewed_at')->nullable();
            $table->dateTime('last_viewed_at')->nullable();
            $table->index(['article_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_shares');
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn(['external_sharing', 'children_external_sharing']);
        });
    }
};
