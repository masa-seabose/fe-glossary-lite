<?php

namespace Tests\Feature;

use Database\Seeders\TermSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GlossaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['search.strategy' => 'baseline', 'search.include_drafts' => true, 'search.semantic_enabled' => false]);
        $this->seed(TermSeeder::class);
    }

    public function test_seed_is_repeatable_and_related_terms_are_available(): void
    {
        $this->seed(TermSeeder::class);
        $rows = json_decode(file_get_contents(base_path('../data/terms.json')), true);
        $this->assertDatabaseCount('terms', count($rows));
        $this->getJson('/api/terms/cots')->assertOk()->assertJsonCount(2, 'data.related_terms');
    }

    public function test_full_width_alias_and_sentence_search(): void
    {
        $this->postJson('/api/search', ['query' => 'ＣＯＴＳ'])->assertOk()->assertJsonPath('data.0.slug', 'cots')->assertJsonPath('data.0.match', 'exact');
        $this->postJson('/api/search', ['query' => '市販のソフトを購入したい'])->assertOk()->assertJsonPath('data.0.slug', 'cots');
    }

    public function test_exact_lookup_returns_only_matching_terms_and_skips_semantic_service(): void
    {
        config(['search.semantic_enabled' => true]);
        Http::fake();
        foreach (['RISC', 'risc', 'ＲＩＳＣ', '縮小命令セットコンピュータ', 'Reduced Instruction Set Computer'] as $query) {
            $this->postJson('/api/search', ['query' => $query])->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'risc')
                ->assertJsonPath('data.0.match', 'exact')->assertJsonPath('warning', null)
                ->assertJsonCount(3, 'data.0.related_terms');
        }
        Http::assertNothingSent();
    }

    public function test_empty_unknown_and_invalid_queries(): void
    {
        $this->postJson('/api/search', ['query' => '   '])->assertUnprocessable();
        $this->postJson('/api/search', ['query' => str_repeat('あ', 501)])->assertUnprocessable();
        $this->postJson('/api/search', ['query' => '明日の天気'])->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/terms/missing')->assertNotFound();
    }

    public function test_category_choices_and_search_scope(): void
    {
        $this->getJson('/api/categories')->assertOk()->assertJsonFragment(['ソフトウェア開発']);
        $this->postJson('/api/search', ['query' => 'COTS', 'category' => 'ソフトウェア開発'])
            ->assertOk()->assertJsonPath('data.0.slug', 'cots');
        $this->postJson('/api/search', ['query' => 'COTS', 'category' => 'コンピュータ構成要素／プロセッサ'])
            ->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/search', ['query' => 'COTS', 'category' => ['invalid']])
            ->assertUnprocessable();
        config(['search.include_drafts' => false]);
        $this->getJson('/api/categories')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_register_query_includes_related_names_without_descriptions(): void
    {
        $response = $this->postJson('/api/search', ['query' => 'レジスタについて教えてください']);
        $response->assertOk()->assertJsonPath('data.0.slug', 'register')
            ->assertJsonCount(4, 'data.0.related_terms');
        $related = $response->json('data.0.related_terms');
        $this->assertEqualsCanonicalizing(
            ['program-counter', 'index-register', 'base-register', 'stack-pointer'],
            array_column($related, 'slug')
        );
        foreach ($related as $term) {
            $this->assertSame(['slug', 'name'], array_keys($term));
        }
        \App\Models\Term::where('slug', 'register')->update(['status' => 'published']);
        config(['search.include_drafts' => false]);
        $this->postJson('/api/search', ['query' => 'レジスタ'])
            ->assertOk()->assertJsonCount(0, 'data.0.related_terms');
    }

    public function test_drafts_are_hidden_by_default(): void
    {
        config(['search.include_drafts' => false]);
        $this->getJson('/api/terms')->assertJsonCount(0, 'data');
        $this->getJson('/api/terms/cots')->assertNotFound();
        $this->postJson('/api/search', ['query' => 'COTS'])->assertJsonCount(0, 'data');
    }

    public function test_semantic_results_and_service_failure(): void
    {
        config(['search.semantic_enabled' => true]);
        Http::fake(['*' => Http::sequence()
            ->push(['results' => [['id' => 'cots', 'score' => 0.9], ['id' => 'missing', 'score' => 1]]])
            ->push([], 503)]);
        $this->postJson('/api/search', ['query' => '既存製品を活用したい'])->assertOk()->assertJsonPath('mode', 'hybrid')->assertJsonPath('data.0.slug', 'cots');
        $this->postJson('/api/search', ['query' => '市販のソフトを購入したい'])->assertOk()->assertJsonPath('mode', 'keyword')->assertJsonPath('data.0.slug', 'cots')->assertJsonPath('warning', fn ($value) => is_string($value));
    }
}
