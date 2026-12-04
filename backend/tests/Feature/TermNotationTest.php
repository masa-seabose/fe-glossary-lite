<?php

namespace Tests\Feature;

use App\Models\Term;
use Database\Seeders\TermSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TermNotationTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_and_detail_include_readings_and_aliases(): void
    {
        $this->seed(TermSeeder::class);
        $term = Term::where('slug', 'register')->firstOrFail();
        $term->update([
            'aliases' => ['REG', 'レジスター'],
            'abbreviation_readings' => ['REG' => 'あーるいーじー'],
            'status' => 'published', 'review_status' => 'approved',
        ]);
        $this->postJson('/api/search', ['query' => 'REG'])->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reading', $term->reading)
            ->assertJsonPath('data.0.aliases.0', 'REG')
            ->assertJsonPath('data.0.abbreviation_readings.REG', 'あーるいーじー');
        $this->getJson('/api/terms/register')->assertOk()
            ->assertJsonPath('data.abbreviation_readings.REG', 'あーるいーじー');
    }
}
