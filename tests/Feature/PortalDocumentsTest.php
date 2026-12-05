<?php

use App\Models\CaseFile;
use App\Models\CaseParty;
use App\Models\Client;
use App\Models\CourtCase;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Portal clients only see the documents staff share with them. */
beforeEach(function () {
    $this->firm = Firm::create(['name' => 'Test Firm', 'status' => 'active']);
    setPermissionsTeamId($this->firm->id);
    $perms = fn (array $names) => collect($names)->map(fn ($n) => Permission::findOrCreate($n));
    Role::create(['name' => 'Client'])->givePermissionTo($perms(['view-cases', 'view-files', 'view-dashboard']));
    Role::create(['name' => 'Administrator'])->givePermissionTo($perms(['view-cases', 'view-files', 'upload-files', 'download-files', 'edit-cases', 'view-dashboard']));

    $this->staff = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->staff->assignRole('Administrator');
    $this->portalUser = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->portalUser->assignRole('Client');

    $this->case = CourtCase::create(['case_number' => 'P-1', 'title' => 'Portal case', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id]);
    $client = Client::create(['name' => 'Aminah', 'ic_passport' => '900101015555', 'phone' => '0123456789', 'firm_id' => $this->firm->id, 'user_id' => $this->portalUser->id]);
    CaseParty::create(['case_id' => $this->case->id, 'client_id' => $client->id, 'party_type' => 'plaintiff', 'name' => 'Aminah', 'firm_id' => $this->firm->id]);

    $this->fileType = \App\Models\FileType::create(['code' => 'CO', 'description' => 'Correspondence', 'status' => 'active', 'firm_id' => $this->firm->id]);
    $file = fn (string $name, bool $shared, array $extra = []) => CaseFile::create(array_merge([
        'case_ref' => 'P-1', 'file_name' => $name, 'file_path' => 'case-files/'.$name, 'status' => 'IN', 'file_size' => 1024, 'mime_type' => 'application/pdf', 'category_id' => $this->fileType->id,
        'firm_id' => $this->firm->id, 'shared_with_client' => $shared,
    ], $extra));
    $this->shared = $file('shared-letter.pdf', true);
    $this->internal = $file('internal-memo.pdf', false);
    $this->makeFile = $file;
});

$hashFor = fn (CaseFile $f) => hash('sha256', $f->id.'|'.$f->file_path.'|'.config('app.key'));

test('a portal client only sees shared documents', function () {
    $this->actingAs($this->portalUser);
    expect(CaseFile::pluck('id')->all())->toBe([$this->shared->id]);

    $this->get('/case/'.$this->case->id)->assertOk()
        ->assertSee('shared-letter.pdf')->assertDontSee('internal-memo.pdf')
        ->assertDontSee('Shared with client');
    $this->get('/file-management')->assertOk()
        ->assertSee('shared-letter.pdf')->assertDontSee('internal-memo.pdf');
});

test('unshared documents cannot be opened by a portal client', function () use ($hashFor) {
    $this->actingAs($this->portalUser);

    $this->get('/file-management/view/'.$hashFor($this->internal))->assertNotFound();
    $this->getJson('/file-management/'.$this->internal->id.'/versions')->assertNotFound();
    $this->getJson('/file-management/'.$this->shared->id.'/versions')->assertOk();
});

test('staff see every document and which ones are shared', function () {
    $this->actingAs($this->staff);
    session(['current_firm_id' => $this->firm->id]);

    $this->get('/case/'.$this->case->id)->assertOk()
        ->assertSee('shared-letter.pdf')->assertSee('internal-memo.pdf')->assertSee('Shared with client');
});

test('sharing a document shares all its versions', function () {
    $older = ($this->makeFile)('memo-v1.pdf', false, ['document_group' => $this->internal->document_group, 'version' => 1, 'is_latest' => false]);
    $this->actingAs($this->staff);

    $this->patch('/file-management/'.$this->internal->id.'/share', ['shared_with_client' => 1])->assertRedirect();
    expect($this->internal->fresh()->shared_with_client)->toBeTrue()
        ->and($older->fresh()->shared_with_client)->toBeTrue();

    $this->patch('/file-management/'.$this->internal->id.'/share', ['shared_with_client' => 0])->assertRedirect();
    expect($this->internal->fresh()->shared_with_client)->toBeFalse()
        ->and($older->fresh()->shared_with_client)->toBeFalse();
});

test('a portal client cannot change sharing', function () {
    $this->actingAs($this->portalUser);
    $this->patch('/file-management/'.$this->shared->id.'/share', ['shared_with_client' => 0])->assertForbidden();
    expect($this->shared->fresh()->shared_with_client)->toBeTrue();
});

test('uploads are internal unless shared, and new versions keep the setting', function () {
    Storage::fake(CaseFile::DISK);
    $this->actingAs($this->staff);

    $this->post('/file-management', ['case_ref' => 'P-1', 'file_type' => (string) $this->fileType->id, 'files' => [UploadedFile::fake()->create('plain.pdf', 10, 'application/pdf')]]);
    $this->post('/file-management', ['case_ref' => 'P-1', 'file_type' => (string) $this->fileType->id, 'shared_with_client' => '1', 'files' => [UploadedFile::fake()->create('for-client.pdf', 10, 'application/pdf')]]);
    expect(CaseFile::where('file_name', 'plain.pdf')->value('shared_with_client'))->toBeFalsy()
        ->and(CaseFile::where('file_name', 'for-client.pdf')->value('shared_with_client'))->toBeTruthy();

    $this->post('/file-management/'.$this->shared->id.'/version', ['file' => UploadedFile::fake()->create('shared-letter-v2.pdf', 10, 'application/pdf')]);
    expect(CaseFile::where('file_name', 'shared-letter-v2.pdf')->first())
        ->shared_with_client->toBeTrue()->version->toBe(2);
});
