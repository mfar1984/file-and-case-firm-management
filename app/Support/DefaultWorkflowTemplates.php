<?php

namespace App\Support;

use App\Models\WorkflowTemplate;
use App\Models\WorkflowTemplateStep;
use App\Scopes\FirmScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Starter workflow templates, based on the firm's legal case management
 * framework (intake, per-module steps, closing). Firms can edit them in
 * Settings > Workflow. Step keys are only used to link SLA bases here.
 *
 * Step format: [key, stage, title, description, sla_days, base_key, optional]
 * base_key null = SLA counted from the workflow start date.
 */
class DefaultWorkflowTemplates
{
    /**
     * Steps that ask for a document when they are marked done:
     * step key => [file type code, what to attach].
     */
    public const ATTACHMENTS = [
        'engage' => ['contract', 'Engagement Letter / Warrant to Act yang telah ditandatangani'],
        'search' => ['evidence', 'Hasil carian SSM / Insolvensi / Tanah'],
        'land_search' => ['evidence', 'Hasil carian tanah'],
        'bankruptcy_search' => ['evidence', 'Hasil carian insolvensi / SSM'],
        'lod' => ['correspondence', 'Salinan Surat Tuntutan (LOD) yang dihantar & bukti penghantaran (AR Kad / e-mel)'],
        'file_writ' => ['court_document', 'Writ / Saman Pemula & Pernyataan Tuntutan yang dimeteraikan'],
        'service' => ['court_document', 'Bukti penyerahan (akuan terima / AR Kad)'],
        'aos' => ['court_document', 'Afidavit Penyampaian yang difailkan'],
        'jid' => ['court_document', 'Penghakiman Ingkar Kehadiran (JID) yang dimeteraikan'],
        'reply' => ['court_document', 'Jawapan kepada Pembelaan yang difailkan'],
        'writ_received' => ['court_document', 'Salinan Writ / Saman yang diterima'],
        'appearance' => ['court_document', 'Memorandum Kehadiran yang difailkan'],
        'defence' => ['court_document', 'Pernyataan Pembelaan yang difailkan'],
        'set_aside' => ['court_document', 'Permohonan mengetepikan JID yang difailkan'],
        'judgment' => ['court_document', 'Perintah / penghakiman bermeterai'],
        'appeal' => ['court_document', 'Notis Rayuan yang difailkan'],
        'spa_signed' => ['contract', 'SPA & Borang 14A yang telah ditandatangani'],
        'stamping' => ['contract', 'Sijil setem / dokumen yang telah disetem'],
        'registration' => ['other', 'Borang yang telah didaftarkan / carian selepas pendaftaran'],
        'ckht' => ['other', 'Akuan penerimaan e-CKHT'],
        'loan_docs' => ['contract', 'Facility Agreement & Gadaian / Deed of Assignment yang ditandatangani'],
        'petition' => ['court_document', 'Petisyen yang difailkan'],
        'application' => ['court_document', 'Permohonan yang difailkan'],
        'apply' => ['court_document', 'Permohonan Geran Probet yang difailkan'],
        'grant' => ['court_document', 'Geran Probet'],
        'order' => ['court_document', 'Perintah Mahkamah Syariah'],
        'nisi' => ['court_document', 'Dekri Nisi'],
        'absolute' => ['court_document', 'Dekri Mutlak'],
        'distribute' => ['court_document', 'Surat Ikatan / Perintah Pembahagian'],
        'charge' => ['court_document', 'Kertas pertuduhan'],
        'signing' => ['contract', 'Perjanjian yang telah ditandatangani'],
        'stamp' => ['contract', 'Perjanjian yang telah disetem'],
        'return_docs' => ['correspondence', 'Akuan terima dokumen asal yang ditandatangani klien'],
        'closing_letter' => ['correspondence', 'Surat Tutup Fail yang dihantar'],
    ];

    /** Step title => [file type code, what to attach], for updating existing templates. */
    public static function attachmentsByTitle(): array
    {
        $byTitle = [];
        foreach (self::definitions() as $def) {
            foreach ($def['steps'] as [$key, , $title]) {
                if (isset(self::ATTACHMENTS[$key])) {
                    $byTitle[$title] = self::ATTACHMENTS[$key];
                }
            }
        }

        return $byTitle;
    }

    private static function intake(): array
    {
        return [
            ['conflict', 'Pembukaan Fail', 'Semakan Konflik (Conflict Check)', 'Semak nama pihak lawan dan klien sedia ada dalam pangkalan data.', 3, null, false],
            ['kyc', 'Pembukaan Fail', 'KYC / CDD (AMLA)', 'Rekod dan simpan salinan IC / Pasport / No. Pendaftaran Syarikat (SSM).', 7, null, false],
            ['engage', 'Pembukaan Fail', 'Engagement Letter / Warrant to Act', 'Jana, dapatkan tandatangan dan muat naik surat pelantikan.', 7, null, false],
            ['ledger', 'Pembukaan Fail', 'Buka lejar akaun klien (Deposit / Retainer)', 'Rekod deposit atau retainer yang diterima, jika ada.', null, null, true],
        ];
    }

    private static function closing(string $retention): array
    {
        return [
            ['final_bill', 'Penutupan Fail', 'Invois muktamad & penyelarasan akaun', 'Keluarkan invois muktamad, semak disbursement dan pulangkan baki deposit klien (jika ada).', null, null, false],
            ['return_docs', 'Penutupan Fail', 'Serah dokumen asal kepada klien', 'Geran / perjanjian asal / perintah bermeterai, berserta rekod akuan terima.', null, null, false],
            ['closing_letter', 'Penutupan Fail', 'Hantar Surat Tutup Fail & tukar status kes kepada Closed', 'Notis rasmi penamatan tugasan kepada klien.', null, null, false],
            ['archive', 'Penutupan Fail', 'Arkib fail', "Simpan fail sekurang-kurangnya {$retention} (Aturan 18.01 Majlis Peguam).", null, null, false],
        ];
    }

    private static function civilCommon(): array
    {
        return [
            ['interloc', 'Interlokutori', 'Permohonan interlokutori (jika ada)', 'Cth: Penghakiman Terus (A.14), Pembatalan (A.18 k.19), Injunksi, Penzahiran Dokumen.', null, null, true],
            ['ptcm_bundle', 'Pengurusan Kes (PTCM)', 'Ikatan Pliding & Ikatan Dokumen Bersama', null, null, null, false],
            ['ptcm_facts', 'Pengurusan Kes (PTCM)', 'Fakta Dipersetujui & Isu Untuk Dibicarakan', null, null, null, false],
            ['ptcm_witness', 'Pengurusan Kes (PTCM)', 'Pernyataan Saksi', null, null, null, false],
            ['mediation', 'Mediasi', 'Mediasi (jika diarahkan / dipersetujui)', 'Rekod tarikh mediasi dan keputusan (Selesai / Gagal → terus ke bicara).', null, null, true],
            ['trial', 'Perbicaraan', 'Perbicaraan penuh (Trial)', 'Rekod tarikh bicara dan pemeriksaan saksi.', null, null, false],
            ['submissions', 'Perbicaraan', 'Penghujahan Bertulis & Lisan', null, null, null, false],
            ['judgment', 'Keputusan', 'Keputusan / Penghakiman', 'Rekod keputusan mahkamah dan muat naik draf / perintah bermeterai.', null, null, false],
            ['appeal', 'Pasca-Penghakiman', 'Failkan Notis Rayuan (jika tidak berpuas hati)', 'Lazimnya 14 hari (Mahkamah Rendah) atau 1 bulan (Mahkamah Tinggi) dari tarikh keputusan. Semak had masa sebenar.', 14, 'judgment', true],
            ['enforce', 'Pasca-Penghakiman', 'Penguatkuasaan penghakiman', 'WSS, Garnishee, Saman Penghutang Penghakiman, Kebankrapan / Penggulungan.', null, null, true],
        ];
    }

    public static function definitions(): array
    {
        return [
            [
                'name' => 'Litigasi Sivil - Plaintif', 'section' => 'CA', 'side' => 'applicant', 'role' => 'Plaintiff',
                'description' => 'Anak guam menyaman (Plaintif).',
                'steps' => array_merge(self::intake(), [
                    ['search', 'Pra-Tindakan', 'Carian SSM / Insolvensi / Tanah', null, null, null, false],
                    ['lod', 'Pra-Tindakan', 'Hantar Surat Tuntutan (LOD)', null, null, null, false],
                    ['lod_expiry', 'Pra-Tindakan', 'Tempoh LOD tamat - semak respon', 'Lazimnya 7 atau 14 hari dari tarikh LOD.', 14, 'lod', false],
                    ['file_writ', 'Pemfailan', 'Failkan Writ Saman & Pernyataan Tuntutan (atau Saman Pemula & Afidavit)', 'Melalui e-Filing.', null, null, false],
                    ['service', 'Penyerahan', 'Serah dokumen bermeterai kepada Defendan', null, null, null, false],
                    ['aos', 'Penyerahan', 'Failkan Afidavit Penyampaian', null, null, null, false],
                    ['appearance_check', 'Respon Defendan', 'Semak Memorandum Kehadiran Defendan', 'Jika tiada kehadiran selepas 14 hari, failkan JID.', 14, 'service', false],
                    ['jid', 'Respon Defendan', 'Failkan Penghakiman Ingkar Kehadiran (JID)', 'Hanya jika Defendan gagal hadir.', null, null, true],
                    ['defence_received', 'Respon Defendan', 'Terima Pernyataan Pembelaan', null, null, null, true],
                    ['reply', 'Respon Defendan', 'Failkan Jawapan kepada Pembelaan', null, 14, 'defence_received', true],
                ], self::civilCommon(), self::closing('6 tahun (12 tahun jika penghakiman belum dikuatkuasakan)')),
            ],
            [
                'name' => 'Litigasi Sivil - Defendan', 'section' => 'CA', 'side' => 'respondent', 'role' => 'Defendant',
                'description' => 'Anak guam disaman (Defendan).',
                'steps' => array_merge(self::intake(), [
                    ['writ_received', 'Penerimaan Saman', 'Rekod tarikh terima Writ / Saman & semak had masa (Limitation)', 'Tandakan selesai dengan tarikh Writ diterima: tarikh akhir seterusnya dikira dari tarikh ini.', null, null, false],
                    ['appearance', 'Kehadiran', 'Failkan Memorandum Kehadiran', '14 hari dari tarikh terima Writ (Semenanjung).', 14, 'writ_received', false],
                    ['defence', 'Pembelaan', 'Failkan Pernyataan Pembelaan (+ Tuntutan Balas jika ada)', '14 hari selepas tempoh kehadiran tamat / serahan Pernyataan Tuntutan.', 14, 'appearance', false],
                    ['jid_order', 'Kes Khas', 'Terima perintah JID (jika terlepas tarikh)', null, null, null, true],
                    ['set_aside', 'Kes Khas', 'Failkan permohonan mengetepikan JID', '30 hari dari penerimaan perintah JID.', 30, 'jid_order', true],
                ], self::civilCommon(), self::closing('6 tahun')),
            ],
            [
                'name' => 'Conveyancing / Hartanah', 'section' => 'CVY', 'role' => 'Penjual / Pembeli / Bank',
                'description' => 'Jual beli hartanah, pinjaman dan pendaftaran.',
                'steps' => array_merge(self::intake(), [
                    ['land_search', 'Semakan Awal', 'Carian Tanah (rasmi / persendirian)', null, null, null, false],
                    ['bankruptcy_search', 'Semakan Awal', 'Carian Insolvensi / Kebankrapan & SSM', null, null, null, false],
                    ['spa_draft', 'Perjanjian Jual Beli', 'Draf & semak SPA', null, null, null, false],
                    ['spa_signed', 'Perjanjian Jual Beli', 'Tandatangan SPA & Borang 14A / MOT', 'Tarikh selesai = tarikh SPA. Tarikh akhir CKHT dan penyempurnaan dikira dari tarikh ini.', null, null, false],
                    ['deposit', 'Perjanjian Jual Beli', 'Rekod bayaran deposit (lazimnya 10%)', null, null, null, false],
                    ['ckht', 'CKHT / RPGT', 'Failkan e-CKHT (CKHT 1A / 2A / 3) di LHDN', '60 hari dari tarikh SPA / tarikh tidak bersyarat.', 60, 'spa_signed', false],
                    ['consent', 'Kebenaran Negeri', 'Mohon kebenaran pindahmilik (State Consent)', 'Jika ada sekatan kepentingan: pajakan, kuota Bumiputera, kos rendah.', null, null, true],
                    ['loan_docs', 'Pinjaman Bank', 'Facility Agreement & Gadaian (Borang 16A) / Deed of Assignment', null, null, null, true],
                    ['redemption', 'Pinjaman Bank', 'Penyata Penebusan (Redemption Statement)', 'Jika hartanah masih dicagar pada bank penjual.', null, null, true],
                    ['stamping', 'Duti Setem & Pendaftaran', 'Hantar Borang 14A ke LHDN (STAMPS) & bayar duti setem', null, null, null, false],
                    ['balance', 'Duti Setem & Pendaftaran', 'Jelaskan Baki Harga Belian', 'Lazimnya 3 bulan (+1 bulan lanjutan) dari tarikh SPA. Ubah ikut SPA.', 90, 'spa_signed', false],
                    ['registration', 'Duti Setem & Pendaftaran', 'Daftar Borang 14A, 16A & 16N di Pejabat Tanah', null, null, null, false],
                    ['vp', 'Serahan Kunci', 'Semak bil utiliti / cukai & serah kunci (Vacant Possession)', null, null, null, false],
                ], self::closing('12 tahun')),
            ],
            [
                'name' => 'Keluarga - Sivil (Bukan Islam)', 'section' => 'FAM', 'role' => 'Pempetisyen / Responden',
                'description' => 'Perceraian sivil: petisyen atau petisyen bersama.',
                'steps' => array_merge(self::intake(), [
                    ['jpn', 'Prosiding', 'Rujukan JPN (Tribunal Perkahwinan)', null, null, null, false],
                    ['petition', 'Prosiding', 'Failkan Petisyen', null, null, null, false],
                    ['hearing', 'Prosiding', 'Pendengaran', null, null, null, false],
                    ['nisi', 'Dekri', 'Dekri Nisi', null, null, null, false],
                    ['absolute', 'Dekri', 'Mohon Dekri Mutlak', '3 bulan selepas Dekri Nisi.', 90, 'nisi', false],
                ], self::closing('6 tahun')),
            ],
            [
                'name' => 'Keluarga - Syariah', 'section' => 'FAM', 'role' => 'Plaintif / Defendan',
                'description' => 'Cerai, fasakh, taklik, hadanah, nafkah, harta sepencarian.',
                'steps' => array_merge(self::intake(), [
                    ['application', 'Prosiding', 'Failkan permohonan di Mahkamah Syariah', 'Cerai / Fasakh / Taklik / Hadanah / Nafkah / Harta Sepencarian.', null, null, false],
                    ['jkp', 'Prosiding', 'Proses JKP / Hakam', null, null, null, false],
                    ['trial', 'Prosiding', 'Perbicaraan', null, null, null, false],
                    ['order', 'Keputusan', 'Perintah Mahkamah Syariah', null, null, null, false],
                ], self::closing('6 tahun')),
            ],
            [
                'name' => 'Probet - Ada Wasiat', 'section' => 'PB', 'side' => 'applicant', 'role' => 'Wasi (Executor)',
                'description' => 'Permohonan Geran Probet di Mahkamah Tinggi.',
                'steps' => array_merge(self::intake(), [
                    ['assets', 'Permohonan', 'Kumpul senarai aset & liabiliti si mati', null, null, null, false],
                    ['apply', 'Permohonan', 'Failkan permohonan Geran Probet (Mahkamah Tinggi)', null, null, null, false],
                    ['hearing', 'Permohonan', 'Pendengaran', null, null, null, false],
                    ['grant', 'Permohonan', 'Pengeluaran Geran Probet', null, null, null, false],
                    ['debts', 'Pentadbiran', 'Selesaikan hutang si mati', null, null, null, false],
                    ['distribute', 'Pentadbiran', 'Failkan Surat Ikatan / Perintah Pembahagian kepada waris', null, null, null, false],
                ], self::closing('12 tahun')),
            ],
            [
                'name' => 'Probet - Tiada Wasiat (Surat Kuasa Mentadbir)', 'section' => 'PB', 'side' => 'applicant', 'role' => 'Pentadbir',
                'description' => 'Surat Kuasa Mentadbir di Mahkamah Tinggi / Amanah Raya / Pusaka Kecil.',
                'steps' => array_merge(self::intake(), [
                    ['assets', 'Permohonan', 'Kumpul senarai aset & liabiliti si mati', null, null, null, false],
                    ['apply', 'Permohonan', 'Failkan permohonan Surat Kuasa Mentadbir (LA)', 'Mahkamah Tinggi / Amanah Raya / Pusaka Kecil.', null, null, false],
                    ['hearing', 'Permohonan', 'Pendengaran', null, null, null, false],
                    ['grant', 'Permohonan', 'Pengeluaran Surat Kuasa Mentadbir', null, null, null, false],
                    ['debts', 'Pentadbiran', 'Selesaikan hutang si mati', null, null, null, false],
                    ['distribute', 'Pentadbiran', 'Failkan Surat Ikatan / Perintah Pembahagian kepada waris', null, null, null, false],
                ], self::closing('12 tahun')),
            ],
            [
                'name' => 'Litigasi Jenayah - Pembelaan', 'section' => 'CR', 'side' => 'respondent', 'role' => 'Tertuduh',
                'description' => 'Pendakwa Raya lwn Tertuduh.',
                'steps' => array_merge(self::intake(), [
                    ['arrest', 'Siasatan', 'Tangkapan / Reman / Kertas Siasatan (IP)', null, null, null, false],
                    ['charge', 'Pertuduhan', 'Pertuduhan di mahkamah & jaminan (Bail)', null, null, null, false],
                    ['s51a', 'Pengurusan Kes', 'Pengurusan kes & serahan dokumen (Seksyen 51A KTJ)', null, null, null, false],
                    ['representation', 'Pengurusan Kes', 'Surat Representasi (jika memohon gugur / pinda pertuduhan)', null, null, null, true],
                    ['plea_trial', 'Perbicaraan', 'Pengakuan bersalah ATAU perbicaraan penuh', null, null, null, false],
                    ['sentence', 'Keputusan', 'Mitigasi & hukuman', null, null, null, false],
                    ['appeal', 'Rayuan', 'Failkan Notis Rayuan (jika ada)', '14 hari dari tarikh keputusan / hukuman.', 14, 'sentence', true],
                ], self::closing('6 tahun')),
            ],
            [
                'name' => 'Korporat & Komersial', 'section' => 'CORP', 'role' => 'Pihak Berkontrak',
                'description' => 'Rundingan, due diligence, perjanjian dan penyeteman.',
                'steps' => array_merge(self::intake(), [
                    ['term_sheet', 'Rundingan', 'Perundingan terma (Term Sheet / MOU)', null, null, null, false],
                    ['dd', 'Due Diligence', 'Due Diligence (kewangan, perundangan, pematuhan)', null, null, null, false],
                    ['draft', 'Dokumentasi', 'Draf & semak perjanjian (SHA / JVA / Service Agreement / NDA)', null, null, null, false],
                    ['signing', 'Penyempurnaan', 'Tandatangan & penyempurnaan (Closing)', null, null, null, false],
                    ['stamp', 'Penyempurnaan', 'Penyeteman perjanjian (Stamping)', 'Lazimnya dalam 30 hari dari tarikh tandatangan.', 30, 'signing', false],
                ], self::closing('6 tahun')),
            ],
        ];
    }

    /** Install the starter templates for a firm that has none. Returns templates created. */
    public static function install(int $firmId): int
    {
        if (WorkflowTemplate::withoutGlobalScope(FirmScope::class)->where('firm_id', $firmId)->exists()) {
            return 0;
        }

        // Older migrations call this before later columns exist
        $hasSide = Schema::hasColumn('workflow_templates', 'client_side');
        $hasAttach = Schema::hasColumn('workflow_template_steps', 'requires_attachment');

        return DB::transaction(function () use ($firmId, $hasSide, $hasAttach) {
            $count = 0;
            foreach (self::definitions() as $order => $def) {
                $template = WorkflowTemplate::withoutGlobalScope(FirmScope::class)->create([
                    'firm_id' => $firmId,
                    'name' => $def['name'],
                    'section_code' => $def['section'],
                    'client_role' => $def['role'],
                    'description' => $def['description'],
                    'sort_order' => ($order + 1) * 10,
                ] + ($hasSide ? ['client_side' => $def['side'] ?? null] : []));

                $ids = [];
                foreach ($def['steps'] as $i => [$key, $stage, $title, $desc, $sla, $baseKey, $optional]) {
                    $attach = $hasAttach ? [
                        'requires_attachment' => isset(self::ATTACHMENTS[$key]),
                        'attachment_file_type' => self::ATTACHMENTS[$key][0] ?? null,
                        'attachment_hint' => self::ATTACHMENTS[$key][1] ?? null,
                    ] : [];
                    $ids[$key] = WorkflowTemplateStep::create($attach + [
                        'workflow_template_id' => $template->id,
                        'stage' => $stage,
                        'title' => $title,
                        'description' => $desc,
                        'sla_days' => $sla,
                        'sla_base_step_id' => $baseKey ? ($ids[$baseKey] ?? null) : null,
                        'is_optional' => $optional,
                        'sort_order' => ($i + 1) * 10,
                    ])->id;
                }
                $count++;
            }

            return $count;
        });
    }
}
