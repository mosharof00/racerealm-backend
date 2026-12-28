<?php

use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $this->user = User::factory()->create(['email' => 'runner@race.test', 'password' => 'river-maple-234']);
});

it('signs in when the phone changes the email or adds a space', function (string $email, string $password): void {
    $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password])->assertOk();
})->with([
    'exact' => ['runner@race.test', 'river-maple-234'],
    'capital letter' => ['Runner@race.test', 'river-maple-234'],
    'space after the email' => ['runner@race.test ', 'river-maple-234'],
    'space after the password' => ['runner@race.test', "river-maple-234 \n"],
]);

it('still refuses a wrong password', function (string $password): void {
    $this->postJson('/api/auth/login', ['email' => 'Runner@race.test', 'password' => $password])->assertUnauthorized();
})->with(['River-maple-234', 'river-maple-235', 'river maple 234']);

it('keeps passwords that really contain spaces working', function (): void {
    $this->user->update(['password' => ' spaced out 12 ']);
    $this->postJson('/api/auth/login', ['email' => 'runner@race.test', 'password' => ' spaced out 12 '])->assertOk();
});

it('is as forgiving in the admin panel, for admins only', function (): void {
    $this->post(route('login'), ['email' => 'Runner@race.test', 'password' => 'river-maple-234 ']);
    $this->assertGuest();

    $this->user->assignRole(Role::findOrCreate('admin', 'web'));
    $this->post(route('login'), ['email' => 'Runner@race.test', 'password' => 'river-maple-234 ']);
    $this->assertAuthenticated();
});
