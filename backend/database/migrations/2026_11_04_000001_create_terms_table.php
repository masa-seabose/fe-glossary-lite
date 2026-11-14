<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('reading');
            $table->string('english')->default('');
            $table->json('aliases');
            $table->string('category')->index();
            $table->text('description');
            $table->json('keywords');
            $table->string('status')->default('draft');
            $table->timestamps();
        });
        Schema::create('term_relations', function (Blueprint $table) {
            $table->foreignId('term_id')->constrained('terms')->cascadeOnDelete();
            $table->foreignId('related_term_id')->constrained('terms')->cascadeOnDelete();
            $table->primary(['term_id', 'related_term_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('term_relations');
        Schema::dropIfExists('terms');
    }
};
