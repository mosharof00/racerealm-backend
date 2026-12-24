<?php

use App\Models\User;
use Modules\Settings\Services\EnvironmentSettingsService;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $this->actingAs(User::factory()->create()->assignRole('admin'));
});

test('integration settings cannot be saved in the demo', function () {
    $this->app['env'] = 'demo';
    // A mock, so a failure here can never touch the real .env file.
    $this->mock(EnvironmentSettingsService::class)->shouldNotReceive('set', 'update', 'updateSmtpSettings');

    foreach (['smtp', 'stripe', 'google', 'apple', 'firebase'] as $page) {
        $this->withSession(['_token' => 'token'])
            ->post("/settings/integration/{$page}", ['_token' => 'token', 'stripe_key' => 'pk_test_changed'])
            ->assertRedirect()
            ->assertSessionHas('error', 'These settings are read-only in the demo.');
    }
});

test('integration settings can still be saved outside the demo', function () {
    $this->mock(EnvironmentSettingsService::class)
        ->shouldReceive('set')->once()->with('STRIPE_KEY', 'pk_test_changed');

    $this->post('/settings/integration/stripe', ['stripe_key' => 'pk_test_changed'])
        ->assertRedirect()
        ->assertSessionHas('success');
});
