<?php

/*
| Legal practice settings shared by the case form, case view, calendar and
| archive. Section keys are section_types.code.
*/

return [

    /*
    | The two sides of a case and the roles a party can have on each side,
    | per section. "applicant" / "respondent" are the stored side names
    | (case_parties.party_type plaintiff / defendant).
    */
    'party_roles' => [
        'default' => [
            'applicant' => ['label' => 'Applicant', 'roles' => ['Applicant', 'Plaintiff']],
            'respondent' => ['label' => 'Respondent', 'roles' => ['Respondent', 'Defendant']],
        ],
        'CA' => [
            'applicant' => ['label' => 'Plaintiff / Applicant', 'roles' => ['Plaintiff', 'Applicant', 'Judgment Creditor', 'Appellant']],
            'respondent' => ['label' => 'Defendant / Respondent', 'roles' => ['Defendant', 'Respondent', 'Judgment Debtor', 'Third Party']],
        ],
        'CR' => [
            'applicant' => ['label' => 'Prosecution / Complainant', 'roles' => ['Public Prosecutor', 'Complainant', 'Enforcement Agency']],
            'respondent' => ['label' => 'Accused', 'roles' => ['Accused', 'Co-Accused']],
        ],
        'CVY' => [
            'applicant' => ['label' => 'Vendor Side', 'roles' => ['Vendor', 'Developer', 'Chargee Bank (Vendor)', 'Proprietor']],
            'respondent' => ['label' => 'Purchaser Side', 'roles' => ['Purchaser', 'Financier Bank', 'Assignee']],
        ],
        'PB' => [
            'applicant' => ['label' => 'Applicant (Executor / Administrator)', 'roles' => ['Executor (Wasi)', 'Administrator', 'Petitioner']],
            'respondent' => ['label' => 'Beneficiaries / Other Parties', 'roles' => ['Beneficiary (Waris)', 'Caveator', 'Creditor', 'Guardian']],
        ],
        'FAM' => [
            'applicant' => ['label' => 'Petitioner / Plaintiff', 'roles' => ['Petitioner', 'Joint Petitioner', 'Plaintiff (Syariah)', 'Applicant']],
            'respondent' => ['label' => 'Respondent / Defendant', 'roles' => ['Respondent', 'Co-Respondent', 'Defendant (Syariah)']],
        ],
        'CORP' => [
            'applicant' => ['label' => 'First Party', 'roles' => ['Contracting Party', 'Company', 'Shareholder', 'Seller']],
            'respondent' => ['label' => 'Counterparty', 'roles' => ['Contracting Party', 'Investor', 'Buyer', 'Service Provider']],
        ],
    ],

    /*
    | File retention after a case is closed (Bar Council Rule 18.01):
    | litigation and family 6 years, conveyancing and probate 12 years.
    | The date can be changed per case (e.g. 12 years for an unenforced judgment).
    */
    'retention_years' => [
        'default' => 6,
        'CVY' => 12,
        'PB' => 12,
    ],

    /* Case statuses whose name matches this pattern count as closed. */
    'closed_status_pattern' => '/clos|cancel|complet/i',

    /*
    | Calendar / timeline event categories. "court" ones count as court
    | dates in the calendar summary.
    */
    'calendar_categories' => [
        'mention' => ['name' => 'Mention (Sebutan)', 'color' => '#b91c1c', 'icon' => 'record_voice_over', 'court' => true],
        'case_management' => ['name' => 'Case Management (CM)', 'color' => '#be123c', 'icon' => 'folder_shared', 'court' => true],
        'trial' => ['name' => 'Trial (Bicara)', 'color' => '#991b1b', 'icon' => 'balance', 'court' => true],
        'court_hearing' => ['name' => 'Court Hearing', 'color' => '#dc2626', 'icon' => 'gavel', 'court' => true],
        'mediation' => ['name' => 'Mediation', 'color' => '#0d9488', 'icon' => 'handshake', 'court' => true],
        'consultation' => ['name' => 'Consultation', 'color' => '#2563eb', 'icon' => 'chat'],
        'client_meeting' => ['name' => 'Client Meeting', 'color' => '#2563eb', 'icon' => 'people'],
        'document_filing' => ['name' => 'Document Filing', 'color' => '#d97706', 'icon' => 'description'],
        'deadline' => ['name' => 'Deadline', 'color' => '#d97706', 'icon' => 'warning'],
        'follow_up' => ['name' => 'Follow Up', 'color' => '#16a34a', 'icon' => 'phone'],
        'payment' => ['name' => 'Payment', 'color' => '#7c3aed', 'icon' => 'payment'],
        'settlement' => ['name' => 'Settlement', 'color' => '#059669', 'icon' => 'handshake'],
        'other' => ['name' => 'Other', 'color' => '#6b7280', 'icon' => 'event'],
        // Shown in the calendar from workflow steps; not a category users pick
        'workflow_deadline' => ['name' => 'Workflow Deadline', 'color' => '#ea580c', 'icon' => 'checklist', 'virtual' => true],
    ],
];
