<?php

namespace Tests\Feature;

use App\Models\Term;
use App\Models\User;
use Database\Seeders\TermSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TripleSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TermSeeder::class);
        config(['search.semantic_enabled' => true, 'search.strategy' => 'triple', 'search.include_drafts' => false]);
    }


    public function test_triple_search_preserves_all_selected_candidates_without_display_truncation(): void
    {
        config(['search.include_drafts' => true]);
        $hits = Term::orderBy('slug')->take(12)->get()->map(fn ($term) => [
            'id' => $term->slug, 'score' => .03, 'sources' => ['ruri'],
            'source_scores' => ['ruri' => .9], 'selection_reasons' => ['semantic_near_best'],
        ])->all();
        Http::fake(['*/search/triple' => Http::response([
            'results' => $hits, 'engines' => ['ruri' => ['status' => 'ok']], 'degraded' => false,
        ])]);
        $this->postJson('/api/search', ['query' => '複数の有力な候補を確認する質問'])
            ->assertOk()->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.selection_reasons.0', 'semantic_near_best');
    }


    public function test_category_switch_shares_only_published_corpus_and_filters_results(): void
    {
        Term::whereIn('slug', ['cpu', 'cots'])->update(['status' => 'published', 'review_status' => 'approved']);
        Http::fake(['*/search/triple' => Http::response([
            'results' => [['id' => 'cpu', 'score' => .03], ['id' => 'cots', 'score' => .02]],
            'engines' => [], 'degraded' => false,
        ])]);
        foreach (['cpu', 'cots'] as $slug) {
            $term = Term::where('slug', $slug)->firstOrFail();
            $this->postJson('/api/search', ['query' => '文章による質問', 'category' => $term->category])
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', $slug);
        }
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => count($request['documents']) === 2 && $request['allowed_ids'] === ['cpu']);
        Http::assertSent(fn ($request) => count($request['documents']) === 2 && $request['allowed_ids'] === ['cots']);
    }

    private function response(bool $degraded = false): array
    {
        return ['results' => [
            ['id' => 'register', 'score' => .048, 'sources' => ['ruri', 'bm25', 'softmatcha2'], 'source_scores' => ['ruri' => .9, 'bm25' => 2, 'softmatcha2' => .95]],
            ['id' => 'cpu', 'score' => .01, 'sources' => ['bm25']],
        ], 'engines' => ['ruri' => ['status' => 'ok'], 'bm25' => ['status' => 'ok'], 'softmatcha2' => ['status' => $degraded ? 'unavailable' : 'ok']], 'degraded' => $degraded];
    }

    public function test_public_search_keeps_hidden_terms_out_and_preserves_exact_lookup(): void
    {
        Term::where('slug', 'register')->update(['status' => 'published', 'review_status' => 'approved']);
        Http::fake(['*/search/triple' => Http::response($this->response())]);
        $this->postJson('/api/search', ['query' => '高速な一時記憶場所'])->assertOk()->assertJsonPath('mode', 'triple')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'register');
        Http::assertSent(fn ($request) => count($request['documents']) === 1 && $request['documents'][0]['id'] === 'register');
        $this->postJson('/api/search', ['query' => 'レジスタ'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.match', 'exact');
        Http::assertSentCount(1);
    }

    public function test_private_comparison_requires_admin_and_can_evaluate_drafts(): void
    {
        $this->postJson('/api/manage-0123456789abcdef0123456789abcdef/search-comparison', ['query' => '一時記憶場所'])->assertUnauthorized();
        $admin = User::forceCreate(['name' => '管理者', 'email' => 'experiment@example.test', 'password' => 'TestPassword1234', 'is_admin' => true]);
        Http::fake(['*/search/triple' => Http::response($this->response()), '*/search' => Http::response(['results' => [['id' => 'register', 'score' => .9]]])]);
        $this->actingAs($admin)->postJson('/api/manage-0123456789abcdef0123456789abcdef/search-comparison', ['query' => '一時記憶場所'])->assertOk()
            ->assertJsonPath('baseline.data.0.slug', 'register')->assertJsonPath('triple.data.0.slug', 'register');
        $this->postJson('/api/search', ['query' => '一時記憶場所'])->assertJsonCount(0, 'data');
    }

    public function test_partial_service_failure_is_visible(): void
    {
        config(['search.include_drafts' => true]);
        Http::fake(['*/search/triple' => Http::response($this->response(true))]);
        $this->postJson('/api/search', ['query' => '一時記憶場所'])->assertOk()
            ->assertJsonPath('mode', 'partial-hybrid')->assertJsonPath('warning', fn ($value) => is_string($value));
    }
}
