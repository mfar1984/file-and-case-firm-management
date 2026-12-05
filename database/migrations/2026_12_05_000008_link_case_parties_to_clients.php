<?php

use App\Support\LegalConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A case party that is one of our clients now points at the client record
 * (case_parties.client_id) instead of being matched by name or IC. Opposing
 * parties have no client_id. cases.client_side records which side we act for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_parties', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('case_id')->constrained('clients')->nullOnDelete();
        });

        Schema::table('cases', function (Blueprint $table) {
            $table->string('client_side', 20)->nullable()->after('client_role');
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('case_parties', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_id');
        });

        Schema::table('cases', function (Blueprint $table) {
            $table->dropColumn('client_side');
        });
    }

    private function backfill(): void
    {
        $sectionCodes = DB::table('section_types')->pluck('code', 'id');
        $normalise = fn ($ic) => strtoupper(preg_replace('/[\s\-]/', '', (string) $ic));

        foreach (DB::table('cases')->get(['id', 'firm_id', 'section', 'client_role']) as $case) {
            // Which side do we act for? Only when the role belongs to exactly one side.
            $side = null;
            if ($case->client_role) {
                $code = $sectionCodes[$case->section] ?? $case->section;
                $sides = LegalConfig::sides(is_string($code) ? $code : null);
                $inApplicant = in_array($case->client_role, $sides['applicant']['roles'], true);
                $inRespondent = in_array($case->client_role, $sides['respondent']['roles'], true);
                $side = $inApplicant && ! $inRespondent ? 'applicant' : (! $inApplicant && $inRespondent ? 'respondent' : null);
                if ($side) {
                    DB::table('cases')->where('id', $case->id)->update(['client_side' => $side]);
                }
            }

            $clients = DB::table('clients')->where('firm_id', $case->firm_id)
                ->whereNotNull('ic_passport')->where('ic_passport', '!=', '')
                ->get(['id', 'ic_passport', 'party_type'])
                ->keyBy(fn ($c) => $normalise($c->ic_passport));

            foreach (DB::table('case_parties')->where('case_id', $case->id)->get(['id', 'party_type', 'ic_passport']) as $party) {
                $ic = $normalise($party->ic_passport);
                $client = $ic !== '' ? $clients->get($ic) : null;
                if (! $client) {
                    continue;
                }
                $partySide = in_array($party->party_type, ['plaintiff', 'applicant'], true) ? 'applicant' : 'respondent';
                // Link only parties on our side. Without a known side, fall back to
                // the side the client was registered for under the old screens.
                $ours = $side ? $partySide === $side : $partySide === ($client->party_type === 'respondent' ? 'respondent' : 'applicant');
                if ($ours) {
                    DB::table('case_parties')->where('id', $party->id)->update(['client_id' => $client->id]);
                }
            }
        }
    }
};
