<?php

use App\Models\User;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);
    $this->participant = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->actingAs($this->participant, 'api');
});

test('a participant saves a daily step goal and a target weight', function (): void {
    $this->postJson('/api/user/update-profile', ['daily_step_goal' => 8500, 'target_weight' => '165.5'])
        ->assertOk()
        ->assertJsonPath('data.user.daily_step_goal', 8500)
        ->assertJsonPath('data.user.target_weight', 165.5);

    $this->participant->refresh();
    expect($this->participant->daily_step_goal)->toBe(8500);
    expect($this->participant->target_weight)->toBe(165.5);
});

test('goals outside sensible limits are refused', function (array $payload): void {
    $this->postJson('/api/user/update-profile', $payload)->assertUnprocessable();
})->with([
    'text weight' => [['target_weight' => 'heavy']],
    'weight too big for the column' => [['target_weight' => 50000]],
    'weight too small' => [['target_weight' => 5]],
    'zero steps' => [['daily_step_goal' => 0]],
    'too many steps' => [['daily_step_goal' => 500000]],
]);
