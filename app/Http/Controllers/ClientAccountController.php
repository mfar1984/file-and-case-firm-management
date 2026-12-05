<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsCase;
use App\Models\BankAccount;
use App\Models\ClientAccountTransaction;
use App\Models\CourtCase;
use App\Models\Receipt;
use App\Models\TaxInvoice;
use App\Scopes\FirmScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Services\ClientAccountReconciliationService;

/**
 * Client (trust) account ledger, kept per case. Money held for clients is
 * recorded separately from office money; it never goes below zero per case.
 */
class ClientAccountController extends Controller
{
    use FindsCase;

    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $showZero = $request->boolean('all');

        $sums = ClientAccountTransaction::query()
            ->whereNull('voided_at')
            ->groupBy('case_id')
            ->selectRaw('case_id, SUM(' . ClientAccountTransaction::signedSql() . ') as balance, MAX(txn_date) as last_txn, COUNT(*) as txn_count')
            ->get()
            ->keyBy('case_id');

        $cases = CourtCase::withoutGlobalScope(FirmScope::class)
            ->whereIn('id', $sums->keys())
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('case_number', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%")))
            ->get(['id', 'case_number', 'title', 'firm_id'])
            ->map(function ($case) use ($sums) {
                $row = $sums[$case->id];
                $case->balance = round((float) $row->balance, 2);
                $case->last_txn = $row->last_txn;
                $case->txn_count = $row->txn_count;

                return $case;
            })
            ->when(! $showZero, fn ($c) => $c->filter(fn ($case) => abs($case->balance) >= 0.005))
            ->sortByDesc('balance')
            ->values();

        $totalHeld = round($sums->sum(fn ($r) => (float) $r->balance), 2);

        return view('client-account.index', compact('cases', 'totalHeld', 'search', 'showZero'));
    }

    /**
     * Client ledger balances as at a date, with exceptions: debit (overdrawn)
     * balances and dormant balances (no movement for a number of months).
     */
    public function balances(Request $request)
    {
        [$firmId, $asAt, $dormantMonths, $filter, $rows] = $this->balanceRows($request);

        return view('client-account.balances', [
            'rows' => $rows,
            'asAt' => $asAt,
            'dormantMonths' => $dormantMonths,
            'filter' => $filter,
            'total' => round((float) $rows->sum('balance'), 2),
            'counts' => $this->balanceCounts($firmId, $asAt, $dormantMonths),
        ]);
    }

    public function balancesPdf(Request $request)
    {
        [$firmId, $asAt, $dormantMonths, $filter, $rows] = $this->balanceRows($request);
        $firm = ClientAccountReconciliationController::letterhead($firmId);
        activity()->causedBy(auth()->user())->withProperties(['as_at' => $asAt->toDateString(), 'filter' => $filter])
            ->log('Client ledger balances printed');

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.client-ledger-balances', [
            'rows' => $rows, 'asAt' => $asAt, 'dormantMonths' => $dormantMonths, 'filter' => $filter,
            'total' => round((float) $rows->sum('balance'), 2), 'firm' => $firm,
        ])->setPaper('A4', 'portrait')->download('client-ledger-balances-' . $asAt->format('Y-m-d') . '.pdf');
    }

    private function balanceRows(Request $request): array
    {
        $firmId = session('current_firm_id') ?? auth()->user()->firm_id;
        abort_unless($firmId, 403, 'Choose a firm first.');
        $request->validate([
            'as_at' => ['nullable', 'date', 'before_or_equal:today'],
            'dormant_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'filter' => ['nullable', Rule::in(['balance', 'debit', 'dormant', 'all'])],
        ]);
        $asAt = $request->filled('as_at') ? \Carbon\Carbon::parse($request->as_at)->startOfDay() : today();
        $dormantMonths = (int) ($request->dormant_months ?: 12);
        $filter = $request->filter ?: 'balance';
        $dormantBefore = $asAt->copy()->subMonthsNoOverflow($dormantMonths);

        $rows = app(ClientAccountReconciliationService::class)->caseBalances((int) $firmId, $asAt)
            ->map(function ($r) use ($dormantBefore) {
                $r->debit = $r->balance < -0.005;
                $r->dormant = $r->balance > 0.005 && $r->last_txn && $r->last_txn->lt($dormantBefore);

                return $r;
            })
            ->filter(fn ($r) => match ($filter) {
                'debit' => $r->debit,
                'dormant' => $r->dormant,
                'all' => true,
                default => abs($r->balance) >= 0.005,
            })->values();

        return [(int) $firmId, $asAt, $dormantMonths, $filter, $rows];
    }

    private function balanceCounts(int $firmId, $asAt, int $dormantMonths): array
    {
        $dormantBefore = $asAt->copy()->subMonthsNoOverflow($dormantMonths);
        $all = app(ClientAccountReconciliationService::class)->caseBalances($firmId, $asAt);

        return [
            'balance' => $all->filter(fn ($r) => abs($r->balance) >= 0.005)->count(),
            'debit' => $all->filter(fn ($r) => $r->balance < -0.005)->count(),
            'dormant' => $all->filter(fn ($r) => $r->balance > 0.005 && $r->last_txn && $r->last_txn->lt($dormantBefore))->count(),
            'all' => $all->count(),
        ];
    }

    public function ledger($id)
    {
        $case = $this->findCase($id);
        $transactions = ClientAccountTransaction::withoutGlobalScope(FirmScope::class)
            ->where('case_id', $case->id)
            ->with(['createdBy:id,name', 'receipt:id,receipt_no', 'bankAccount:id,name'])
            ->orderBy('txn_date')->orderBy('id')
            ->get();

        $running = 0.0;
        foreach ($transactions as $t) {
            if (! $t->isVoid()) {
                $running += $t->signedAmount();
            }
            $t->running_balance = round($running, 2);
        }

        $invoices = TaxInvoice::withoutGlobalScope(FirmScope::class)
            ->where('case_id', $case->id)
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->orderBy('invoice_date')
            ->get(['id', 'invoice_no', 'total', 'status']);

        $clientBanks = BankAccount::forFirm($case->firm_id)->client()->orderBy('name')->get();
        $banks = $clientBanks->where('is_active', true)->values();
        $reconciliation = app(ClientAccountReconciliationService::class);

        return view('client-account.ledger', [
            'case' => $case,
            'transactions' => $transactions->reverse()->values(),
            'balance' => round($running, 2),
            'invoices' => $invoices,
            'banks' => $banks,
            // Every client bank (an inactive one can still hold locked entries), as the server checks them.
            'lockDates' => $clientBanks->mapWithKeys(fn ($b) => [$b->id => $reconciliation->lockDate($b->id)?->toDateString()]),
            'maxLock' => $reconciliation->lockDateFor((int) $case->firm_id, null)?->toDateString(),
        ]);
    }

    public function store(Request $request, $id): RedirectResponse
    {
        $case = $this->findCase($id);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ClientAccountTransaction::TYPES))],
            'txn_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999'],
            'method' => ['nullable', Rule::in(array_keys(ClientAccountTransaction::METHODS))],
            'reference' => ['nullable', 'string', 'max:255'],
            'payee' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:255'],
            'tax_invoice_id' => ['nullable', 'integer'],
            'create_receipt' => ['nullable', 'boolean'],
            'bank_account_id' => ['nullable', 'integer'],
        ]);
        $amount = round((float) $data['amount'], 2);
        $date = \Carbon\Carbon::parse($data['txn_date'])->toDateString();

        // Once the firm has a client bank account, every entry says which one it went through.
        $banks = BankAccount::forFirm($case->firm_id)->client()->active()->get();
        $bank = null;
        if ($banks->isNotEmpty()) {
            $bank = ! empty($data['bank_account_id']) ? $banks->firstWhere('id', (int) $data['bank_account_id']) : ($banks->count() === 1 ? $banks->first() : null);
            if (! $bank) {
                throw ValidationException::withMessages(['bank_account_id' => 'Choose the client bank account.']);
            }
        }
        $reconciliation = app(ClientAccountReconciliationService::class);
        $reconciliation->assertOpen((int) $case->firm_id, $bank?->id, $date);

        $invoice = null;
        if ($data['type'] === 'transfer_to_office' && ! empty($data['tax_invoice_id'])) {
            $invoice = TaxInvoice::withoutGlobalScope(FirmScope::class)
                ->where('case_id', $case->id)->find($data['tax_invoice_id']);
            if (! $invoice) {
                throw ValidationException::withMessages(['tax_invoice_id' => 'Choose an invoice of this case.']);
            }
        }

        $txn = DB::transaction(function () use ($case, $data, $amount, $date, $invoice, $request, $bank, $reconciliation) {
            // Serialise writers for this case so two withdrawals cannot both pass the balance check.
            CourtCase::withoutGlobalScope(FirmScope::class)->whereKey($case->id)->lockForUpdate()->first();
            // And with a sign-off of the same bank: check the month lock again under the bank lock.
            $locked = $reconciliation->lockBanks((int) $case->firm_id, $bank?->id);
            if ($bank && ! $locked->contains(fn ($b) => $b->id === $bank->id && $b->type === 'client' && $b->is_active)) {
                throw ValidationException::withMessages(['bank_account_id' => 'This bank account was changed meanwhile. Choose the client bank account again.']);
            }
            $reconciliation->assertOpen((int) $case->firm_id, $bank?->id, $date);

            if ($data['type'] !== 'deposit') {
                $headroom = ClientAccountTransaction::headroom($case->id, $date);
                if ($amount > $headroom + 0.001) {
                    throw ValidationException::withMessages([
                        'amount' => 'Insufficient client account balance. Available on ' . \Carbon\Carbon::parse($date)->format('d/m/Y') . ': RM ' . number_format(max($headroom, 0), 2) . '.',
                    ]);
                }
            }

            $receiptId = null;
            if ($data['type'] === 'transfer_to_office' && $request->boolean('create_receipt')) {
                $receiptId = $this->createOfficeReceipt($case, $amount, $date, $invoice, $data)->id;
            }

            return ClientAccountTransaction::create([
                'firm_id' => $case->firm_id,
                'case_id' => $case->id,
                'txn_date' => $date,
                'type' => $data['type'],
                'amount' => $amount,
                'method' => $data['method'] ?? null,
                'reference' => $data['reference'] ?? null,
                'payee' => $data['payee'] ?? null,
                'description' => $data['description'],
                'receipt_id' => $receiptId,
                'tax_invoice_id' => $invoice?->id,
                'created_by' => auth()->id(),
                'bank_account_id' => $bank?->id,
            ]);
        }, ClientAccountReconciliationService::TX_ATTEMPTS);

        activity()->performedOn($case)->causedBy(auth()->user())
            ->withProperties(['client_account_txn' => $txn->id, 'type' => $txn->type, 'amount' => $txn->amount])
            ->log('Client account entry recorded');

        $msg = 'Client account entry recorded.' . ($txn->receipt_id ? ' Office receipt created.' : '');

        return redirect()->route('client-account.ledger', $case->id)->with('success', $msg);
    }

    public function void(Request $request, $id, $txnId): RedirectResponse
    {
        $case = $this->findCase($id);
        $data = $request->validate(['void_reason' => ['required', 'string', 'max:255']]);

        DB::transaction(function () use ($case, $txnId, $data) {
            // Lock order: case, then the firm's client banks, then the entry (as in sign-off and clearing).
            CourtCase::withoutGlobalScope(FirmScope::class)->whereKey($case->id)->lockForUpdate()->first();
            $reconciliation = app(ClientAccountReconciliationService::class);
            $reconciliation->lockBanks((int) $case->firm_id, null);
            $txn = ClientAccountTransaction::withoutGlobalScope(FirmScope::class)
                ->where('case_id', $case->id)->lockForUpdate()->findOrFail($txnId);

            if ($txn->isVoid()) {
                throw ValidationException::withMessages(['void_reason' => 'This entry is already void.']);
            }
            $reconciliation->assertOpen((int) $txn->firm_id, $txn->bank_account_id, $txn->txn_date, 'void_reason');

            if ($txn->isCredit()) {
                $headroom = ClientAccountTransaction::headroom($case->id, $txn->txn_date->toDateString());
                if ((float) $txn->amount > $headroom + 0.001) {
                    throw ValidationException::withMessages([
                        'void_reason' => 'Cannot void this deposit: money from it has already been paid out. Void the later payments first.',
                    ]);
                }
            }

            $txn->update(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $data['void_reason']]);

            if ($txn->receipt_id) {
                $receipt = Receipt::withoutGlobalScope(FirmScope::class)->find($txn->receipt_id);
                if ($receipt && $receipt->status !== 'cancelled') {
                    $receipt->update(['status' => 'cancelled']);
                    if ($receipt->tax_invoice_id) {
                        $this->syncInvoiceStatus($receipt->tax_invoice_id);
                    }
                }
            }
        }, ClientAccountReconciliationService::TX_ATTEMPTS);

        activity()->performedOn($case)->causedBy(auth()->user())
            ->withProperties(['client_account_txn' => (int) $txnId, 'reason' => $data['void_reason']])
            ->log('Client account entry voided');

        return redirect()->route('client-account.ledger', $case->id)->with('success', 'Entry voided.');
    }

    private function createOfficeReceipt(CourtCase $case, float $amount, string $date, ?TaxInvoice $invoice, array $data): Receipt
    {
        $receipt = Receipt::create([
            'receipt_no' => Receipt::generateReceiptNumber(),
            'case_id' => $case->id,
            'tax_invoice_id' => $invoice?->id,
            'receipt_date' => $date,
            'payment_reference' => $data['reference'] ?? 'Client account transfer',
            'payment_method' => 'bank_transfer',
            'amount_paid' => $amount,
            'outstanding_balance' => 0,
            'payment_notes' => 'Transferred from client account: ' . $data['description'],
            'status' => 'confirmed',
            'firm_id' => $case->firm_id,
        ]);

        if ($invoice) {
            $this->syncInvoiceStatus($invoice->id, $receipt);
        }

        return $receipt;
    }

    private function syncInvoiceStatus(int $invoiceId, ?Receipt $receipt = null): void
    {
        $invoice = TaxInvoice::withoutGlobalScope(FirmScope::class)->find($invoiceId);
        if (! $invoice) {
            return;
        }

        $paid = (float) Receipt::withoutGlobalScope(FirmScope::class)
            ->where('tax_invoice_id', $invoice->id)->where('status', '!=', 'cancelled')->sum('amount_paid');
        $outstanding = max(round((float) $invoice->total - $paid, 2), 0);

        $receipt?->update(['outstanding_balance' => $outstanding]);
        $invoice->update(['status' => $outstanding <= 0 ? 'paid' : ($paid > 0 ? 'partially_paid' : 'sent')]);
    }
}
