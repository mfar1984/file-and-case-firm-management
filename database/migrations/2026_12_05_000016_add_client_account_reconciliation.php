<?php

use App\Support\Roles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * B6: client account reconciliation.
 * - bank_accounts: the firm's bank accounts (client or office).
 * - client_account_transactions record the client bank account they went
 *   through and the date they cleared on the bank statement.
 * - client_account_reconciliations: monthly reconciliation per client bank
 *   account (bank statement +/- uncleared items = cash book = total of client
 *   ledger balances), signed off by a partner. A signed-off month is locked.
 * Firms that already have client account entries get a "Client Account" bank
 * account, and their entries are put on it.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['reconcile-client-account', 'approve-reconciliation'];

    public function up(): void
    {
        // Guards let the migration run again if MySQL stopped it part way (DDL is not transactional).
        if (! Schema::hasTable('bank_accounts')) {
        Schema::create('bank_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained('firms')->cascadeOnDelete();
            $t->string('name');
            $t->string('bank_name')->nullable();
            $t->string('account_number', 50)->nullable();
            $t->string('type', 20)->default('client')->comment('client | office');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['firm_id', 'type']);
        });
        }

        if (! Schema::hasTable('client_account_reconciliations')) {
        Schema::create('client_account_reconciliations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained('firms')->cascadeOnDelete();
            $t->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $t->date('period_end');
            $t->decimal('statement_balance', 15, 2)->default(0);
            // Figures kept when the reconciliation is signed off
            $t->decimal('cash_book_balance', 15, 2)->nullable();
            $t->decimal('uncleared_deposits', 15, 2)->nullable();
            $t->decimal('unpresented_payments', 15, 2)->nullable();
            $t->decimal('ledger_total', 15, 2)->nullable();
            $t->text('notes')->nullable();
            $t->string('status', 20)->default('draft')->comment('draft | signed_off');
            $t->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('signed_off_at')->nullable();
            $t->timestamps();
            $t->unique(['bank_account_id', 'period_end']);
        });
        }

        if (! Schema::hasColumn('client_account_transactions', 'bank_account_id')) {
        Schema::table('client_account_transactions', function (Blueprint $t) {
            $t->foreignId('bank_account_id')->nullable()->after('case_id')
                ->constrained('bank_accounts')->restrictOnDelete();
            $t->date('cleared_date')->nullable()->after('void_reason')
                ->comment('Date the entry appeared on the bank statement');
            $t->foreignId('cleared_by')->nullable()->after('cleared_date')->constrained('users')->nullOnDelete();
        });
        }

        // A client bank account for firms that already keep client money, with their entries on it.
        // Only firms that still exist (bank_accounts.firm_id is a foreign key), and only entries not yet on a bank.
        $firms = DB::table('client_account_transactions')->whereNull('bank_account_id')
            ->whereIn('firm_id', DB::table('firms')->select('id'))->distinct()->pluck('firm_id');
        foreach ($firms as $firmId) {
            $bankId = DB::table('bank_accounts')->where('firm_id', $firmId)->where('type', 'client')->orderBy('id')->value('id')
                ?? DB::table('bank_accounts')->insertGetId([
                'firm_id' => $firmId, 'name' => 'Client Account', 'type' => 'client', 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('client_account_transactions')->where('firm_id', $firmId)->whereNull('bank_account_id')->update(['bank_account_id' => $bankId]);
        }

        // Permissions: prepare (Akaun, partners) and sign off (partners) a reconciliation.
        $guard = config('auth.defaults.guard', 'web');
        foreach (self::PERMISSIONS as $name) {
            if (! DB::table('permissions')->where('name', $name)->where('guard_name', $guard)->exists()) {
                DB::table('permissions')->insert(['name' => $name, 'guard_name' => $guard, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $grant = [
            'Administrator' => self::PERMISSIONS,
            Roles::MANAGEMENT => self::PERMISSIONS,
            Roles::ACCOUNTS => ['reconcile-client-account'],
        ];
        foreach ($grant as $roleName => $permissions) {
            $roleId = DB::table('roles')->where('name', $roleName)->whereNull('firm_id')->where('guard_name', $guard)->value('id');
            if (! $roleId) {
                continue;
            }
            foreach ($permissions as $permission) {
                $permissionId = DB::table('permissions')->where('name', $permission)->where('guard_name', $guard)->value('id');
                $exists = DB::table('role_has_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists();
                if (! $exists) {
                    DB::table('role_has_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
                }
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('client_account_transactions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cleared_by');
            $t->dropColumn('cleared_date');
            $t->dropConstrainedForeignId('bank_account_id');
        });
        Schema::dropIfExists('client_account_reconciliations');
        Schema::dropIfExists('bank_accounts');

        $guard = config('auth.defaults.guard', 'web');
        $ids = DB::table('permissions')->whereIn('name', self::PERMISSIONS)->where('guard_name', $guard)->pluck('id');
        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
