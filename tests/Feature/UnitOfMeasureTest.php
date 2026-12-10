<?php

use App\Models\Firm;
use App\Models\UnitOfMeasure;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Units of measure kept per firm in Settings > Category > UOM and offered on document lines. */
beforeEach(function () {
    $this->firm = Firm::create(['name' => 'Saleh & Co', 'status' => 'active']);
    $this->other = Firm::create(['name' => 'Other Firm', 'status' => 'active']);
    setPermissionsTeamId($this->firm->id);
    $perms = collect(['manage-firm-settings', 'create-quotations', 'view-quotations', 'create-vouchers', 'view-accounting', 'view-dashboard'])
        ->map(fn ($n) => Permission::findOrCreate($n));
    Role::findOrCreate('Pengurusan / Rakan Kongsi')->syncPermissions($perms);
    $this->staff = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->staff->assignRole('Pengurusan / Rakan Kongsi');
    $this->actingAs($this->staff);

    UnitOfMeasure::installDefaults($this->firm->id);
    UnitOfMeasure::installDefaults($this->other->id);
});

test('each firm starts with the default units, including copy, and installing again adds nothing', function () {
    expect(UnitOfMeasure::forFirm($this->firm->id)->pluck('code')->all())->toContain('lot', 'hour', 'copy');
    $count = UnitOfMeasure::forFirm($this->firm->id)->count();
    UnitOfMeasure::installDefaults($this->firm->id);
    expect(UnitOfMeasure::forFirm($this->firm->id)->count())->toBe($count);
});

test('the UOM tab lists the firm\'s units', function () {
    $this->get('/settings/category')->assertOk()->assertSee('Unit of Measure (UOM)')->assertViewHas('uoms', fn ($u) => $u->pluck('code')->contains('copy'));
});

test('units can be added, edited and deleted, and codes are unique per firm', function () {
    $this->postJson('/settings/category/uom', ['code' => ' page ', 'description' => 'Per page', 'status' => 'active'])
        ->assertOk()->assertJsonPath('data.code', 'page');
    $this->postJson('/settings/category/uom', ['code' => 'page', 'status' => 'active'])->assertStatus(422);
    $this->postJson('/settings/category/uom', ['code' => '<b>', 'status' => 'active'])->assertStatus(422);

    $page = UnitOfMeasure::forFirm($this->firm->id)->where('code', 'page')->first();
    expect($page->firm_id)->toBe($this->firm->id);

    $this->putJson("/settings/category/uom/{$page->id}", ['code' => 'pages', 'status' => 'inactive', 'sort_order' => 5])->assertOk();
    expect($page->fresh()->only(['code', 'status', 'sort_order']))->toBe(['code' => 'pages', 'status' => 'inactive', 'sort_order' => 5]);

    $this->deleteJson("/settings/category/uom/{$page->id}")->assertOk();
    expect(UnitOfMeasure::forFirm($this->firm->id)->whereKey($page->id)->exists())->toBeFalse();
});

test('another firm\'s unit cannot be changed or deleted', function () {
    $theirs = UnitOfMeasure::forFirm($this->other->id)->where('code', 'copy')->first();
    $this->putJson("/settings/category/uom/{$theirs->id}", ['code' => 'x', 'status' => 'active'])->assertNotFound();
    $this->deleteJson("/settings/category/uom/{$theirs->id}")->assertNotFound();
    expect($theirs->fresh()->code)->toBe('copy');
});

test('document forms offer the firm\'s active units only', function () {
    UnitOfMeasure::forFirm($this->firm->id)->where('code', 'week')->update(['status' => 'inactive']);
    UnitOfMeasure::create(['code' => 'folio', 'status' => 'active', 'firm_id' => $this->firm->id]);
    UnitOfMeasure::create(['code' => 'secret-unit', 'status' => 'active', 'firm_id' => $this->other->id]);

    foreach (['/quotation/create', '/voucher/create'] as $page) {
        $this->get($page)->assertOk()
            ->assertSee('<option value="copy"', false)
            ->assertSee('<option value="folio"', false)
            ->assertDontSee('<option value="week"', false)
            ->assertDontSee('secret-unit');
    }
});

test('a unit the firm no longer offers stays available on a document that uses it', function () {
    UnitOfMeasure::forFirm($this->firm->id)->where('code', 'piece')->delete();
    expect(UnitOfMeasure::optionsFor(['piece', null, ''])->all())->toContain('piece', 'copy')
        ->and(UnitOfMeasure::optionsFor()->all())->not->toContain('piece');
});
