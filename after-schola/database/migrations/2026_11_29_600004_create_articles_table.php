<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 180)->unique();
            $table->string('title', 180);
            $table->string('category', 40)->default('coding');
            $table->string('excerpt', 400);
            $table->longText('content');
            $table->string('cover_image_url', 500)->nullable();
            $table->unsignedSmallInteger('read_minutes')->default(4);
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'published_at'], 'articles_status_pub_idx');
            $table->index(['category', 'status'], 'articles_cat_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
