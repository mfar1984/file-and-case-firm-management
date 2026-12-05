<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('reset password link screen can be rendered', function () {
    $response = $this->get('/forgot-password');

    $response->assertStatus(200);
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get('/reset-password/'.$notification->token);

        $response->assertStatus(200);

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post('/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });
});

test('login page links to forgot password', function () {
    $this->get('/login')->assertOk()->assertSee(route('password.request'), false);
});

test('the answer does not reveal whether an email has an account', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHasNoErrors()->assertSessionHas('status');
    $knownStatus = session('status');

    $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nobody@example.test'])
        ->assertSessionHasNoErrors()->assertSessionHas('status');

    expect(session('status'))->toBe($knownStatus);
});

test('inactive accounts do not get a reset link', function () {
    Notification::fake();

    $user = User::factory()->create(['is_active' => false]);

    $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');

    Notification::assertNotSentTo($user, ResetPassword::class);
});
