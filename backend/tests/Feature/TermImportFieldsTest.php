<?php

namespace Tests\Feature;

use App\Models\Term;
use Database\Seeders\TermSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TermImportFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_terms_can_remain_unmapped_and_readings_round_trip(): void
    {
        $this->seed(TermSeeder::class);
        $this->assertSame(46, Term::whereNull('external_id')->count());
        $term = Term::firstOrFail();
        $term->update([
            'external_id' => 'FE-0001',
            'abbreviation_readings' => ['DDD' => 'でぃーでぃーでぃー', 'CI' => 'しーあい'],
        ]);
        $term->refresh();
        $this->assertSame('FE-0001', $term->external_id);
        $this->assertSame(['DDD' => 'でぃーでぃーでぃー', 'CI' => 'しーあい'], $term->abbreviation_readings);
    }

    public function test_listing_id_must_be_unique(): void
    {
        $this->seed(TermSeeder::class);
        $terms = Term::take(2)->get();
        $terms[0]->update(['external_id' => 'FE-0001']);
        $this->expectException(QueryException::class);
        $terms[1]->update(['external_id' => 'FE-0001']);
    }

    public function test_migration_rollback_and_reapply_preserve_existing_term_data(): void
    {
        $this->seed(TermSeeder::class);
        $before = Term::orderBy('id')->get()->map->only(['id', 'name', 'description', 'aliases'])->all();
        $migration = require database_path('migrations/2026_11_18_000001_add_import_fields_to_terms_table.php');
        try {
            $migration->down();
            $this->assertFalse(Schema::hasColumn('terms', 'external_id'));
            $this->assertFalse(Schema::hasColumn('terms', 'abbreviation_readings'));
            $this->assertSame($before, Term::orderBy('id')->get()->map->only(['id', 'name', 'description', 'aliases'])->all());
        } finally {
            $migration->up();
        }
        $this->assertTrue(Schema::hasColumn('terms', 'external_id'));
        $this->assertTrue(Schema::hasColumn('terms', 'abbreviation_readings'));
        $this->assertSame(46, Term::whereNull('external_id')->count());
    }
}
