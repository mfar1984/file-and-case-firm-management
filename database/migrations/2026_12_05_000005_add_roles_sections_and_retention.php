<?php

use App\Services\FirmReferenceData;
use App\Support\LegalConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Party roles (case_parties.role) and our client's role (cases.client_role)
 * - Closed date and file retention date on cases (backfilled for closed cases)
 * - Family (FAM) and Corporate (CORP) sections and case types for every firm;
 *   firms without any section types get a copy of firm 1's first
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_parties', function (Blueprint $t) {
            if (! Schema::hasColumn('case_parties', 'role')) {
                $t->string('role', 100)->nullable()->after('party_type');
            }
        });

        Schema::table('cases', function (Blueprint $t) {
            if (! Schema::hasColumn('cases', 'client_role')) {
                $t->string('client_role', 100)->nullable()->after('section');
            }
            if (! Schema::hasColumn('cases', 'closed_at')) {
                $t->date('closed_at')->nullable()->after('case_status_id');
            }
            if (! Schema::hasColumn('cases', 'retention_until')) {
                $t->date('retention_until')->nullable()->index()->after('closed_at');
            }
        });

        $this->addSections();
        $this->backfillClosedCases();

        if (Schema::hasTable('workflow_templates')) {
            DB::table('workflow_templates')->whereNull('section_code')->where('name', 'like', 'Keluarga%')->update(['section_code' => 'FAM']);
            DB::table('workflow_templates')->whereNull('section_code')->where('name', 'like', 'Korporat%')->update(['section_code' => 'CORP']);
        }
    }

    private function addSections(): void
    {
        $now = now();
        $sourceFirm = DB::table('section_types')->whereNotNull('firm_id')->orderBy('firm_id')->value('firm_id');
        $refs = app(FirmReferenceData::class);

        $new = [
            'FAM' => [
                'name' => 'Family', 'description' => 'Civil (non-Muslim) and Syariah family matters',
                'case_type' => 'Family',
                'documents' => [
                    'divorce_petition' => 'Divorce Petition',
                    'joint_petition' => 'Joint Petition (Section 52 LRA)',
                    'syariah_application' => 'Syariah Court Application',
                    'others' => 'Others',
                ],
            ],
            'CORP' => [
                'name' => 'Corporate & Commercial', 'description' => 'Agreements, transactions and corporate advisory',
                'case_type' => 'Corporate & Commercial',
                'documents' => [
                    'term_sheet' => 'Term Sheet / MOU',
                    'agreement' => 'Agreement',
                    'others' => 'Others',
                ],
            ],
        ];

        foreach (DB::table('firms')->pluck('id') as $firmId) {
            if ($sourceFirm && $sourceFirm !== $firmId) {
                $refs->copySections((int) $sourceFirm, (int) $firmId);
            }

            foreach ($new as $code => $def) {
                if (! DB::table('section_types')->where('firm_id', $firmId)->where('code', $code)->exists()) {
                    $sectionId = DB::table('section_types')->insertGetId([
                        'code' => $code, 'name' => $def['name'], 'description' => $def['description'],
                        'status' => 'active', 'firm_id' => $firmId, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $order = 1;
                    foreach ($def['documents'] as $docCode => $docName) {
                        DB::table('case_initiating_documents')->insert([
                            'section_type_id' => $sectionId, 'document_name' => $docName, 'document_code' => $docCode,
                            'sort_order' => $order++, 'status' => 'active', 'firm_id' => $firmId,
                            'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                }

                if (! DB::table('case_types')->where('firm_id', $firmId)->where('code', $code)->exists()) {
                    DB::table('case_types')->insert([
                        'code' => $code, 'description' => $def['case_type'], 'status' => 'active',
                        'firm_id' => $firmId, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    private function backfillClosedCases(): void
    {
        $closedStatusIds = DB::table('case_statuses')->get(['id', 'name'])
            ->filter(fn ($s) => LegalConfig::isClosedStatusName($s->name))
            ->pluck('id');
        $sectionCodes = DB::table('section_types')->pluck('code', 'id');

        DB::table('cases')->whereIn('case_status_id', $closedStatusIds)->whereNull('closed_at')
            ->get(['id', 'section', 'updated_at'])
            ->each(function ($case) use ($sectionCodes) {
                $closed = \Carbon\Carbon::parse($case->updated_at)->startOfDay();
                $years = LegalConfig::retentionYears($sectionCodes[$case->section] ?? null);
                DB::table('cases')->where('id', $case->id)->update([
                    'closed_at' => $closed->toDateString(),
                    'retention_until' => $closed->copy()->addYears($years)->toDateString(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $t) {
            $t->dropColumn(['client_role', 'closed_at', 'retention_until']);
        });
        Schema::table('case_parties', function (Blueprint $t) {
            $t->dropColumn('role');
        });
    }
};
