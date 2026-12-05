<?php

use App\Models\CaseParty;
use App\Models\CaseStatus;
use App\Models\CaseTimeline;
use App\Models\CaseType;
use App\Models\Client;
use App\Models\CourtCase;
use App\Models\Firm;
use App\Models\User;
use App\Support\CaseRelation;
use App\Support\ClientPortal;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Opposing parties are never linked clients; cases opened from another case keep the link. */
beforeEach(function () {
    $this->firm = Firm::create(['name' => 'Test Firm', 'status' => 'active']);
    $this->otherFirm = Firm::create(['name' => 'Other Firm', 'status' => 'active']);
    setPermissionsTeamId($this->firm->id);
    $perms = collect(['view-cases', 'create-cases', 'edit-cases', 'view-dashboard'])->map(fn ($n) => Permission::findOrCreate($n));
    Role::create(['name' => 'Administrator'])->givePermissionTo($perms);
    $this->staff = User::factory()->create(['firm_id' => $this->firm->id]);
    $this->staff->assignRole('Administrator');
    $this->actingAs($this->staff);

    $this->type = CaseType::create(['code' => 'CA', 'description' => 'Civil Action', 'status' => 'active', 'firm_id' => $this->firm->id]);
    $this->bankruptcyType = CaseType::create(['code' => 'HN', 'description' => 'Bankruptcy', 'status' => 'active', 'firm_id' => $this->firm->id]);
    $this->status = CaseStatus::create(['name' => 'Active', 'description' => 'Active', 'color' => 'blue', 'status' => 'active', 'firm_id' => $this->firm->id]);

    $this->clientUser = User::factory()->create(['firm_id' => $this->firm->id]);
    $client = fn (string $name, int $firmId, ?int $userId = null) => Client::create([
        'name' => $name, 'ic_passport' => (string) random_int(100000000000, 999999999999), 'phone' => '0123456789',
        'firm_id' => $firmId, 'user_id' => $userId,
    ]);
    $this->ours = $client('Our Client Sdn Bhd', $this->firm->id);
    $this->alsoClient = $client('Another Firm Client', $this->firm->id, $this->clientUser->id);
    $this->foreign = $client('Foreign Client', $this->otherFirm->id);

    $this->case = CourtCase::create([
        'case_number' => 'CA-1', 'title' => 'Original claim', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id,
        'client_side' => 'applicant', 'case_type_id' => $this->type->id, 'case_status_id' => $this->status->id,
        'jurisdiction' => 'mahkamah_sesyen',
    ]);
    CaseParty::create(['case_id' => $this->case->id, 'client_id' => $this->ours->id, 'party_type' => 'plaintiff', 'role' => 'Plaintiff', 'name' => $this->ours->name, 'firm_id' => $this->firm->id]);
    CaseParty::create(['case_id' => $this->case->id, 'party_type' => 'defendant', 'role' => 'Defendant', 'name' => 'Debtor Bhd', 'ic_passport' => '202001000001', 'firm_id' => $this->firm->id]);
});

function caseForm(array $overrides = []): array
{
    return array_merge([
        'case_ref' => 'CA-1',
        'person_in_charge' => 'PIC',
        'case_type_id' => test()->type->id,
        'case_status_id' => test()->status->id,
        'client_side' => 'applicant',
        'plaintiffs' => [['name' => 'Our Client Sdn Bhd', 'client_id' => test()->ours->id, 'role' => 'Plaintiff']],
        'defendants' => [['name' => 'Debtor Bhd', 'ic' => '202001000001', 'role' => 'Defendant']],
        'generate_wta' => '0',
    ], $overrides);
}

test('a firm client posted on the opposing side is saved as a typed-in party', function () {
    $this->put('/case/'.$this->case->id, caseForm([
        'defendants' => [['name' => 'Another Firm Client', 'ic' => '1', 'client_id' => $this->alsoClient->id, 'role' => 'Defendant']],
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $defendant = CaseParty::where('case_id', $this->case->id)->where('party_type', 'defendant')->first();
    $plaintiff = CaseParty::where('case_id', $this->case->id)->where('party_type', 'plaintiff')->first();
    expect($defendant->client_id)->toBeNull()
        ->and($defendant->name)->toBe('Another Firm Client')
        ->and($plaintiff->client_id)->toBe($this->ours->id)
        // The opposing client's portal login gets no access to the case.
        ->and(ClientPortal::caseIdsForUser($this->clientUser->id))->not->toContain($this->case->id);
});

test('clients of another firm are never linked', function () {
    $this->put('/case/'.$this->case->id, caseForm([
        'plaintiffs' => [['name' => 'Our Client Sdn Bhd', 'client_id' => $this->ours->id], ['name' => 'Foreign Client', 'client_id' => $this->foreign->id]],
    ]))->assertSessionHasNoErrors();

    expect(CaseParty::where('case_id', $this->case->id)->where('name', 'Foreign Client')->value('client_id'))->toBeNull();
});

test('linked clients need a side when the case is edited', function () {
    $this->put('/case/'.$this->case->id, caseForm(['client_side' => '']))->assertSessionHasErrors('client_side');
    expect(CaseParty::where('case_id', $this->case->id)->count())->toBe(2);
});

test('older party types are kept when the case is saved from the edit form', function () {
    $this->case->update(['client_side' => null]);
    CaseParty::where('case_id', $this->case->id)->where('party_type', 'defendant')->update(['party_type' => 'respondent']);

    $this->get('/case/'.$this->case->id.'/edit')->assertOk()->assertSee('Debtor Bhd');
});

test('opening an appeal pre-fills the form from the original case', function () {
    $this->case->update(['judgment_result' => 'won', 'judgment_date' => '2026-11-02']);

    $page = $this->get('/case/create?related_to='.$this->case->id.'&relation=appeal')->assertOk();
    $page->assertSee('Related to case')->assertSee('name="related_case_id" value="'.$this->case->id.'"', false)
        ->assertSee('Debtor Bhd');

    // We won, so the other side appeals: we act for the respondent, one court up.
    $prefill = CaseRelation::prefill($this->case->fresh(), 'appeal');
    expect($prefill['client_side'])->toBe('respondent')
        ->and($prefill['our_role'])->toBe('Respondent')
        ->and($prefill['jurisdiction'])->toBe('mahkamah_tinggi');
});

test('a bankruptcy after a won judgment puts our client as judgment creditor in the High Court', function () {
    $this->case->update(['judgment_result' => 'won']);
    $prefill = CaseRelation::prefill($this->case->fresh(), 'bankruptcy');

    expect($prefill)->client_side->toBe('applicant')->our_role->toBe('Judgment Creditor')
        ->opposing_role->toBe('Judgment Debtor')->jurisdiction->toBe('mahkamah_tinggi')->case_type_code->toBe('HN');
});

test('saving a related case links it, notes it on the original and starts no workflow', function () {
    $this->post('/case', caseForm([
        'case_ref' => '',
        'related_case_id' => $this->case->id,
        'relation_type' => 'appeal',
        'client_side' => 'respondent',
        'plaintiffs' => [['name' => 'Debtor Bhd', 'ic' => '202001000001', 'role' => 'Appellant']],
        'defendants' => [['name' => 'Our Client Sdn Bhd', 'client_id' => $this->ours->id, 'role' => 'Respondent']],
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $appeal = CourtCase::where('id', '!=', $this->case->id)->where('firm_id', $this->firm->id)->latest('id')->firstOrFail();
    expect($appeal->related_case_id)->toBe($this->case->id)
        ->and($appeal->relation_type)->toBe('appeal')
        ->and($appeal->workflow)->toBeNull()
        ->and(CaseTimeline::where('case_id', $this->case->id)->where('event_type', 'related_case')->exists())->toBeTrue()
        ->and($this->case->relatedCases()->pluck('id')->all())->toBe([$appeal->id]);

    $this->get('/case/'.$this->case->id)->assertOk()->assertSee($appeal->case_number)->assertSee('Rayuan');
    $this->get('/case/'.$appeal->id)->assertOk()->assertSee('Opened from');
});

test('a related case from another firm is ignored', function () {
    $foreignCase = CourtCase::withoutGlobalScopes()->create(['case_number' => 'X-1', 'title' => 'Other', 'person_in_charge' => 'PIC', 'firm_id' => $this->otherFirm->id]);

    $this->post('/case', caseForm(['case_ref' => '', 'related_case_id' => $foreignCase->id, 'relation_type' => 'appeal']))
        ->assertSessionHasNoErrors();

    expect(CourtCase::where('firm_id', $this->firm->id)->latest('id')->first()->related_case_id)->toBeNull();
});

test('an existing case can be linked and unlinked, without loops', function () {
    $other = CourtCase::create(['case_number' => 'HN-1', 'title' => 'Bankruptcy', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id]);

    $this->post('/case/'.$other->id.'/related', ['related_case_id' => $this->case->id, 'relation_type' => 'bankruptcy'])
        ->assertSessionHasNoErrors();
    expect($other->fresh())->related_case_id->toBe($this->case->id)->relation_type->toBe('bankruptcy');

    // The original cannot now be linked under the case opened from it.
    $this->post('/case/'.$this->case->id.'/related', ['related_case_id' => $other->id, 'relation_type' => 'other'])
        ->assertSessionHasErrors('related_case_id');
    $this->post('/case/'.$other->id.'/related', ['related_case_id' => $other->id, 'relation_type' => 'other'])
        ->assertSessionHasErrors('related_case_id');

    $this->delete('/case/'.$other->id.'/related')->assertRedirect();
    expect($other->fresh()->related_case_id)->toBeNull();
});

test('a related case without a case template gets no workflow, also when edited later', function () {
    \App\Support\DefaultWorkflowTemplates::install($this->firm->id);
    $service = app(\App\Services\WorkflowService::class);

    $plain = CourtCase::create(['case_number' => 'CA-2', 'title' => 'Claim', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id, 'section' => 'CA', 'client_side' => 'applicant']);
    expect($service->autoStart($plain, $this->staff->id))->not->toBeNull();

    $appeal = CourtCase::create(['case_number' => 'CA-3', 'title' => 'Appeal', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id, 'section' => 'CA', 'client_side' => 'applicant', 'related_case_id' => $this->case->id, 'relation_type' => 'appeal']);
    expect($service->autoStart($appeal, $this->staff->id))->toBeNull();

    // Changing the side on the edit page does not start the section's workflow either.
    $this->put('/case/'.$appeal->id, caseForm(['case_ref' => 'CA-3', 'section' => 'CA', 'client_side' => 'respondent',
        'plaintiffs' => [['name' => 'Debtor Bhd', 'role' => 'Appellant']],
        'defendants' => [['name' => 'Our Client Sdn Bhd', 'client_id' => $this->ours->id, 'role' => 'Respondent']],
    ]))->assertSessionHasNoErrors();
    expect($appeal->fresh()->workflow)->toBeNull();
});

test('editing a case keeps its description', function () {
    $this->case->update(['description' => 'Rayuan terhadap keputusan dalam kes X.']);
    $this->put('/case/'.$this->case->id, caseForm())->assertSessionHasNoErrors();
    expect($this->case->fresh()->description)->toBe('Rayuan terhadap keputusan dalam kes X.');
});

test('a related case of an older case with no side starts with no side, even with a template', function () {
    $this->case->update(['client_side' => null]);
    $template = \App\Models\CaseTemplate::create(['name' => 'Defendan', 'client_side' => 'respondent', 'firm_id' => $this->firm->id, 'is_active' => true]);

    $page = $this->get('/case/create?template='.$template->id.'&related_to='.$this->case->id.'&relation=other')->assertOk();
    // Our linked client is prefilled on the applicant list and the side is left for the user to choose.
    $page->assertSee("clientSide: '',", false)->assertDontSee("clientSide: 'respondent'", false);
});
