<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Group 3: client (trust) account ledger, document versions, client KYC / AMLA.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('client_account_transactions')) {
            Schema::create('client_account_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('firm_id')->nullable()->index();
                // No FK: trust records must survive even if a case is deleted.
                $table->unsignedBigInteger('case_id')->index();
                $table->date('txn_date');
                $table->string('type', 30); // deposit | payment_out | transfer_to_office | refund
                $table->decimal('amount', 15, 2);
                $table->string('method', 30)->nullable();
                $table->string('reference')->nullable();
                $table->string('payee')->nullable();
                $table->string('description');
                $table->unsignedBigInteger('receipt_id')->nullable();
                $table->unsignedBigInteger('tax_invoice_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('voided_at')->nullable();
                $table->unsignedBigInteger('voided_by')->nullable();
                $table->string('void_reason')->nullable();
                $table->timestamps();
                $table->index(['case_id', 'txn_date']);
            });
        }

        Schema::table('case_files', function (Blueprint $table) {
            if (! Schema::hasColumn('case_files', 'document_group')) {
                $table->string('document_group', 40)->nullable()->after('file_type')->index();
            }
            if (! Schema::hasColumn('case_files', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('document_group');
            }
            if (! Schema::hasColumn('case_files', 'is_latest')) {
                $table->boolean('is_latest')->default(true)->after('version')->index();
            }
            if (! Schema::hasColumn('case_files', 'version_note')) {
                $table->string('version_note')->nullable()->after('is_latest');
            }
            if (! Schema::hasColumn('case_files', 'uploaded_by')) {
                $table->unsignedBigInteger('uploaded_by')->nullable()->after('version_note');
            }
        });
        // Every existing file starts its own group as version 1.
        DB::table('case_files')->whereNull('document_group')->update(['document_group' => DB::raw("CONCAT('f', id)")]);

        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'kyc_status')) {
                $table->string('kyc_status', 20)->default('pending')->after('is_banned')->index();
                $table->date('kyc_verified_at')->nullable()->after('kyc_status');
                $table->unsignedBigInteger('kyc_verified_by')->nullable()->after('kyc_verified_at');
                $table->date('kyc_review_date')->nullable()->after('kyc_verified_by');
                $table->string('risk_rating', 10)->nullable()->after('kyc_review_date');
                $table->boolean('is_pep')->default(false)->after('risk_rating');
                $table->string('source_of_funds')->nullable()->after('is_pep');
                $table->string('source_of_wealth')->nullable()->after('source_of_funds');
                $table->text('kyc_notes')->nullable()->after('source_of_wealth');
            }
        });

        if (! Schema::hasTable('client_documents')) {
            Schema::create('client_documents', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('firm_id')->nullable()->index();
                $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
                $table->string('document_type', 40);
                $table->string('file_name');
                $table->string('file_path');
                $table->string('mime_type')->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->date('expiry_date')->nullable();
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_documents');
        Schema::table('clients', function (Blueprint $table) {
            foreach (['kyc_status', 'kyc_verified_at', 'kyc_verified_by', 'kyc_review_date', 'risk_rating', 'is_pep', 'source_of_funds', 'source_of_wealth', 'kyc_notes'] as $col) {
                if (Schema::hasColumn('clients', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        Schema::table('case_files', function (Blueprint $table) {
            foreach (['document_group', 'version', 'is_latest', 'version_note', 'uploaded_by'] as $col) {
                if (Schema::hasColumn('case_files', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        Schema::dropIfExists('client_account_transactions');
    }
};
