<?php

namespace Tests\Feature;

use App\Models\Term;
use App\Models\User;
use Database\Seeders\TermSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StrictAdminCsrf extends ValidateCsrfToken
{
    protected function runningUnitTests() { return false; }
}

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::forceCreate(['name' => '管理者', 'email' => 'editor@example.test', 'password' => 'TestPassword1234', 'is_admin' => true]);
    }

    private function payload(): array
    {
        return ['slug' => 'test-term', 'name' => 'テスト用語', 'reading' => 'てすとようご', 'english' => 'Test term',
            'aliases' => ['別名'], 'keywords' => ['検索語'], 'category' => 'テスト分野', 'description' => '用語の説明です。',
            'related' => [], 'status' => 'draft', 'review_status' => 'draft',
            'syllabus' => ['major' => ['number' => 4, 'name' => 'デジタル技術'], 'item' => 'プロセッサ']];
    }

    public function test_admin_navigation_is_only_disclosed_to_admins(): void
    {
        $this->getJson('/api/navigation')->assertOk()->assertExactJson(['admin_path' => null]);
        $this->getJson('/api/admin/session')->assertNotFound();
        $this->postJson('/api/admin/login')->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson('/api/navigation')
            ->assertOk()->assertExactJson(['admin_path' => null]);
        $this->actingAs($this->admin())->getJson('/api/navigation')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['admin_path' => '/'.config('admin.slug')]);
    }

    public function test_admin_api_requires_login_and_admin_role(): void
    {
        $this->getJson('/api/manage-0123456789abcdef0123456789abcdef/terms')->assertUnauthorized();
        $this->postJson('/api/manage-0123456789abcdef0123456789abcdef/terms', $this->payload())->assertUnauthorized();
        $this->seed(TermSeeder::class);
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/manage-0123456789abcdef0123456789abcdef/terms')->assertForbidden();
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/terms/register', $this->payload())->assertForbidden();
    }

    public function test_admin_can_login_change_password_and_logout(): void
    {
        $admin = $this->admin();
        $this->getJson('/api/manage-0123456789abcdef0123456789abcdef/session')->assertOk()->assertJsonPath('user', null)->assertJsonStructure(['csrf_token']);
        $this->postJson('/api/manage-0123456789abcdef0123456789abcdef/login', ['email' => $admin->email, 'password' => 'TestPassword1234'])
            ->assertOk()->assertJsonPath('user.email', $admin->email);
        $this->assertAuthenticatedAs($admin);
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/password', ['current_password' => 'TestPassword1234', 'password' => 'NewPassword12345', 'password_confirmation' => 'NewPassword12345'])->assertOk();
        $this->assertTrue(Hash::check('NewPassword12345', $admin->fresh()->password));
        $this->postJson('/api/manage-0123456789abcdef0123456789abcdef/logout')->assertOk()->assertJsonPath('user', null);
        $this->assertGuest();
        $this->getJson('/api/manage-0123456789abcdef0123456789abcdef/terms')->assertUnauthorized();
    }

    public function test_wrong_password_and_non_admin_login_are_rejected(): void
    {
        $admin = $this->admin();
        $this->postJson('/api/manage-0123456789abcdef0123456789abcdef/login', ['email' => $admin->email, 'password' => 'wrong'])->assertUnprocessable();
        $user = User::factory()->create(['password' => 'TestPassword1234']);
        $this->postJson('/api/manage-0123456789abcdef0123456789abcdef/login', ['email' => $user->email, 'password' => 'TestPassword1234'])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/manage-0123456789abcdef0123456789abcdef/login', ['email' => 'absent@example.test', 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson('/api/manage-0123456789abcdef0123456789abcdef/login', ['email' => 'absent@example.test', 'password' => 'wrong'])->assertStatus(429);
    }

    public function test_csrf_is_required_even_for_login(): void
    {
        $this->app->bind(ValidateCsrfToken::class, StrictAdminCsrf::class);
        $this->postJson('/api/manage-0123456789abcdef0123456789abcdef/login', ['email' => 'absent@example.test', 'password' => 'wrong'])->assertStatus(419);
    }

    public function test_edit_classification_relations_review_and_publication(): void
    {
        config(['search.include_drafts' => false]);
        $admin = $this->admin();
        $this->seed(TermSeeder::class);
        $input = $this->payload();
        $input['related'] = ['register', 'cpu'];
        $response = $this->actingAs($admin)->postJson('/api/manage-0123456789abcdef0123456789abcdef/terms', $input)->assertCreated()
            ->assertJsonPath('data.syllabus.major.number', 4)->assertJsonCount(2, 'data.related_terms');
        $this->getJson('/api/terms/test-term')->assertNotFound();
        $this->getJson('/api/manage-0123456789abcdef0123456789abcdef/terms/test-term')->assertOk();
        $input['expected_updated_at'] = $response->json('data.updated_at');
        $input['status'] = 'published';
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/terms/test-term', $input)->assertUnprocessable();
        $input['review_status'] = 'approved';
        $published = $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/terms/test-term', $input)->assertOk()
            ->assertJsonPath('data.status', 'published')->assertJsonPath('data.reviewed_by', $admin->id);
        $this->getJson('/api/terms/test-term')->assertOk();
        $this->postJson('/api/search', ['query' => '別名'])->assertOk()->assertJsonCount(1, 'data');
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/terms/test-term', $input)->assertStatus(409);
        $input['expected_updated_at'] = $published->json('data.updated_at');
        $input['status'] = 'draft'; $input['review_status'] = 'in_review'; $input['related'] = ['cpu'];
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/terms/test-term', $input)->assertOk()->assertJsonCount(1, 'data.related_terms')->assertJsonPath('data.reviewed_at', null);
        $this->getJson('/api/terms/test-term')->assertNotFound();
    }

    public function test_admin_list_includes_category_relation_count_and_review_publication_states(): void
    {
        $this->seed(TermSeeder::class);
        $this->actingAs($this->admin())->getJson('/api/manage-0123456789abcdef0123456789abcdef/terms?q=RISC')->assertOk()
            ->assertJsonPath('data.0.name', 'RISC')
            ->assertJsonPath('data.0.category', 'コンピュータ構成要素／プロセッサ')
            ->assertJsonPath('data.0.related_terms_count', 3)
            ->assertJsonPath('data.0.review_status', 'draft')
            ->assertJsonPath('data.0.status', 'draft');
        Term::where('slug', 'risc')->firstOrFail()->relatedTerms()->sync([]);
        $this->getJson('/api/manage-0123456789abcdef0123456789abcdef/terms?q=RISC')->assertOk()
            ->assertJsonPath('data.0.related_terms_count', 0);
    }

    public function test_invalid_relations_and_slug_changes_are_rejected(): void
    {
        $input = $this->payload();
        $this->actingAs($this->admin())->postJson('/api/manage-0123456789abcdef0123456789abcdef/terms', $input)->assertCreated();
        $input['expected_updated_at'] = Term::where('slug', 'test-term')->first()->updated_at->toISOString();
        $input['related'] = ['test-term'];
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/terms/test-term', $input)->assertUnprocessable();
        $input['related'] = ['missing'];
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/terms/test-term', $input)->assertUnprocessable();
        $input['related'] = []; $input['slug'] = 'changed';
        $this->putJson('/api/manage-0123456789abcdef0123456789abcdef/terms/test-term', $input)->assertUnprocessable();
    }

    public function test_seeding_does_not_overwrite_admin_edits_or_related_terms(): void
    {
        $this->seed(TermSeeder::class);
        $term = Term::where('slug', 'register')->firstOrFail();
        $term->update(['description' => '管理画面で編集した原稿']);
        $term->relatedTerms()->sync([]);
        $this->seed(TermSeeder::class);
        $this->assertSame('管理画面で編集した原稿', $term->fresh()->description);
        $this->assertCount(0, $term->fresh()->relatedTerms);
    }
}
