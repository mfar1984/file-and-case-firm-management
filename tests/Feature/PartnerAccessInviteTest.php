<?php

use App\Models\EmailSetting;
use App\Models\Firm;
use App\Models\Partner;
use App\Models\User;
use App\Notifications\PartnerAccessInvite;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->firm = Firm::create(['name' => 'Test Firm', 'status' => 'active']);

    setPermissionsTeamId($this->firm->id);
    $permissions = collect(['view-partners', 'create-partners', 'edit-partners'])
        ->map(fn ($name) => Permission::findOrCreate($name));
    Role::create(['name' => 'Administrator'])->givePermissionTo($permissions);
    Role::create(['name' => \App\Support\Roles::EXTERNAL_PARTNER]);

    $this->staff = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->staff->assignRole('Administrator');

    Notification::fake();
    Mail::fake();
});

function configureEmail(int $firmId): void
{
    EmailSetting::create([
        'smtp_host' => 'smtp.example.test',
        'smtp_port' => 587,
        'email_username' => 'mailer@example.test',
        'email_password' => 'secret',
        'from_name' => 'Test Firm',
        'from_email' => 'mailer@example.test',
        'firm_id' => $firmId,
    ]);
}

function partnerForm(array $overrides = []): array
{
    return array_merge([
        'firm_name' => 'Rahman & Co',
        'address' => '1 Jalan Test',
        'contact_no' => '0312345678',
        'incharge_name' => 'Aisha Rahman',
        'incharge_contact' => '0198765432',
        'incharge_email' => 'aisha@rahman.test',
        'status' => 'active',
    ], $overrides);
}

test('creating a partner emails a set-password link and shows no password', function () {
    configureEmail($this->firm->id);

    $response = $this->actingAs($this->staff)->post('/partner', partnerForm());

    $response->assertOk();
    $response->assertDontSee('password:', false);
    $response->assertSee('set their password has been sent to aisha@rahman.test', false);

    $partner = Partner::where('firm_name', 'Rahman & Co')->firstOrFail();
    $user = $partner->user;
    expect($user)->not->toBeNull()
        ->and($user->email)->toBe('aisha@rahman.test')
        ->and($user->portal_invited_at)->not->toBeNull()
        ->and($user->email_verified_at)->toBeNull();

    Notification::assertSentTo($user, PartnerAccessInvite::class);
    Mail::assertNothingSent(); // no UserAccountCreated mail with credentials
});

test('the invite link sets the password, confirms the email and allows login', function () {
    configureEmail($this->firm->id);
    $this->actingAs($this->staff)->post('/partner', partnerForm());
    $user = Partner::where('firm_name', 'Rahman & Co')->firstOrFail()->user;

    $token = null;
    Notification::assertSentTo($user, PartnerAccessInvite::class, function ($notification) use (&$token, $user) {
        $token = $notification->token;
        $mail = $notification->toMail($user);
        expect(implode(' ', $mail->introLines))->toContain($user->username);

        return true;
    });

    auth()->logout();
    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'a-new-Password-123',
        'password_confirmation' => 'a-new-Password-123',
    ])->assertRedirect(route('login'));

    $user->refresh();
    expect($user->email_verified_at)->not->toBeNull()
        ->and($user->portal_invited_at)->toBeNull();

    $this->post('/login', ['username' => $user->username, 'password' => 'a-new-Password-123']);
    $this->assertAuthenticatedAs($user);
});

test('without email settings the partner is created and staff are told to send the link later', function () {
    $response = $this->actingAs($this->staff)->post('/partner', partnerForm());

    $response->assertOk();
    $response->assertDontSee('password:', false);
    $response->assertSee('Email is not set up yet', false);

    $user = Partner::where('firm_name', 'Rahman & Co')->firstOrFail()->user;
    expect($user)->not->toBeNull()->and($user->portal_invited_at)->toBeNull();
    Notification::assertNothingSent();
    Mail::assertNothingSent();
});

test('no link is sent while another login shares the email', function () {
    configureEmail($this->firm->id);
    $otherFirm = Firm::create(['name' => 'Other Firm', 'status' => 'active']);
    User::factory()->create(['firm_id' => $otherFirm->id, 'email' => 'aisha@rahman.test']);

    $response = $this->actingAs($this->staff)->post('/partner', partnerForm());

    $response->assertOk();
    $response->assertSee('Another login uses this email address', false);
    Notification::assertNothingSent();
});

test('a partner created without an email gets the link once the email is added', function () {
    configureEmail($this->firm->id);
    $this->actingAs($this->staff)->post('/partner', partnerForm(['incharge_email' => null]))
        ->assertSee('no real email address', false);
    Notification::assertNothingSent();

    $partner = Partner::where('firm_name', 'Rahman & Co')->firstOrFail();
    $partner->update(['incharge_email' => 'aisha@rahman.test']);

    $this->actingAs($this->staff)->get("/partner/{$partner->id}")
        ->assertOk()
        ->assertSee('Send Set-Password Link');

    $this->actingAs($this->staff)->from("/partner/{$partner->id}")
        ->post("/partner/{$partner->id}/send-access-link")
        ->assertRedirect("/partner/{$partner->id}")
        ->assertSessionHas('success');

    $user = $partner->user->fresh();
    expect($user->email)->toBe('aisha@rahman.test');
    Notification::assertSentTo($user, PartnerAccessInvite::class);
});
