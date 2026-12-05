<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\ClientAccountReconciliation;
use App\Models\ClientAccountTransaction;
use App\Models\CourtCase;
use App\Scopes\FirmScope;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Figures for the client account reconciliation, and the lock on months that a
 * partner has signed off.
 *
 * For a client bank account and a month end:
 *   cash book        = entries through that bank up to the month end
 *   adjusted bank    = statement balance + deposits not yet on the statement
 *                      - payments not yet presented
 *   ledger total     = sum of every case's client balance at the month end
 *                      (all banks, and entries not yet given a bank)
 * The account reconciles when adjusted bank = cash book, and the ledger total
 * equals the cash books of all the firm's client bank accounts.
 */
class ClientAccountReconciliationService
{
    public const TOLERANCE = 0.005;

    private function txns(int $firmId)
    {
        return ClientAccountTransaction::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $firmId)->whereNull('voided_at');
    }

    /** Latest signed-off month end of a bank account (entries up to it are locked). */
    public function lockDate(int $bankAccountId): ?Carbon
    {
        $date = ClientAccountReconciliation::withoutGlobalScope(FirmScope::class)
            ->where('bank_account_id', $bankAccountId)->where('status', 'signed_off')
            ->max('period_end');

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    /** Lock date for an entry: its bank's, or (no bank yet) the latest of the firm's banks. */
    public function lockDateFor(int $firmId, ?int $bankAccountId): ?Carbon
    {
        if ($bankAccountId) {
            return $this->lockDate($bankAccountId);
        }
        $date = ClientAccountReconciliation::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $firmId)->where('status', 'signed_off')->max('period_end');

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    /**
     * Take the row lock that serialises everything touching a bank's signed-off months:
     * ledger entries, voids, clearing and sign-off all lock the bank row(s) first, so a
     * sign-off cannot interleave with a write it does not see. With no bank (an entry not
     * yet on a bank account), every client bank of the firm is locked, in id order.
     *
     * Lock order, everywhere: case row, then bank row(s), then reconciliation row, then
     * entry rows. Call inside a transaction, before any plain read the decision depends on.
     */
    public function lockBanks(int $firmId, ?int $bankAccountId): Collection
    {
        return BankAccount::withoutGlobalScope(FirmScope::class)->where('firm_id', $firmId)
            ->when($bankAccountId, fn ($q) => $q->whereKey($bankAccountId), fn ($q) => $q->where('type', 'client'))
            ->orderBy('id')->lockForUpdate()->get(['id', 'type', 'is_active']);
    }

    /** Attempts for transactions that take these locks: a deadlock is retried, not shown as an error. */
    public const TX_ATTEMPTS = 3;

    /** Refuse a change to an entry dated in a signed-off month. */
    public function assertOpen(int $firmId, ?int $bankAccountId, $date, string $field = 'txn_date'): void
    {
        $lock = $this->lockDateFor($firmId, $bankAccountId);
        if ($lock && Carbon::parse($date)->startOfDay()->lte($lock)) {
            throw ValidationException::withMessages([
                $field => 'The client account is reconciled and signed off up to ' . $lock->format('d/m/Y')
                    . '. Entries dated on or before that day cannot be added or changed (a partner can reopen the reconciliation).',
            ]);
        }
    }

    /** Signed balance of each case at $asAt, optionally through one bank only. */
    public function caseBalances(int $firmId, $asAt, ?int $bankAccountId = null): Collection
    {
        $rows = $this->txns($firmId)
            ->whereDate('txn_date', '<=', Carbon::parse($asAt)->toDateString())
            ->when($bankAccountId, fn ($q) => $q->where('bank_account_id', $bankAccountId))
            ->groupBy('case_id')
            ->select('case_id', DB::raw('SUM(' . ClientAccountTransaction::signedSql() . ') as balance'),
                DB::raw('MAX(txn_date) as last_txn'), DB::raw('COUNT(*) as txn_count'))
            ->get();

        $cases = CourtCase::withoutGlobalScopes()->whereIn('id', $rows->pluck('case_id'))
            ->with(['parties'])->get()->keyBy('id');

        return $rows->map(function ($row) use ($cases) {
            $case = $cases->get($row->case_id);
            $client = $case?->client_side ? $case->ourParties()->first() : $case?->parties->firstWhere('client_id', '!=', null);

            return (object) [
                'case_id' => (int) $row->case_id,
                'case' => $case,
                'client_name' => $client->name ?? null,
                'balance' => round((float) $row->balance, 2),
                'last_txn' => $row->last_txn ? Carbon::parse($row->last_txn) : null,
                'txn_count' => (int) $row->txn_count,
            ];
        })->sortBy(fn ($r) => $r->case->case_number ?? '')->values();
    }

    /** Cash book balance of a bank account at $asAt. */
    public function cashBook(BankAccount $bank, $asAt): float
    {
        return round((float) $this->txns($bank->firm_id)->where('bank_account_id', $bank->id)
            ->whereDate('txn_date', '<=', Carbon::parse($asAt)->toDateString())
            ->sum(DB::raw(ClientAccountTransaction::signedSql())), 2);
    }

    /** Entries through the bank up to $asAt that were not on the statement by then. */
    public function uncleared(BankAccount $bank, $asAt): Collection
    {
        $end = Carbon::parse($asAt)->toDateString();

        return $this->txns($bank->firm_id)->where('bank_account_id', $bank->id)
            ->whereDate('txn_date', '<=', $end)
            ->where(fn ($q) => $q->whereNull('cleared_date')->orWhereDate('cleared_date', '>', $end))
            ->with('courtCase:id,case_number')
            ->orderBy('txn_date')->orderBy('id')->get();
    }

    /** Everything shown on a reconciliation. */
    public function figures(ClientAccountReconciliation $rec): array
    {
        $bank = $rec->bankAccount;
        $end = $rec->period_end->toDateString();
        $firmId = (int) $rec->firm_id;

        $uncleared = $this->uncleared($bank, $end);
        $unclearedDeposits = $uncleared->filter->isCredit();
        $unpresented = $uncleared->reject->isCredit();
        $depositsTotal = round((float) $unclearedDeposits->sum('amount'), 2);
        $paymentsTotal = round((float) $unpresented->sum('amount'), 2);

        $cashBook = $this->cashBook($bank, $end);
        $statement = round((float) $rec->statement_balance, 2);
        $adjusted = round($statement + $depositsTotal - $paymentsTotal, 2);

        $balances = $this->caseBalances($firmId, $end);
        $ledgerTotal = round((float) $balances->sum('balance'), 2);
        $clientBanks = BankAccount::withoutGlobalScope(FirmScope::class)->where('firm_id', $firmId)->client()->get();
        $allCashBooks = round($clientBanks->sum(fn ($b) => $this->cashBook($b, $end)), 2);

        $unassigned = $this->txns($firmId)->whereNull('bank_account_id')->whereDate('txn_date', '<=', $end)
            ->with('courtCase:id,case_number')->orderBy('txn_date')->get();

        return [
            'bank' => $bank,
            'cash_book' => $cashBook,
            'statement' => $statement,
            'uncleared_deposits' => $unclearedDeposits->values(),
            'unpresented_payments' => $unpresented->values(),
            'uncleared_deposits_total' => $depositsTotal,
            'unpresented_payments_total' => $paymentsTotal,
            'adjusted_bank' => $adjusted,
            'bank_difference' => round($adjusted - $cashBook, 2),
            'case_balances' => $balances,
            'ledger_total' => $ledgerTotal,
            'all_client_cash_books' => $allCashBooks,
            'other_client_banks' => $clientBanks->where('id', '!=', $bank->id)->count(),
            'ledger_difference' => round($ledgerTotal - $allCashBooks, 2),
            'debit_balances' => $balances->filter(fn ($b) => $b->balance < -self::TOLERANCE)->values(),
            'unassigned' => $unassigned,
            'lock_date' => $this->lockDate($bank->id),
        ];
    }

    /** Problems that stop a sign-off (empty when it can be signed off). */
    public function signOffProblems(ClientAccountReconciliation $rec, array $f): array
    {
        $problems = [];
        if (! $rec->period_end->lt(today())) {
            $problems[] = 'The month has not ended yet.';
        }
        if (abs($f['bank_difference']) > self::TOLERANCE) {
            $problems[] = 'The bank statement does not agree with the cash book (difference RM ' . number_format($f['bank_difference'], 2) . ').';
        }
        if (abs($f['ledger_difference']) > self::TOLERANCE) {
            $problems[] = 'The total of client ledger balances does not agree with the client bank cash books (difference RM ' . number_format($f['ledger_difference'], 2) . ').';
        }
        if ($f['unassigned']->isNotEmpty()) {
            $problems[] = $f['unassigned']->count() . ' client account entr' . ($f['unassigned']->count() === 1 ? 'y has' : 'ies have') . ' no bank account.';
        }
        if ($f['debit_balances']->isNotEmpty()) {
            $problems[] = $f['debit_balances']->count() . ' case(s) have a debit (overdrawn) client balance.';
        }
        $earlierDraft = ClientAccountReconciliation::withoutGlobalScope(FirmScope::class)
            ->where('bank_account_id', $rec->bank_account_id)->where('status', 'draft')
            ->whereDate('period_end', '<', $rec->period_end->toDateString())->exists();
        if ($earlierDraft) {
            $problems[] = 'An earlier month of this bank account is not signed off yet.';
        }

        return $problems;
    }
}
