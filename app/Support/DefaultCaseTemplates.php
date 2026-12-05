<?php

namespace App\Support;

use App\Models\CaseTemplate;
use App\Models\WorkflowTemplate;
use App\Scopes\FirmScope;

/**
 * Starter case templates (Template Kes). A template pre-fills the Add Case form
 * (section, case type, initiating document, court, the side we act for, WTA) and
 * links the workflow that starts when the case is saved. Fees are left blank on
 * purpose: each firm sets its own.
 */
class DefaultCaseTemplates
{
    public static function definitions(): array
    {
        $kyc = 'KYC client (IC / SSM, alamat, sumber dana)';

        return [
            [
                'name' => 'Litigasi Sivil - Plaintif (Tuntutan)',
                'description' => 'Kita mewakili pihak yang menuntut (hutang, ganti rugi, pelanggaran kontrak).',
                'section_code' => 'CA', 'case_type_code' => 'CA', 'initiating_document' => 'writ_of_summons',
                'jurisdiction' => 'mahkamah_sesyen', 'priority_level' => 'medium',
                'client_side' => 'applicant', 'client_role' => 'Plaintiff',
                'workflow' => 'Litigasi Sivil - Plaintif', 'generate_wta' => true,
                'engagement_scope' => 'To act for you as Plaintiff in your claim, including issuing a letter of demand, preparing and filing the Writ and Statement of Claim, serving the cause papers and attending to the matter up to judgment at first instance.',
                'fee_basis' => 'Fixed fee per stage',
                'document_checklist' => [$kyc, 'Dokumen sokongan tuntutan (perjanjian, invois, resit)', 'Surat-menyurat dengan pihak lawan', 'Bukti penyampaian Notis Tuntutan', 'Butiran pihak lawan (nama, IC/SSM, alamat)'],
                'instructions' => 'Hantar Notis Tuntutan dahulu (14 hari). Pilih mahkamah ikut nilai tuntutan: Majistret sehingga RM100k, Sesyen sehingga RM1j, Tinggi melebihi RM1j.',
            ],
            [
                'name' => 'Litigasi Sivil - Defendan (Pembelaan)',
                'description' => 'Kita mewakili pihak yang disaman. Tarikh akhir Memorandum Kehadiran dan Pembelaan adalah ketat.',
                'section_code' => 'CA', 'case_type_code' => 'CA', 'initiating_document' => 'writ_of_summons',
                'jurisdiction' => 'mahkamah_sesyen', 'priority_level' => 'high',
                'client_side' => 'respondent', 'client_role' => 'Defendant',
                'workflow' => 'Litigasi Sivil - Defendan', 'generate_wta' => true,
                'engagement_scope' => 'To act for you as Defendant, including entering appearance, preparing and filing the Defence (and Counterclaim, if any), and attending to the matter up to judgment at first instance.',
                'fee_basis' => 'Fixed fee per stage',
                'document_checklist' => [$kyc, 'Writ dan Pernyataan Tuntutan yang diterima (tarikh penyampaian)', 'Dokumen untuk pembelaan', 'Surat-menyurat berkaitan'],
                'instructions' => 'Masukkan Memorandum Kehadiran dalam 14 hari dari penyampaian Writ, dan Pembelaan dalam 14 hari selepas tempoh kehadiran tamat, untuk elak Penghakiman Ingkar (JID).',
            ],
            [
                'name' => 'Conveyancing - Pembeli',
                'description' => 'Kita mewakili pembeli dalam jual beli hartanah.',
                'section_code' => 'CVY', 'case_type_code' => 'CVY', 'initiating_document' => 'sale_purchase_agreement',
                'jurisdiction' => null, 'priority_level' => 'medium',
                'client_side' => 'respondent', 'client_role' => 'Purchaser',
                'workflow' => 'Conveyancing / Hartanah', 'generate_wta' => false,
                'engagement_scope' => 'To act for you as Purchaser in the purchase of the property, including conducting searches, preparing and attending to the Sale and Purchase Agreement, stamping, and attending to the transfer and registration.',
                'fee_basis' => "Scale fee (Solicitors' Remuneration Order)",
                'document_checklist' => [$kyc, 'Surat tawaran / resit tempahan', 'Salinan hakmilik', 'Surat tawaran pinjaman bank (jika ada)', 'Butiran penjual'],
                'instructions' => 'Buat carian rasmi hakmilik sebelum SPA ditandatangani. Baki harga biasanya dalam 3 bulan (+1 bulan lanjutan) dari tarikh SPA.',
            ],
            [
                'name' => 'Conveyancing - Penjual',
                'description' => 'Kita mewakili penjual (atau pemaju) hartanah.',
                'section_code' => 'CVY', 'case_type_code' => 'CVY', 'initiating_document' => 'sale_purchase_agreement',
                'jurisdiction' => null, 'priority_level' => 'medium',
                'client_side' => 'applicant', 'client_role' => 'Vendor',
                'workflow' => 'Conveyancing / Hartanah', 'generate_wta' => false,
                'engagement_scope' => 'To act for you as Vendor in the sale of the property, including attending to the Sale and Purchase Agreement, redemption of any existing charge, and delivery of the transfer documents.',
                'fee_basis' => "Scale fee (Solicitors' Remuneration Order)",
                'document_checklist' => [$kyc, 'Hakmilik asal', 'Resit cukai tanah dan cukai pintu terkini', 'Penyata penebusan bank (jika bergadai)', 'Butiran pembeli'],
                'instructions' => 'Dapatkan penyata penebusan dari bank pemegang gadaian awal. Simpan dokumen asal dalam daftar Dokumen Asal.',
            ],
            [
                'name' => 'Conveyancing - Bank (Pembiayaan)',
                'description' => 'Kita mewakili bank pembiaya untuk dokumen pinjaman dan gadaian.',
                'section_code' => 'CVY', 'case_type_code' => 'CVY', 'initiating_document' => 'loan_agreement',
                'jurisdiction' => null, 'priority_level' => 'medium',
                'client_side' => 'respondent', 'client_role' => 'Financier Bank',
                'workflow' => 'Conveyancing / Hartanah', 'generate_wta' => false,
                'engagement_scope' => 'To act for the Bank in the financing, including preparing the facility and security documents, attending to execution and stamping, presenting the charge or assignment for registration, and advising on release of the loan.',
                'fee_basis' => "Scale fee (Solicitors' Remuneration Order)",
                'document_checklist' => ['Arahan bank (letter of instruction)', 'Surat tawaran pinjaman', 'SPA yang telah ditandatangani', 'Salinan hakmilik', 'KYC peminjam'],
                'instructions' => 'Klien kita ialah bank: daftarkan bank sebagai klien, dan peminjam sebagai pihak berkaitan.',
            ],
            [
                'name' => 'Keluarga - Sivil (Petisyen Bersama)',
                'description' => 'Perceraian secara persetujuan bersama (Seksyen 52 Akta Membaharui Undang-Undang (Perkahwinan dan Perceraian) 1976).',
                'section_code' => 'FAM', 'case_type_code' => 'FAM', 'initiating_document' => 'joint_petition',
                'jurisdiction' => 'mahkamah_tinggi', 'priority_level' => 'medium',
                'client_side' => 'applicant', 'client_role' => 'Joint Petitioner',
                'workflow' => 'Keluarga - Sivil (Bukan Islam)', 'generate_wta' => true,
                'engagement_scope' => 'To act for you in the joint petition for divorce, including preparing the petition and the terms on custody, maintenance and division of assets, filing, and attending the hearing until the decree is obtained.',
                'fee_basis' => 'Fixed fee',
                'document_checklist' => [$kyc, 'Sijil perkahwinan', 'Sijil kelahiran anak (jika ada)', 'Senarai harta sepencarian', 'Terma yang dipersetujui (hak jagaan, nafkah)'],
                'instructions' => 'Perkahwinan mesti sekurang-kurangnya 2 tahun. Kedua-dua pihak menandatangani petisyen.',
            ],
            [
                'name' => 'Keluarga - Syariah',
                'description' => 'Tuntutan di Mahkamah Syariah (cerai, hadhanah, nafkah, harta sepencarian).',
                'section_code' => 'FAM', 'case_type_code' => 'FAM', 'initiating_document' => 'syariah_application',
                'jurisdiction' => null, 'priority_level' => 'medium',
                'client_side' => 'applicant', 'client_role' => 'Plaintiff (Syariah)',
                'workflow' => 'Keluarga - Syariah', 'generate_wta' => true,
                'engagement_scope' => 'To act for you in the Syariah Court application, including preparing and filing the claim, attending the sulh (mediation) session and the hearings until the order is obtained.',
                'fee_basis' => 'Fixed fee',
                'document_checklist' => [$kyc, 'Sijil nikah', 'Sijil kelahiran anak (jika ada)', 'Dokumen harta / pendapatan'],
                'instructions' => 'Perlu Peguam Syarie bertauliah. Sesi sulh biasanya diadakan sebelum perbicaraan.',
            ],
            [
                'name' => 'Probet - Ada Wasiat',
                'description' => 'Permohonan Geran Probet oleh wasi yang dilantik dalam wasiat.',
                'section_code' => 'PB', 'case_type_code' => 'PB', 'initiating_document' => 'originating_summons_exparte',
                'jurisdiction' => 'mahkamah_tinggi', 'priority_level' => 'medium',
                'client_side' => 'applicant', 'client_role' => 'Executor (Wasi)',
                'workflow' => 'Probet - Ada Wasiat', 'generate_wta' => true,
                'engagement_scope' => 'To act for you as Executor in applying for the Grant of Probate, including preparing and filing the application, attending to the hearing, extracting the grant and advising on the distribution of the estate.',
                'fee_basis' => 'Fixed fee / percentage of estate',
                'document_checklist' => [$kyc, 'Wasiat asal', 'Sijil kematian', 'Senarai harta dan liabiliti si mati', 'Butiran waris / benefisiari'],
                'instructions' => 'Simpan wasiat asal dalam daftar Dokumen Asal. Pastikan wasi masih hidup dan bersedia bertindak.',
            ],
            [
                'name' => 'Probet - Tiada Wasiat (Surat Kuasa Mentadbir)',
                'description' => 'Permohonan Surat Kuasa Mentadbir (Letters of Administration) bila si mati tiada wasiat.',
                'section_code' => 'PB', 'case_type_code' => 'PB', 'initiating_document' => 'originating_summons_exparte',
                'jurisdiction' => 'mahkamah_tinggi', 'priority_level' => 'medium',
                'client_side' => 'applicant', 'client_role' => 'Administrator',
                'workflow' => 'Probet - Tiada Wasiat (Surat Kuasa Mentadbir)', 'generate_wta' => true,
                'engagement_scope' => 'To act for you as Administrator in applying for the Letters of Administration, including obtaining the consent of the beneficiaries, arranging sureties, filing the application, and extracting the grant.',
                'fee_basis' => 'Fixed fee / percentage of estate',
                'document_checklist' => [$kyc, 'Sijil kematian', 'Senarai harta dan liabiliti si mati', 'Persetujuan waris', 'Butiran penjamin (jika perlu)'],
                'instructions' => 'Harta kecil (tanpa wasiat, nilai hingga RM5 juta dan ada tanah) biasanya di Pejabat Tanah, bukan Mahkamah Tinggi. Semak dahulu.',
            ],
            [
                'name' => 'Jenayah - Pembelaan',
                'description' => 'Kita mewakili tertuduh dalam pertuduhan jenayah.',
                'section_code' => 'CR', 'case_type_code' => 'CR', 'initiating_document' => 'charge_sheet_alternative',
                'jurisdiction' => 'mahkamah_majistret', 'priority_level' => 'high',
                'client_side' => 'respondent', 'client_role' => 'Accused',
                'workflow' => 'Litigasi Jenayah - Pembelaan', 'generate_wta' => true,
                'engagement_scope' => 'To act for you as the Accused, including attending the charge and bail hearing, making representations to the prosecution, and conducting the defence at trial at first instance.',
                'fee_basis' => 'Fixed fee per stage',
                'document_checklist' => [$kyc, 'Kertas pertuduhan', 'Butiran jaminan (bail)', 'Dokumen Seksyen 51A KPJ dari pendakwaan'],
                'instructions' => 'Hadir pada tarikh sebutan pertama dan mohon jaminan. Minta dokumen Seksyen 51A Kanun Prosedur Jenayah sebelum bicara.',
            ],
            [
                'name' => 'Korporat - Perjanjian',
                'description' => 'Penyediaan atau semakan perjanjian komersial (perkhidmatan, pembekalan, JV, saham).',
                'section_code' => 'CORP', 'case_type_code' => 'CORP', 'initiating_document' => 'agreement',
                'jurisdiction' => null, 'priority_level' => 'low',
                'client_side' => 'applicant', 'client_role' => 'Contracting Party',
                'workflow' => 'Korporat & Komersial', 'generate_wta' => false,
                'engagement_scope' => 'To act for you in preparing (or reviewing) and negotiating the agreement, advising on its terms, and attending to its execution and stamping.',
                'fee_basis' => 'Fixed fee / hourly rate',
                'document_checklist' => ['KYC syarikat (SSM, Borang 24/49, resolusi pengarah)', 'Term sheet / MOU', 'Draf perjanjian pihak lawan (jika ada)'],
                'instructions' => 'Sahkan siapa yang berkuasa menandatangani bagi pihak syarikat.',
            ],
        ];
    }

    /** Install the starter templates for a firm. Existing names are left alone. Returns templates created. */
    public static function install(int $firmId): int
    {
        $workflows = WorkflowTemplate::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $firmId)->pluck('id', 'name');
        $existing = CaseTemplate::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $firmId)->pluck('name')->all();

        $count = 0;
        foreach (self::definitions() as $order => $def) {
            if (in_array($def['name'], $existing, true)) {
                continue;
            }
            $workflow = $def['workflow'];
            unset($def['workflow']);

            CaseTemplate::withoutGlobalScope(FirmScope::class)->create($def + [
                'firm_id' => $firmId,
                'workflow_template_id' => $workflows[$workflow] ?? null,
                'is_active' => true,
                'sort_order' => ($order + 1) * 10,
            ]);
            $count++;
        }

        return $count;
    }
}
