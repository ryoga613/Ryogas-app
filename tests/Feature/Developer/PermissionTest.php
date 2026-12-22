<?php

namespace Tests\Feature\Developer;

use App\Enums\CompanyStatus;
use App\Models\BlockedEmail;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

// 開発者の画面の操作を、開発者でない人ができないこと
class PermissionTest extends TestCase
{
    use RefreshDatabase;

    // 開発者でない人には、ある ID もない ID も同じ答えを返す
    // （403 と 404 に分かれると、ID を試した人に、その会社があるかがわかってしまう）
    public function test_existing_and_missing_ids_look_the_same_to_others(): void
    {
        $company = Company::factory()->create();
        $blocked = BlockedEmail::query()->create(['email' => 'blocked@a.test']);
        $missing = strtolower((string) Str::ulid());

        foreach ([$company->id, $missing] as $id) {
            foreach (['approve', 'suspend', 'resume'] as $action) {
                $this->assertOthersAreStopped('POST', "/developer/companies/{$id}/{$action}");
            }
        }
        foreach ([$blocked->id, $missing] as $id) {
            $this->assertOthersAreStopped('DELETE', "/developer/blocked-emails/{$id}");
        }

        $this->assertSame(CompanyStatus::Active, $company->refresh()->status);
        $this->assertModelExists($blocked);

        // 開発者には、ない ID は 404
        $this->actingAs(User::factory()->developer()->create())
            ->post("/developer/companies/{$missing}/approve")->assertNotFound();
    }

    // 使えない人が DELETE を送ったときの移動は 303（GET で開き直す）。
    // 302 のままだと、ブラウザが移動先にも DELETE を送って、エラーの画面になる
    public function test_redirect_after_delete_uses_303(): void
    {
        $blocked = BlockedEmail::query()->create(['email' => 'blocked@a.test']);

        // ログインが切れた人（別のタブでログアウトした、など）
        $this->delete("/developer/blocked-emails/{$blocked->id}", [], ['X-Inertia' => 'true'])
            ->assertStatus(303)->assertRedirect(route('developer.login', absolute: false));

        $this->actingAs(User::factory()->developer()->suspended()->state(['company_id' => null])->create())
            ->delete("/developer/blocked-emails/{$blocked->id}", [], ['X-Inertia' => 'true'])
            ->assertStatus(303)->assertRedirect(route('developer.login', absolute: false));

        $this->actingAs(User::factory()->pending()->create())
            ->delete("/developer/blocked-emails/{$blocked->id}", [], ['X-Inertia' => 'true'])
            ->assertStatus(303)->assertRedirect(route('pending', absolute: false));

        $this->assertModelExists($blocked);
    }

    private function assertOthersAreStopped(string $method, string $url): void
    {
        $this->actingAs(User::factory()->active()->create())->call($method, $url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->call($method, $url)->assertForbidden();
        $this->actingAs(User::factory()->pending()->create())->call($method, $url)
            ->assertRedirect(route('pending', absolute: false));
        $this->actingAs(User::factory()->developer()->unverified()->create())->call($method, $url)
            ->assertRedirect(route('verification.notice', absolute: false));
        auth()->guard('web')->logout();
        $this->call($method, $url)->assertRedirect(route('developer.login', absolute: false));
    }
}
