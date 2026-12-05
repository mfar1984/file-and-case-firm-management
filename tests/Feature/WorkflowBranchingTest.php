<?php

namespace Tests\Feature;

use App\Models\CaseWorkflowStep;
use App\Models\CourtCase;
use App\Models\Firm;
use App\Models\User;
use App\Models\WorkflowTemplate;
use App\Scopes\FirmScope;
use App\Services\WorkflowService;
use App\Support\DefaultWorkflowTemplates;
use App\Support\Judgment;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** B4 workflow branches (outcomes, waiting steps, added stages) and B5 judgment / appeal deadline. */
class WorkflowBranchingTest extends TestCase
{
    use RefreshDatabase;

    private Firm $firm;
    private User $user;
    private CourtCase $case;
    private WorkflowService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->firm = Firm::create(['name' => 'Test Firm', 'status' => 'active']);
        $this->user = User::factory()->create(['firm_id' => $this->firm->id]);
        $this->actingAs($this->user);
        session(['current_firm_id' => $this->firm->id]);
        DefaultWorkflowTemplates::install($this->firm->id);
        $this->case = CourtCase::create(['case_number' => 'T-1', 'title' => 'Test', 'person_in_charge' => 'PIC', 'firm_id' => $this->firm->id]);
        $this->service = app(WorkflowService::class);
    }

    private function template(string $name): WorkflowTemplate
    {
        return WorkflowTemplate::withoutGlobalScope(FirmScope::class)->where('firm_id', $this->firm->id)
            ->where('name', $name)->with('steps')->firstOrFail();
    }

    private function step($workflow, string $key): CaseWorkflowStep
    {
        return CaseWorkflowStep::where('case_workflow_id', $workflow->id)->where('step_key', $key)->firstOrFail();
    }

    public function test_steps_opened_by_an_outcome_start_waiting(): void
    {
        $wf = $this->service->start($this->case, $this->template('Litigasi Sivil - Plaintif'), Carbon::parse('2026-03-02'), $this->user->id);

        foreach (['jid', 'defence_received', 'reply', 'appeal', 'enforce'] as $key) {
            $this->assertSame('waiting', $this->step($wf, $key)->status, $key);
            $this->assertNull($this->step($wf, $key)->due_date, $key);
        }
        $this->assertSame('pending', $this->step($wf, 'appearance_check')->status);
        $this->assertTrue($this->step($wf, 'judgment')->records_judgment);
        $this->assertTrue($this->step($wf, 'appeal')->appeal_deadline);
        $this->assertNull($wf->fresh()->completed_at);
    }

    public function test_outcome_opens_and_skips_steps_and_reopen_reverts(): void
    {
        $wf = $this->service->start($this->case, $this->template('Litigasi Sivil - Plaintif'), Carbon::parse('2026-03-02'), $this->user->id);
        $check = $this->step($wf, 'appearance_check');

        $this->service->complete($check, Carbon::parse('2026-03-20'), null, $this->user->id, 'Defendan gagal hadir');

        $this->assertSame('Defendan gagal hadir', $check->fresh()->outcome);
        $this->assertSame('pending', $this->step($wf, 'jid')->status);
        $this->assertSame($check->id, $this->step($wf, 'jid')->branch_step_id);
        $this->assertSame('skipped', $this->step($wf, 'defence_received')->status);
        $this->assertSame('skipped', $this->step($wf, 'reply')->status);

        $this->service->reopen($check->fresh()->setRelation('workflow', $wf));

        $this->assertNull($check->fresh()->outcome);
        foreach (['jid', 'defence_received', 'reply'] as $key) {
            $this->assertSame('waiting', $this->step($wf, $key)->status, $key);
            $this->assertNull($this->step($wf, $key)->branch_step_id, $key);
        }
    }

    public function test_unknown_outcome_changes_nothing_else(): void
    {
        $wf = $this->service->start($this->case, $this->template('Litigasi Sivil - Plaintif'), Carbon::parse('2026-03-02'), $this->user->id);
        $this->service->complete($this->step($wf, 'appearance_check'), Carbon::parse('2026-03-20'), null, $this->user->id, 'Not an option');

        $this->assertNull($this->step($wf, 'appearance_check')->outcome);
        $this->assertSame('waiting', $this->step($wf, 'jid')->status);
    }

    public function test_judgment_sets_the_appeal_deadline_by_court_level(): void
    {
        $wf = $this->service->start($this->case, $this->template('Litigasi Sivil - Plaintif'), Carbon::parse('2026-01-05'), $this->user->id);
        $judgment = $this->step($wf, 'judgment');

        // Subordinate court: 14 days from the judgment (Mon 2 Mar -> Mon 16 Mar)
        $this->service->recordJudgment($this->case, ['judgment_date' => '2026-03-02', 'judgment_result' => 'lost', 'court_level' => 'rendah'], $this->user->id);
        $this->service->complete($judgment, Carbon::parse('2026-03-02'), null, $this->user->id, 'Kalah');

        $this->assertSame('lost', $this->case->fresh()->judgment_result);
        $this->assertSame('pending', $this->step($wf, 'appeal')->status);
        $this->assertSame('skipped', $this->step($wf, 'enforce')->status);
        $this->assertSame('2026-03-16', $this->step($wf, 'appeal')->due_date->toDateString());
        $this->assertSame(1, \App\Models\CaseTimeline::where('case_id', $this->case->id)->where('event_type', 'judgment')->count());

        // High Court: 1 month (Thu 2 Apr)
        $this->service->recordJudgment($this->case->fresh(), ['judgment_date' => '2026-03-02', 'judgment_result' => 'lost', 'court_level' => 'tinggi'], $this->user->id);
        $this->assertSame('2026-04-02', $this->step($wf, 'appeal')->due_date->toDateString());
        $this->assertSame('2026-04-02', Judgment::caseDeadline($this->case->fresh())->toDateString());
    }

    public function test_sla_in_months(): void
    {
        $template = $this->template('Korporat & Komersial');
        $template->steps->first()->update(['sla_days' => null, 'sla_months' => 1]);
        $wf = $this->service->start($this->case, $template->fresh('steps'), Carbon::parse('2026-01-31'), $this->user->id);

        // 31 Jan + 1 month = 28 Feb 2026 (Saturday) -> next working day
        $this->assertSame('2026-03-02', $wf->steps()->orderBy('sort_order')->first()->due_date->toDateString());
    }

    public function test_added_stage_counts_from_its_own_date_and_keeps_keys_apart(): void
    {
        $wf = $this->service->start($this->case, $this->template('Litigasi Sivil - Plaintif'), Carbon::parse('2026-01-05'), $this->user->id);
        $enforcement = $this->template('Penguatkuasaan Penghakiman (Peringkat Tambahan)');

        $this->service->appendTemplate($wf, $enforcement, Carbon::parse('2026-06-01'));
        $this->service->appendTemplate($wf, $enforcement, Carbon::parse('2026-07-01'));

        $method = $this->step($wf, 'method');
        $method2 = $this->step($wf, 'method_2');
        $this->assertSame('2026-06-15', $method->due_date->toDateString()); // 14 days from its own start
        $this->assertSame('waiting', $this->step($wf, 'gn_file')->status);
        $this->assertContains('gn_file_2', $method2->outcomes[0]['activate']);

        $this->service->complete($method2, Carbon::parse('2026-07-02'), null, $this->user->id, 'Garnishee');
        $this->assertSame('pending', $this->step($wf, 'gn_file_2')->status);
        $this->assertSame('waiting', $this->step($wf, 'gn_file')->status);
    }

    public function test_changing_workflow_carries_the_outcome_over(): void
    {
        $template = $this->template('Litigasi Sivil - Plaintif');
        $wf = $this->service->start($this->case, $template, Carbon::parse('2026-01-05'), $this->user->id);
        $this->service->complete($this->step($wf, 'appearance_check'), Carbon::parse('2026-02-01'), null, $this->user->id, 'Defendan hadir');

        $new = $this->service->replace($this->case, $template, Carbon::parse('2026-01-05'), $this->user->id, true);

        $this->assertSame('Defendan hadir', $this->step($new, 'appearance_check')->outcome);
        $this->assertSame('pending', $this->step($new, 'defence_received')->status);
        $this->assertSame('skipped', $this->step($new, 'jid')->status);
        $this->assertNotNull($this->step($new, 'jid')->branch_step_id);
    }

    public function test_starter_templates_get_branches_only_when_unchanged(): void
    {
        $plaintiff = $this->template('Litigasi Sivil - Plaintif');
        $defendant = $this->template('Litigasi Sivil - Defendan');
        // Simulate templates installed before branches existed; edit one of them
        \App\Models\WorkflowTemplateStep::whereIn('workflow_template_id', [$plaintiff->id, $defendant->id])
            ->update(['outcomes' => null, 'step_key' => null, 'records_judgment' => false, 'appeal_deadline' => false]);
        $plaintiff->steps()->where('title', 'Penguatkuasaan penghakiman')->update(['description' => 'WSS, Garnishee, Saman Penghutang Penghakiman, Kebankrapan / Penggulungan.']);
        $defendant->steps->first()->update(['title' => 'Edited by the firm']);

        DefaultWorkflowTemplates::upgradeBranches($this->firm->id);

        $this->assertNotNull($plaintiff->steps()->where('title', 'Keputusan / Penghakiman')->first()->outcomes);
        $this->assertNull($defendant->steps()->where('title', 'Keputusan / Penghakiman')->first()->outcomes);
        $judgment = $plaintiff->steps()->where('title', 'Keputusan / Penghakiman')->first();
        $this->assertSame('judgment', $judgment->step_key);
        $this->assertTrue($judgment->records_judgment);
        $this->assertTrue($plaintiff->steps()->where('step_key', 'appeal')->first()->appeal_deadline);
        $this->assertStringContainsString('Add Stage', $plaintiff->steps()->where('step_key', 'enforce')->first()->description);
    }

    public function test_addons_install_once_and_not_for_firms_without_templates(): void
    {
        $addon = 'Penguatkuasaan Penghakiman (Peringkat Tambahan)';
        WorkflowTemplate::withoutGlobalScope(FirmScope::class)->where('firm_id', $this->firm->id)->where('name', $addon)->delete();
        $this->assertSame(1, DefaultWorkflowTemplates::installMissingAddons($this->firm->id));
        $this->assertSame(0, DefaultWorkflowTemplates::installMissingAddons($this->firm->id));

        $empty = Firm::create(['name' => 'Empty Firm', 'status' => 'active']);
        $this->assertSame(0, DefaultWorkflowTemplates::installMissingAddons($empty->id));
        $this->assertGreaterThan(0, DefaultWorkflowTemplates::install($empty->id));
    }

    public function test_appeal_deadline_edge_cases(): void
    {
        // 31 Jan + 1 month = 28 Feb 2026 (Sat) -> Mon 2 Mar
        $this->assertSame('2026-03-02', Judgment::appealDeadline(Carbon::parse('2026-01-31'), 'tinggi', $this->firm->id)->toDateString());
        // Fri 6 Mar + 14 days = Fri 20 Mar; Sun 1 Mar + 14 = Sun 15 Mar -> Mon 16 Mar
        $this->assertSame('2026-03-20', Judgment::appealDeadline(Carbon::parse('2026-03-06'), 'rendah', $this->firm->id)->toDateString());
        $this->assertSame('2026-03-16', Judgment::appealDeadline(Carbon::parse('2026-03-01'), 'rendah', $this->firm->id)->toDateString());
        $this->assertNull(Judgment::appealDeadline(Carbon::parse('2026-03-01'), 'persekutuan', $this->firm->id));
        $this->assertNull(Judgment::appealDeadline(null, 'tinggi', $this->firm->id));
    }

    public function test_reopen_keeps_what_other_outcomes_still_decide(): void
    {
        $wf = $this->service->start($this->case, $this->template('Litigasi Sivil - Plaintif'), Carbon::parse('2026-01-05'), $this->user->id);
        // Judgment "Kalah" opens appeal; mediation "Selesai" (ticked later) skips it; reopening mediation brings it back to pending
        $this->service->complete($this->step($wf, 'judgment'), Carbon::parse('2026-03-02'), null, $this->user->id, 'Kalah');
        $mediation = $this->step($wf, 'mediation');
        $this->service->complete($mediation, Carbon::parse('2026-03-03'), null, $this->user->id, 'Selesai (penyelesaian dicapai)');
        $this->assertSame('skipped', $this->step($wf, 'appeal')->status);

        $this->service->reopen($mediation->fresh()->setRelation('workflow', $wf));
        $this->assertSame('pending', $this->step($wf, 'appeal')->status);
        $this->assertSame($this->step($wf, 'judgment')->id, $this->step($wf, 'appeal')->branch_step_id);
    }

    public function test_changing_workflow_keeps_open_steps_open_without_an_outcome(): void
    {
        $template = $this->template('Litigasi Sivil - Plaintif');
        $wf = $this->service->start($this->case, $template, Carbon::parse('2026-01-05'), $this->user->id);
        // Like a workflow started before branches existed: no outcome chosen, reply to do
        $this->service->complete($this->step($wf, 'appearance_check'), Carbon::parse('2026-02-01'), null, $this->user->id);
        $this->service->activate($this->step($wf, 'reply')->setRelation('workflow', $wf));

        $new = $this->service->replace($this->case, $template, Carbon::parse('2026-01-05'), $this->user->id, true);

        $this->assertSame('pending', $this->step($new, 'reply')->status);
        $this->assertSame('waiting', $this->step($new, 'jid')->status);
    }
}
