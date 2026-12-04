<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terms', function (Blueprint $table) {
            // Stable ID from the term ledger, e.g. FE-0001. Existing terms may be unmapped.
            $table->string('external_id', 64)->nullable()->unique();
            // Map each abbreviation to its reading; not a positional list.
            $table->json('abbreviation_readings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('terms', function (Blueprint $table) {
            $table->dropUnique('terms_external_id_unique');
            $table->dropColumn(['external_id', 'abbreviation_readings']);
        });
    }
};
