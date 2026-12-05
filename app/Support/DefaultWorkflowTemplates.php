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
 * Settings > Workflow. Step keys link SLA bases and are copied to the steps,
 * where outcome branches refer to them ('outcomes' => [step key => choices]).
 * 'judgment_step' records the court judgment; 'appeal_step' takes its due
 * date from the judgment's court level. 'addon' templates have no section and
 * are added to a running workflow with "Add Stage".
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
        'gn_file' => ['court_document', 'Perintah Garnishee Nisi bermeterai'],
        'gn_serve' => ['court_document', 'Afidavit penyampaian Perintah Nisi'],
        'gn_absolute' => ['court_document', 'Perintah Garnishee Mutlak bermeterai'],
        'wss_file' => ['court_document', 'Writ Penyitaan dan Penjualan bermeterai'],
        'jds_file' => ['court_document', 'Saman Penghutang Penghakiman bermeterai'],
        'jds_order' => ['court_document', 'Perintah bayaran / perintah mahkamah'],
        'co_file' => ['court_document', 'Perintah Gadaian (Charging Order) Nisi bermeterai'],
        'co_absolute' => ['court_document', 'Perintah Gadaian Mutlak & bukti pendaftaran'],
    ];

    /** Outcome choices for the judgment step of civil cases (result = Judgment::RESULTS key). */
    private static function judgmentOutcomes(): array
    {
        return [
            ['label' => 'Menang', 'activate' => ['enforce'], 'skip' => ['appeal'], 'result' => 'won'],
            ['label' => 'Kalah', 'activate' => ['appeal'], 'skip' => ['enforce'], 'result' => 'lost'],
            ['label' => 'Menang sebahagian', 'activate' => ['appeal', 'enforce'], 'skip' => [], 'result' => 'partial'],
            ['label' => 'Penghakiman persetujuan', 'activate' => ['enforce'], 'skip' => ['appeal'], 'result' => 'settled'],
        ];
    }

    /** Outcomes of the mediation step: settled ends the trial stages. */
    private static function mediationOutcomes(): array
    {
        return [
            ['label' => 'Selesai (penyelesaian dicapai)', 'activate' => [], 'skip' => ['trial', 'submissions', 'judgment', 'appeal', 'enforce']],
            ['label' => 'Gagal - teruskan ke bicara', 'activate' => [], 'skip' => []],
        ];
    }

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
            ['enforce', 'Pasca-Penghakiman', 'Penguatkuasaan penghakiman', 'WSS, Garnishee, Saman Penghutang Penghakiman, Kebankrapan / Penggulungan. Guna "Add Stage" untuk menambah langkah Penguatkuasaan Penghakiman.', null, null, true],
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
                'outcomes' => [
                    'appearance_check' => [
                        ['label' => 'Defendan hadir', 'activate' => ['defence_received', 'reply'], 'skip' => ['jid']],
                        ['label' => 'Defendan gagal hadir', 'activate' => ['jid'], 'skip' => ['defence_received', 'reply']],
                    ],
                    'mediation' => self::mediationOutcomes(),
                    'judgment' => self::judgmentOutcomes(),
                ],
                'judgment_step' => 'judgment',
                'appeal_step' => 'appeal',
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
                'outcomes' => [
                    'jid_order' => [
                        ['label' => 'Mohon ketepikan JID', 'activate' => ['set_aside'], 'skip' => []],
                        ['label' => 'Tidak mencabar JID', 'activate' => [], 'skip' => ['set_aside']],
                    ],
                    'mediation' => self::mediationOutcomes(),
                    'judgment' => self::judgmentOutcomes(),
                ],
                'judgment_step' => 'judgment',
                'appeal_step' => 'appeal',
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
            self::enforcement(),
        ];
    }

    /**
     * Add-on stage for a civil case after judgment: added to the case's workflow
     * with "Add Stage" (no section, so it never starts on its own). Periods and
     * forms must be checked against the Rules of Court 2012 by the firm.
     */
    private static function enforcement(): array
    {
        return [
            'name' => 'Penguatkuasaan Penghakiman (Peringkat Tambahan)', 'section' => null, 'role' => null, 'addon' => true,
            'description' => 'Tambah kepada workflow litigasi selepas penghakiman dengan butang "Add Stage". Semak tempoh dan borang dengan Kaedah-Kaedah Mahkamah 2012.',
            'steps' => [
                ['method', 'Kaedah Penguatkuasaan', 'Semak aset penghutang & pilih kaedah penguatkuasaan', 'Carian tanah, SSM, akaun bank, kenderaan. Pilih kaedah: langkah kaedah itu akan dibuka. Kaedah lain boleh dibuka kemudian dengan "Open now".', 14, null, false],
                ['gn_file', 'Garnishee (A.49)', 'Failkan permohonan Perintah Garnishee Nisi', 'Ex parte, dengan afidavit: butiran penghakiman, jumlah belum dibayar dan garnishee (cth. bank).', null, null, false],
                ['gn_serve', 'Garnishee (A.49)', 'Serah Perintah Nisi kepada Garnishee & Penghutang Penghakiman', 'Semak tempoh penyerahan sebelum tarikh pendengaran dalam A.49 k.3 KKM 2012.', null, null, false],
                ['gn_absolute', 'Garnishee (A.49)', 'Pendengaran: Perintah Garnishee Mutlak', null, null, null, false],
                ['gn_paid', 'Garnishee (A.49)', 'Terima bayaran daripada Garnishee & rekod dalam akaun klien', null, null, null, false],
                ['wss_file', 'Writ Penyitaan & Penjualan (A.46-47)', 'Failkan Writ Penyitaan dan Penjualan (WSS)', null, null, null, false],
                ['wss_seize', 'Writ Penyitaan & Penjualan (A.46-47)', 'Penyitaan oleh bailif mahkamah', 'Bayar deposit bailif dan beri alamat aset.', null, null, false],
                ['wss_sale', 'Writ Penyitaan & Penjualan (A.46-47)', 'Lelongan / jualan awam', null, null, null, false],
                ['wss_proceeds', 'Writ Penyitaan & Penjualan (A.46-47)', 'Terima hasil jualan & rekod dalam akaun klien', null, null, null, false],
                ['jds_file', 'Saman Penghutang Penghakiman (A.48)', 'Failkan Saman Penghutang Penghakiman (JDS)', null, null, null, false],
                ['jds_serve', 'Saman Penghutang Penghakiman (A.48)', 'Serah JDS kepada penghutang penghakiman', 'Semak cara dan tempoh penyerahan dalam A.48 KKM 2012.', null, null, false],
                ['jds_hearing', 'Saman Penghutang Penghakiman (A.48)', 'Pemeriksaan penghutang & pendengaran JDS', null, null, null, false],
                ['jds_order', 'Saman Penghutang Penghakiman (A.48)', 'Perintah bayaran (ansuran) / tindakan lanjut', null, null, null, false],
                ['co_file', 'Perintah Gadaian (A.50)', 'Failkan permohonan Perintah Gadaian (Charging Order) Nisi', 'Ke atas tanah / saham milik penghutang penghakiman.', null, null, false],
                ['co_absolute', 'Perintah Gadaian (A.50)', 'Pendengaran: Perintah Gadaian Mutlak & daftar di Pejabat Tanah', null, null, null, false],
                ['insolvency', 'Kebankrapan / Penggulungan', 'Buka fail baru untuk Kebankrapan / Penggulungan', 'Prosiding berasingan dengan nombor kes baru. Daftar kes baru dan catat nombor kes ini dalam nota.', null, null, false],
                ['satisfied', 'Selesai', 'Penghakiman dijelaskan / ditutup', 'Rekod jumlah diterima, kos dan baki (jika ada).', null, null, false],
            ],
            'outcomes' => [
                'method' => [
                    ['label' => 'Garnishee', 'activate' => ['gn_file', 'gn_serve', 'gn_absolute', 'gn_paid'], 'skip' => []],
                    ['label' => 'Writ Penyitaan & Penjualan (WSS)', 'activate' => ['wss_file', 'wss_seize', 'wss_sale', 'wss_proceeds'], 'skip' => []],
                    ['label' => 'Saman Penghutang Penghakiman (JDS)', 'activate' => ['jds_file', 'jds_serve', 'jds_hearing', 'jds_order'], 'skip' => []],
                    ['label' => 'Perintah Gadaian (Charging Order)', 'activate' => ['co_file', 'co_absolute'], 'skip' => []],
                    ['label' => 'Kebankrapan / Penggulungan (kes baru)', 'activate' => ['insolvency'], 'skip' => []],
                ],
            ],
        ];
    }

    /** Step keys that some outcome opens: such steps start as "waiting". */
    public static function activatedKeys(iterable $outcomeLists): array
    {
        $keys = [];
        foreach ($outcomeLists as $outcomes) {
            foreach ((array) $outcomes as $o) {
                foreach ((array) ($o['activate'] ?? []) as $k) {
                    $keys[$k] = true;
                }
            }
        }

        return array_keys($keys);
    }

    /** Install the starter templates for a firm that has none. Returns templates created. */
    public static function install(int $firmId): int
    {
        if (WorkflowTemplate::withoutGlobalScope(FirmScope::class)->where('firm_id', $firmId)->exists()) {
            return 0;
        }

        return DB::transaction(function () use ($firmId) {
            $count = 0;
            foreach (self::definitions() as $order => $def) {
                self::createTemplate($firmId, $def, ($order + 1) * 10);
                $count++;
            }

            return $count;
        });
    }

    /** Add-on templates (e.g. enforcement) for a firm that does not have one of that name. */
    public static function installMissingAddons(int $firmId): int
    {
        // A firm without templates gets everything (add-ons included) from install()
        if (! WorkflowTemplate::withoutGlobalScope(FirmScope::class)->where('firm_id', $firmId)->exists()) {
            return 0;
        }
        $count = 0;
        $order = (int) WorkflowTemplate::withoutGlobalScope(FirmScope::class)->where('firm_id', $firmId)->max('sort_order');
        foreach (self::definitions() as $def) {
            $exists = WorkflowTemplate::withoutGlobalScope(FirmScope::class)
                ->where('firm_id', $firmId)->where('name', $def['name'])->exists();
            if (! empty($def['addon']) && ! $exists) {
                self::createTemplate($firmId, $def, $order += 10);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Give a firm's starter templates their outcome branches. Only templates whose
     * steps are still exactly the starter steps (same titles, same order) are
     * changed; edited templates and running case workflows are left alone.
     */
    public static function upgradeBranches(int $firmId): int
    {
        $count = 0;
        foreach (self::definitions() as $def) {
            if (empty($def['outcomes']) && empty($def['judgment_step'])) {
                continue;
            }
            $titles = array_column($def['steps'], 2);
            $templates = WorkflowTemplate::withoutGlobalScope(FirmScope::class)
                ->where('firm_id', $firmId)->where('name', $def['name'])->with('steps')->get();
            foreach ($templates as $template) {
                if ($template->steps->pluck('title')->all() !== $titles) {
                    continue;
                }
                DB::transaction(function () use ($template, $def) {
                    foreach ($template->steps->values() as $i => $step) {
                        $fields = self::branchFields($def, $def['steps'][$i]);
                        // The enforcement step now points to the add-on stage (only if its text was not edited)
                        if ($fields['step_key'] === 'enforce' && $step->description === 'WSS, Garnishee, Saman Penghutang Penghakiman, Kebankrapan / Penggulungan.') {
                            $fields['description'] = $def['steps'][$i][3];
                        }
                        $step->update($fields);
                    }
                });
                $count++;
            }
        }

        return $count;
    }

    /** step_key, outcomes and judgment flags of one starter step. */
    private static function branchFields(array $def, array $stepDef): array
    {
        $key = $stepDef[0];

        return [
            'step_key' => $key,
            'outcomes' => $def['outcomes'][$key] ?? null,
            'records_judgment' => ($def['judgment_step'] ?? null) === $key,
            'appeal_deadline' => ($def['appeal_step'] ?? null) === $key,
        ];
    }

    private static function createTemplate(int $firmId, array $def, int $sortOrder): WorkflowTemplate
    {
        // Older migrations call this before later columns exist
        $hasSide = Schema::hasColumn('workflow_templates', 'client_side');
        $hasAttach = Schema::hasColumn('workflow_template_steps', 'requires_attachment');
        $hasBranches = Schema::hasColumn('workflow_template_steps', 'outcomes');

        $template = WorkflowTemplate::withoutGlobalScope(FirmScope::class)->create([
            'firm_id' => $firmId,
            'name' => $def['name'],
            'section_code' => $def['section'],
            'client_role' => $def['role'],
            'description' => $def['description'],
            'sort_order' => $sortOrder,
        ] + ($hasSide ? ['client_side' => $def['side'] ?? null] : []));

        $ids = [];
        foreach ($def['steps'] as $i => $stepDef) {
            [$key, $stage, $title, $desc, $sla, $baseKey, $optional] = $stepDef;
            $attach = $hasAttach ? [
                'requires_attachment' => isset(self::ATTACHMENTS[$key]),
                'attachment_file_type' => self::ATTACHMENTS[$key][0] ?? null,
                'attachment_hint' => self::ATTACHMENTS[$key][1] ?? null,
            ] : [];
            $branches = $hasBranches ? self::branchFields($def, $stepDef) : [];
            $ids[$key] = WorkflowTemplateStep::create($attach + $branches + [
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

        return $template;
    }
}
