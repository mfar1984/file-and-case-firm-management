<?php

use App\Models\Firm;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Case and workflow templates are firm settings: partners and admin manage them; case staff only use them. */
beforeEach(function () {
    $this->firm = Firm::create(['name' => 'Test Firm', 'status' => 'active']);
    setPermissionsTeamId($this->firm->id);
    $perms = fn (array $names) => collect($names)->map(fn ($n) => Permission::findOrCreate($n));
    Role::findOrCreate('Pengurusan / Rakan Kongsi')->syncPermissions($perms(['view-cases', 'create-cases', 'edit-cases', 'view-settings', 'manage-firm-settings', 'view-dashboard']));
    Role::findOrCreate('Peguam')->syncPermissions($perms(['view-cases', 'create-cases', 'edit-cases', 'view-dashboard']));

    $this->partner = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->partner->assignRole('Pengurusan / Rakan Kongsi');
    $this->lawyer = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->lawyer->assignRole('Peguam');
    $this->as = fn (User $u) => $this->actingAs($u)->withSession(['current_firm_id' => $this->firm->id]);
});

test('partners manage case and workflow templates from one Template page', function () {
    $html = ($this->as)($this->partner)->get('/case-template')->assertOk()->getContent();
    expect($html)->toContain('Workflow Templates')->toContain(route('settings.workflow.index'));
    ($this->as)($this->partner)->get('/settings/workflow')->assertOk()->assertSee('Case Templates');
    ($this->as)($this->partner)->get('/case-template/create')->assertOk();
});

test('case staff cannot open or change templates, and see no Settings menu', function () {
    ($this->as)($this->lawyer)->get('/case-template')->assertForbidden();
    ($this->as)($this->lawyer)->get('/case-template/create')->assertForbidden();
    ($this->as)($this->lawyer)->post('/case-template', ['name' => 'Mine'])->assertForbidden();
    ($this->as)($this->lawyer)->get('/settings/workflow')->assertForbidden();

    $html = ($this->as)($this->lawyer)->get('/case')->assertOk()->getContent();
    expect($html)->not->toContain(route('case-template.index'))
        ->and($html)->not->toContain("toggleSection('settings-section')");
});

test('case staff still pick a template in the Add Case form, without the manage link', function () {
    \App\Models\CaseTemplate::create(['firm_id' => $this->firm->id, 'name' => 'Civil - Plaintiff', 'is_active' => true]);

    $html = ($this->as)($this->lawyer)->get('/case/create')->assertOk()->getContent();
    expect($html)->toContain('Civil - Plaintiff')->and($html)->not->toContain('Manage templates');

    ($this->as)($this->partner)->get('/case/create')->assertOk()->assertSee('Manage templates');
});
