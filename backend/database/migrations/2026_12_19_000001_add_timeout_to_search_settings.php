<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('search_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('timeout_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('search_settings', function (Blueprint $table) {
            $table->dropColumn('timeout_seconds');
        });
    }
};
