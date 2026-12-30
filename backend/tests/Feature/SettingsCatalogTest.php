<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\CurrencyHistory;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RoleAndPermissionSeeder::class,
            ReferenceDataSeeder::class,
        ]);
    }

    public function test_currency_is_editable_with_history_and_preferences_omit_gst(): void
    {
        $this->signIn($this->userWithRole('admin'));

        $this->getJson('/api/v1/preferences')
            ->assertOk()
            ->assertJsonPath('data.currency.code', 'INR')
            ->assertJsonPath('data.currency.symbol', '₹')
            ->assertJsonMissingPath('data.gst_percent')
            ->assertJsonMissingPath('data.gst_rates');

        $this->getJson('/api/v1/gst-rate')->assertNotFound();

        $currencyId = Currency::query()->where('code', 'INR')->value('id');
        $this->putJson('/api/v1/currencies/'.$currencyId, [
            'code' => 'INR',
            'name' => 'Indian Rupee',
            'symbol' => 'Rs',
            'is_default' => true,
            'status' => 'active',
        ])->assertOk()->assertJsonPath('data.symbol', 'Rs');

        $this->getJson('/api/v1/preferences')->assertOk()->assertJsonPath('data.currency.symbol', 'Rs');

        $this->getJson('/api/v1/currencies/'.$currencyId.'/history')
            ->assertOk()
            ->assertJsonPath('data.0.new_values.symbol', 'Rs')
            ->assertJsonPath('data.0.old_values.symbol', '₹');

        $this->assertGreaterThanOrEqual(2, CurrencyHistory::query()->where('currency_id', $currencyId)->count());
    }

    private function signIn(User $user): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();
    }

    private function userWithRole(string $slug): User
    {
        $role = Role::query()->where('slug', $slug)->firstOrFail();
        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([$role->id]);

        return $user;
    }
}
