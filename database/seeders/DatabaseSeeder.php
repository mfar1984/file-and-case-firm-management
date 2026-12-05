<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Order matters: InitialSetupSeeder creates the firm, roles and first
     * Super Administrator; the reference-data seeders attach their rows to
     * that firm.
     */
    public function run(): void
    {
        $this->call([
            InitialSetupSeeder::class,

            // Reference data used by the forms
            CategorySeeder::class,
            FileTypeSeeder::class,
            SpecializationSeeder::class,
            ExpenseCategorySeeder::class,
            EventStatusSeeder::class,
            SectionTypeSeeder::class,
            SectionCustomFieldSeeder::class,
            CaseInitiatingDocumentSeeder::class,
            PayeeSeeder::class,
        ]);

        // Demo-data seeders (UserSeeder, CaseFileSeeder, CaseTimelineSeeder,
        // QuotationSeeder, VoucherSeeder, BillSeeder, OpeningBalanceSeeder)
        // predate the username and multi-firm columns and are not run here.
    }
}
