<?php

use App\Models\CalendarEvent;
use App\Models\CaseCustomFieldValue;
use App\Models\CaseFile;
use App\Models\CaseTimeline;
use App\Models\CourtCase;
use App\Models\EmailSetting;
use App\Models\Firm;
use App\Models\OpeningBalance;
use App\Models\SectionCustomField;
use App\Models\SectionType;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Forms that saved wrong or partial data, found by the form audit. */
beforeEach(function () {
    $this->firm = Firm::create(['name' => 'Test Firm', 'status' => 'active']);
    setPermissionsTeamId($this->firm->id);
    $perms = collect(['view-cases', 'edit-cases', 'view-calendar', 'edit-events', 'manage-firm-settings', 'view-settings',
        'manage-email-settings', 'view-files', 'delete-files', 'view-dashboard'])->map(fn ($n) => Permission::findOrCreate($n));
    Role::findOrCreate('Pengurusan / Rakan Kongsi')->syncPermissions($perms);
    $this->user = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->user->assignRole('Pengurusan / Rakan Kongsi');
    $this->as = fn () => $this->actingAs($this->user)->withSession(['current_firm_id' => $this->firm->id]);
    $this->case = CourtCase::create(['case_number' => 'T-1', 'title' => 'Test', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id]);
});

test('an opening balance can be edited when another firm uses the same bank code', function () {
    $other = Firm::create(['name' => 'Other Firm', 'status' => 'active']);
    OpeningBalance::create(['bank_code' => 'MBB', 'bank_name' => 'Maybank', 'currency' => 'MYR', 'firm_id' => $other->id]);
    $mine = OpeningBalance::create(['bank_code' => 'MBB', 'bank_name' => 'Maybank', 'currency' => 'MYR', 'firm_id' => $this->firm->id]);
    OpeningBalance::create(['bank_code' => 'CIMB', 'bank_name' => 'CIMB', 'currency' => 'MYR', 'firm_id' => $this->firm->id]);

    ($this->as)()->putJson("/settings/opening-balance/{$mine->id}", ['bank_code' => 'MBB', 'bank_name' => 'Maybank Berhad', 'currency' => 'MYR', 'debit' => 100])
        ->assertOk()->assertJson(['success' => true]);
    expect($mine->fresh()->bank_name)->toBe('Maybank Berhad');

    // Still unique inside the firm.
    ($this->as)()->putJson("/settings/opening-balance/{$mine->id}", ['bank_code' => 'CIMB', 'bank_name' => 'X', 'currency' => 'MYR'])
        ->assertStatus(422);
});

test('renaming a section custom field keeps the answers stored on cases', function () {
    $section = SectionType::create(['code' => 'CIV', 'name' => 'Civil', 'status' => 'active', 'firm_id' => $this->firm->id]);
    $field = SectionCustomField::create(['section_type_id' => $section->id, 'field_name' => 'Claim No', 'field_type' => 'text', 'sort_order' => 1, 'status' => 'active', 'firm_id' => $this->firm->id]);
    CaseCustomFieldValue::create(['case_id' => $this->case->id, 'custom_field_id' => $field->id, 'field_value' => 'WA-22']);

    ($this->as)()->post("/settings/category/section-type/{$section->id}", [
        '_method' => 'PUT', 'code' => 'CIV', 'name' => 'Civil', 'status' => 'active', 'lists_sent' => '1',
        'custom_fields' => [['id' => $field->id, 'field_name' => 'Claim Number', 'field_type' => 'text']],
    ])->assertOk()->assertJson(['success' => true]);

    expect($field->fresh()?->field_name)->toBe('Claim Number')
        ->and(CaseCustomFieldValue::where('custom_field_id', $field->id)->value('field_value'))->toBe('WA-22');
});

test('removing every section custom field is saved', function () {
    $section = SectionType::create(['code' => 'CIV', 'name' => 'Civil', 'status' => 'active', 'firm_id' => $this->firm->id]);
    SectionCustomField::create(['section_type_id' => $section->id, 'field_name' => 'Claim No', 'field_type' => 'text', 'sort_order' => 1, 'status' => 'active', 'firm_id' => $this->firm->id]);

    ($this->as)()->post("/settings/category/section-type/{$section->id}", ['_method' => 'PUT', 'code' => 'CIV', 'name' => 'Civil', 'status' => 'active', 'lists_sent' => '1'])
        ->assertOk();

    expect($section->customFields()->count())->toBe(0);
});

test('calendar times stay as entered, and the case is saved on edit but kept on drag', function () {
    $event = CalendarEvent::create(['title' => 'Hearing', 'start_date' => '2026-12-14 10:00:00', 'end_date' => '2026-12-14 11:00:00', 'category' => 'hearing', 'firm_id' => $this->firm->id, 'created_by' => $this->user->id]);

    $feed = ($this->as)()->getJson('/calendar/events?start=2026-12-01&end=2026-12-31')->assertOk()->json();
    $row = collect($feed)->firstWhere('id', $event->id);
    expect($row['start'])->toBe('2026-12-14T10:00:00');

    // Edit form: same wall-clock time back, with a case.
    ($this->as)()->putJson("/calendar/events/{$event->id}", ['title' => 'Hearing', 'start_date' => '2026-12-14T10:00', 'end_date' => '2026-12-14T11:00', 'category' => 'hearing', 'case_id' => $this->case->id])->assertOk();
    expect($event->fresh()->start_date->format('Y-m-d H:i'))->toBe('2026-12-14 10:00')
        ->and($event->fresh()->case_id)->toBe($this->case->id);

    // Drag: no case_id in the payload, so the case stays.
    ($this->as)()->putJson("/calendar/events/{$event->id}", ['title' => 'Hearing', 'start_date' => '2026-12-15T09:00:00', 'end_date' => '2026-12-15T10:00:00', 'category' => 'hearing'])->assertOk();
    expect($event->fresh()->case_id)->toBe($this->case->id)
        ->and($event->fresh()->start_date->format('Y-m-d H:i'))->toBe('2026-12-15 09:00');
});

test('editing a timeline event keeps its location, creator and extra details', function () {
    $event = CaseTimeline::create(['case_id' => $this->case->id, 'event_type' => 'hearing', 'title' => 'Mention', 'description' => '', 'status' => 'pending',
        'event_date' => '2026-12-14 09:00:00', 'created_by' => $this->user->id, 'firm_id' => $this->firm->id,
        'metadata' => ['location' => 'Mahkamah Tinggi KL', 'created_by_user' => 'Ali', 'court_room' => '3A']]);

    ($this->as)()->post("/case/{$this->case->id}/timeline/{$event->id}", [
        '_method' => 'PUT', 'title' => 'Mention (moved)', 'event_type' => 'hearing', 'event_date' => '2026-12-15', 'event_time' => '09:00',
        'location' => 'Mahkamah Tinggi KL', 'status' => 'pending', 'priority' => 'high', 'custom_metadata' => ['court_room' => '3B'],
    ], ['Accept' => 'application/json'])->assertOk();

    expect($event->fresh()->metadata)->toMatchArray(['location' => 'Mahkamah Tinggi KL', 'created_by_user' => 'Ali', 'court_room' => '3B', 'priority' => 'high']);
});

test('the SMTP password is never sent to the browser or logged, and a blank one keeps it', function () {
    EmailSetting::create(['smtp_host' => 'smtp.test', 'smtp_port' => 587, 'email_username' => 'apikey', 'email_password' => 'secret-smtp-pass', 'from_name' => 'Firm', 'from_email' => 'noreply@example.test', 'firm_id' => $this->firm->id]);

    $json = ($this->as)()->getJson('/settings/email/get')->assertOk()->json();
    expect($json)->not->toHaveKey('email_password')->and($json['has_password'])->toBeTrue();

    ($this->as)()->postJson('/settings/email', ['smtp_host' => 'smtp.new', 'smtp_port' => 465, 'email_username' => 'apikey', 'email_password' => ''])
        ->assertOk()->assertJson(['success' => true]);
    $saved = EmailSetting::where('firm_id', $this->firm->id)->first();
    expect($saved->email_password)->toBe('secret-smtp-pass')->and($saved->smtp_host)->toBe('smtp.new');

    $log = \Spatie\Activitylog\Models\Activity::where('description', 'Email settings updated')->latest('id')->first();
    expect(json_encode($log->properties))->not->toContain('secret-smtp-pass');
});

test('deleting a file from the Edit Case page answers with JSON', function () {
    \Illuminate\Support\Facades\Storage::fake(CaseFile::DISK);
    $file = CaseFile::create(['case_ref' => 'T-1', 'file_name' => 'a.pdf', 'file_path' => 'case-files/a.pdf', 'file_size' => 10, 'mime_type' => 'application/pdf', 'status' => 'IN', 'firm_id' => $this->firm->id]);

    ($this->as)()->deleteJson("/file-management/{$file->id}")->assertOk()->assertJson(['success' => true]);
    expect(CaseFile::find($file->id))->toBeNull();
});

test('the Category page mobile cards list the firm\'s own case types', function () {
    \App\Models\CaseType::create(['code' => 'ZZQ', 'description' => "Ow'n type", 'status' => 'active', 'firm_id' => $this->firm->id]);

    $html = ($this->as)()->get('/settings/category')->assertOk()->getContent();
    expect($html)->toContain('ZZQ')->and($html)->not->toContain("openEditTypeModal('CR'")
        // The Section Type edit modal sends field ids, so a rename updates the field in place.
        ->and($html)->toContain('id: field.id')->and($html)->toContain("formData.append('lists_sent', '1')");
});
