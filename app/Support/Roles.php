<?php

namespace App\Support;

/**
 * Role names used in code, and the permission sets of the roles that follow
 * the firm's framework. Roles are shared by all firms (roles.firm_id is null);
 * who has which role is stored per firm (Spatie teams).
 */
final class Roles
{
    public const ADMINISTRATOR = 'Administrator';
    public const MANAGEMENT = 'Pengurusan / Rakan Kongsi';
    public const LAWYER = 'Peguam';
    public const PARALEGAL = 'Paralegal / Kerani';
    public const ACCOUNTS = 'Akaun';
    public const CLIENT = ClientPortal::ROLE; // 'Client' (portal); given from the client page
    public const EXTERNAL_PARTNER = 'Peguam Luar (External Partner)';
    public const OLD_EXTERNAL_PARTNER = 'Partner';

    /** Descriptions of the existing roles (migration and seeder use the same text). */
    public const DESCRIPTIONS = [
        self::EXTERNAL_PARTNER => 'Peguam luar (firma rakan) yang membantu dalam kes tertentu.',
        self::CLIENT => 'Klien (Portal): nampak kes sendiri sahaja. Diberi dari halaman klien.',
        'Firm' => '(Lama) Firm staff with comprehensive access. Guna role rangka kerja untuk pengguna baru.',
        'Staff' => '(Lama) General staff with limited access. Guna role rangka kerja untuk pengguna baru.',
    ];

    /** Framework roles: name => [description, permissions]. */
    public static function framework(): array
    {
        $files = ['view-files', 'upload-files', 'download-files', 'checkout-files', 'return-files'];
        $calendar = ['view-calendar', 'create-events', 'edit-events'];

        return [
            self::MANAGEMENT => [
                'Pengurusan firma: semua modul, tetapan firma, pengguna dan role, laporan.',
                ['*', '!backup-system', '!restore-system', '!access-admin-panel'],
            ],
            self::LAWYER => [
                'Peguam: buka dan urus kes, klien, dokumen, kalendar; sebut harga; lihat akaun.',
                array_merge(['view-dashboard', 'view-overview',
                    'view-cases', 'create-cases', 'edit-cases', 'assign-cases',
                    'view-clients', 'create-clients', 'edit-clients',
                    'view-partners',
                    'view-accounting', 'create-quotations', 'edit-quotations',
                    'view-reports'], $files, $calendar),
            ],
            self::PARALEGAL => [
                'Paralegal / kerani: daftar klien dan KYC, kemas kini kes, dokumen dan kalendar.',
                array_merge(['view-dashboard', 'view-overview',
                    'view-cases', 'create-cases', 'edit-cases',
                    'view-clients', 'create-clients', 'edit-clients',
                    'view-partners'], $files, $calendar),
            ],
            self::ACCOUNTS => [
                'Akaun: sebut harga, invois, resit, baucar, bil, akaun klien dan laporan kewangan.',
                ['view-dashboard', 'view-overview',
                    'view-cases', 'view-clients', 'view-files', 'download-files',
                    'view-accounting',
                    'create-quotations', 'edit-quotations',
                    'create-invoices', 'edit-invoices',
                    'create-receipts', 'edit-receipts', 'delete-receipts', // delete-receipts also voids client account entries
                    'create-vouchers', 'edit-vouchers',
                    'create-bills', 'edit-bills',
                    'reconcile-client-account',
                    'view-calendar', 'view-reports', 'export-reports'],
            ],
        ];
    }

    /** Expand a framework permission list ('*' = all, '!name' = all but) against the permissions that exist. */
    public static function resolve(array $spec, array $allPermissions): array
    {
        if (in_array('*', $spec, true)) {
            $except = array_map(fn ($p) => substr($p, 1), array_filter($spec, fn ($p) => str_starts_with($p, '!')));

            return array_values(array_diff($allPermissions, $except));
        }

        return array_values(array_intersect($spec, $allPermissions));
    }
}
