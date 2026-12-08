<?php

namespace Tests\Feature;

use App\Models\Term;
use App\Models\User;
use App\Services\SearchSettings;
use Database\Seeders\TermSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SearchSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::forceCreate(['name' => '管理者', 'email' => 'settings@example.test', 'password' => 'TestPassword1234', 'is_admin' => true]);
    }

    public function test_settings_require_admin_login(): void
    {
        $this->getJson('/api/manage-0123456789abcdef0123456789abcdef/search-settings')->assertUnauthorized();
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/search-settings', ['strategy' => 'triple'])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->putJson('/api/manage-0123456789abcdef0123456789abcdef/search-settings', ['strategy' => 'triple'])->assertForbidden();
    }

    public function test_save_persists_selection_and_environment_only_supplies_initial_default(): void
    {
        config(['search.strategy' => 'baseline']);
        $admin = $this->admin();
        $this->actingAs($admin)->getJson('/api/manage-0123456789abcdef0123456789abcdef/search-settings')->assertOk()->assertJsonPath('data.strategy', 'baseline');
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/search-settings', ['strategy' => 'triple'])->assertOk()->assertJsonPath('data.strategy', 'triple');
        $this->assertDatabaseHas('search_settings', ['id' => 1, 'strategy' => 'triple', 'updated_by' => $admin->id]);
        config(['search.strategy' => 'baseline']);
        $this->getJson('/api/manage-0123456789abcdef0123456789abcdef/search-settings')->assertJsonPath('data.strategy', 'triple');
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/search-settings', ['strategy' => 'invalid'])->assertUnprocessable();
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/search-settings', ['strategy' => 'baseline'])->assertOk()->assertJsonPath('data.strategy', 'baseline');
    }

    public function test_next_search_uses_saved_setting_without_restart(): void
    {
        $this->seed(TermSeeder::class);
        Term::where('slug', 'register')->update(['status' => 'published', 'review_status' => 'approved']);
        config(['search.semantic_enabled' => true, 'search.include_drafts' => false]);
        Http::fake([
            '*/search' => Http::response(['results' => [['id' => 'register', 'score' => .9]]]),
            '*/search/triple' => Http::response(['results' => [['id' => 'register', 'score' => .04]], 'engines' => [], 'degraded' => false]),
        ]);
        $admin = $this->admin();
        $settings = app(SearchSettings::class);
        $settings->save('baseline', $admin->id);
        $this->postJson('/api/search', ['query' => '高速な一時記憶場所'])->assertOk()->assertJsonPath('mode', 'hybrid');
        $settings->save('triple', $admin->id);
        $this->postJson('/api/search', ['query' => '高速な一時記憶場所'])->assertOk()->assertJsonPath('mode', 'triple');
        $this->postJson('/api/search', ['query' => 'レジスタ'])->assertOk()->assertJsonPath('data.0.match', 'exact')->assertJsonCount(1, 'data');
    }
}
