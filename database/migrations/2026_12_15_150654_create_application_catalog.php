<?php

use Database\Seeders\ApplicationSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['agencies', 'application_categories'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('name')->unique();
            });
        }
        Schema::create('applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->constrained('application_categories')->restrictOnDelete();
            $table->string('name');
            $table->string('description');
            foreach (['details', 'url', 'documentation'] as $field) {
                $table->text($field)->nullable();
            }
            $table->mediumText('logo')->nullable();
            $table->boolean('favicon')->default(false);
            $table->string('visibility')->default('personal');
            $table->string('status')->default('published');
            $table->boolean('active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index(['visibility', 'status', 'active']);
        });
        foreach (['agency_user' => ['agency', 'user'], 'agency_application' => ['agency', 'application'], 'application_group' => ['application', 'group'], 'application_favorites' => ['user', 'application'], 'application_article' => ['application', 'article']] as $name => [$first,$second]) {
            Schema::create($name, function (Blueprint $table) use ($first, $second, $name): void {
                $table->foreignId($first.'_id')->constrained()->cascadeOnDelete();
                if ($second === 'article') {
                    $table->unsignedBigInteger('article_id');
                } else {
                    $table->foreignId($second.'_id')->constrained()->cascadeOnDelete();
                }
                $table->primary([$first.'_id', $second.'_id']);
                if ($name === 'application_favorites') {
                    $table->unsignedInteger('position');
                }
            });
        }
        foreach (['application_decisions', 'application_audits'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('action');
                $table->timestamp('created_at');
                if ($name === 'application_decisions') {
                    $table->string('name');
                    $table->text('reason')->nullable();
                } else {
                    $table->string('target');
                    $table->unsignedBigInteger('target_id');
                }
            });
        }
        (new ApplicationSeeder)->run();
    }
};
