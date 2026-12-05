<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\ClientAccountReconciliation;
use App\Models\ClientAccountTransaction;
use App\Models\Firm;
use App\Scopes\FirmScope;
use App\Services\ClientAccountReconciliationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Monthly client account reconciliation (Solicitors' Account Rules): prepared by
 * accounts staff, signed off by a partner. A signed-off month is locked.
 */
class ClientAccountReconciliationController extends Controller
{
    public function __construct(private ClientAccountReconciliationService $service)
    {
    }

    private function firmId(): int
    {
        $firmId = session('current_firm_id') ?? auth()->user()->firm_id;
        abort_unless($firmId, 403, 'Choose a firm first.');

        return (int) $firmId;
    }

    private function find($id): ClientAccountReconciliation
    {
        return ClientAccountReconciliation::forFirm($this->firmId())->with('bankAccount')->findOrFail($id);
    }

    public function index(): View
    {
        $firmId = $this->firmId();
        $banks = BankAccount::forFirm($firmId)->client()->orderByDesc('is_active')->orderBy('name')->get();
        $reconciliations = ClientAccountReconciliation::forFirm($firmId)
            ->with(['bankAccount', 'preparedBy:id,name', 'signedOffBy:id,name'])
            ->orderByDesc('period_end')->orderBy('bank_account_id')->paginate(24);
        $unassigned = ClientAccountTransaction::forFirm($firmId)->whereNull('voided_at')->whereNull('bank_account_id')->count();
        $suggestedMonth = now()->subMonthNoOverflow()->format('Y-m');

        return view('client-account.reconciliations', compact('banks', 'reconciliations', 'unassigned', 'suggestedMonth'));
    }

    public function store(Request $request): RedirectResponse
    {
        $firmId = $this->firmId();
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'month' => ['required', 'date_format:Y-m'],
            'statement_balance' => ['required', 'numeric', 'min:-9999999999999', 'max:9999999999999'],
        ], ['month.date_format' => 'Choose the month of the bank statement.']);

        $bank = BankAccount::forFirm($firmId)->client()->find($data['bank_account_id']);
        if (! $bank) {
            throw ValidationException::withMessages(['bank_account_id' => 'Choose a client bank account of this firm.']);
        }
        $periodEnd = Carbon::createFromFormat('Y-m', $data['month'])->endOfMonth()->startOfDay();
        if ($periodEnd->gt(now()->endOfMonth())) {
            throw ValidationException::withMessages(['month' => 'The month cannot be in the future.']);
        }
        [$rec, $existing] = DB::transaction(function () use ($firmId, $bank, $periodEnd, $data) {
            // Under the bank lock, so a sign-off or a second start of the same month cannot interleave.
            $locked = $this->service->lockBanks($firmId, $bank->id);
            if (! $locked->contains(fn ($b) => $b->id === $bank->id && $b->type === 'client')) {
                throw ValidationException::withMessages(['bank_account_id' => 'This bank account was changed meanwhile. Choose a client bank account again.']);
            }
            $lock = $this->service->lockDate($bank->id);
            if ($lock && $periodEnd->lte($lock)) {
                throw ValidationException::withMessages(['month' => 'This bank account is already signed off up to ' . $lock->format('d/m/Y') . '.']);
            }
            $existing = ClientAccountReconciliation::forFirm($firmId)->where('bank_account_id', $bank->id)
                ->whereDate('period_end', $periodEnd->toDateString())->first();
            if ($existing) {
                return [null, $existing];
            }

            return [ClientAccountReconciliation::create([
                'firm_id' => $firmId,
                'bank_account_id' => $bank->id,
                'period_end' => $periodEnd->toDateString(),
                'statement_balance' => round((float) $data['statement_balance'], 2),
                'status' => 'draft',
                'prepared_by' => auth()->id(),
            ]), null];
        }, ClientAccountReconciliationService::TX_ATTEMPTS);
        if ($existing) {
            return redirect()->route('client-account.reconciliations.show', $existing->id)
                ->with('success', 'A reconciliation for this month already exists.');
        }
        activity()->performedOn($rec)->causedBy(auth()->user())
            ->log("Client account reconciliation started: {$bank->name}, {$periodEnd->format('M Y')}");

        return redirect()->route('client-account.reconciliations.show', $rec->id)
            ->with('success', 'Reconciliation started. Tick the entries that appear on the bank statement.');
    }

    public function show($id): View
    {
        $rec = $this->find($id)->load(['preparedBy:id,name', 'signedOffBy:id,name']);
        $f = $this->service->figures($rec);
        $problems = $rec->isSignedOff() ? [] : $this->service->signOffProblems($rec, $f);

        // Entries that can be ticked: through this bank, up to the month end, not cleared in a
        // signed-off month.
        $checklist = $rec->isSignedOff() ? collect() : ClientAccountTransaction::forFirm($rec->firm_id)
            ->whereNull('voided_at')->where('bank_account_id', $rec->bank_account_id)
            ->whereDate('txn_date', '<=', $rec->period_end->toDateString())
            // Entries cleared in a signed-off month stay as they are; everything else is listed,
            // ticked when it is on this statement.
            ->when($f['lock_date'], fn ($q) => $q->where(fn ($q) => $q->whereNull('cleared_date')
                ->orWhereDate('cleared_date', '>', $f['lock_date']->toDateString())))
            ->with('courtCase:id,case_number')->orderBy('txn_date')->orderBy('id')->get();

        $isLatestSigned = $rec->isSignedOff() && ! ClientAccountReconciliation::forFirm($rec->firm_id)
            ->where('bank_account_id', $rec->bank_account_id)->where('status', 'signed_off')
            ->whereDate('period_end', '>', $rec->period_end->toDateString())->exists();

        return view('client-account.reconciliation', compact('rec', 'f', 'problems', 'checklist', 'isLatestSigned'));
    }

    /**
     * Lock the bank row(s) and the reconciliation row, and return the reconciliation as it
     * is now (another user may have signed it off or reopened it a moment ago).
     */
    private function lockForChange(ClientAccountReconciliation $rec, bool $allFirmBanks = false): ClientAccountReconciliation
    {
        $this->service->lockBanks((int) $rec->firm_id, $allFirmBanks ? null : (int) $rec->bank_account_id);

        return ClientAccountReconciliation::withoutGlobalScope(FirmScope::class)->with('bankAccount')
            ->whereKey($rec->id)->lockForUpdate()->firstOrFail();
    }

    /** Save the statement balance, notes and which entries are on the statement. */
    public function update(Request $request, $id): RedirectResponse
    {
        $rec = $this->find($id);
        abort_if($rec->isSignedOff(), 403, 'This reconciliation is signed off.');

        // One field per checklist row: the statement date, or empty when not on the statement.
        $data = $request->validate([
            'statement_balance' => ['required', 'numeric', 'min:-9999999999999', 'max:9999999999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'row_count' => ['nullable', 'integer', 'min:0'],
            'rows' => ['nullable', 'array'],
            'rows.*' => ['nullable', 'date'],
        ]);
        $rows = (array) ($data['rows'] ?? []);
        // A long checklist can be cut short by the server's max_input_vars: never act on half a form.
        if (isset($data['row_count']) && count($rows) !== (int) $data['row_count']) {
            return redirect()->route('client-account.reconciliations.show', $rec->id)->withInput()
                ->with('error', 'Not all the rows of the checklist reached the server (' . count($rows) . ' of ' . (int) $data['row_count']
                    . '). Nothing was saved. Ask the administrator to raise PHP max_input_vars.');
        }
        $errors = [];

        $result = DB::transaction(function () use ($rec, $data, $rows, &$errors) {
            $errors = [];
            $rec = $this->lockForChange($rec);
            if ($rec->isSignedOff()) {
                return false;
            }
            $lock = $this->service->lockDate($rec->bank_account_id);
            $rec->update(['statement_balance' => round((float) $data['statement_balance'], 2), 'notes' => $data['notes'] ?? null]);

            $txns = ClientAccountTransaction::forFirm($rec->firm_id)->whereIn('id', array_map('intval', array_keys($rows)))
                ->where('bank_account_id', $rec->bank_account_id)->whereNull('voided_at')
                ->whereDate('txn_date', '<=', $rec->period_end->toDateString())->lockForUpdate()->get();

            foreach ($txns as $txn) {
                // Cleared in a signed-off month: left alone.
                if ($txn->cleared_date && $lock && $txn->cleared_date->lte($lock)) {
                    continue;
                }
                $value = $rows[$txn->id] ?? null;
                if (blank($value)) {
                    // Cleared after this month end (on a later statement): not this month's business.
                    if ($txn->cleared_date && $txn->cleared_date->gt($rec->period_end)) {
                        continue;
                    }
                    if ($txn->cleared_date) {
                        $txn->update(['cleared_date' => null, 'cleared_by' => null]);
                    }
                    continue;
                }
                $date = Carbon::parse($value)->startOfDay();
                if ($date->lt($txn->txn_date) || $date->gt(today()) || ($lock && $date->lte($lock))) {
                    $errors[] = "Entry of {$txn->txn_date->format('d/m/Y')} (RM " . number_format((float) $txn->amount, 2)
                        . '): the statement date must be on or after the entry date, not in the future, and after the last signed-off month.';
                    continue;
                }
                if (! $txn->cleared_date || ! $txn->cleared_date->equalTo($date)) {
                    $txn->update(['cleared_date' => $date->toDateString(), 'cleared_by' => auth()->id()]);
                }
            }

            return true;
        }, ClientAccountReconciliationService::TX_ATTEMPTS);

        $redirect = redirect()->route('client-account.reconciliations.show', $rec->id);
        if (! $result) {
            return $redirect->with('error', 'This reconciliation was signed off meanwhile: nothing was saved.');
        }

        return $errors
            ? $redirect->withErrors(['cleared' => $errors])->with('success', 'Saved, except the entries listed.')
            : $redirect->with('success', 'Reconciliation saved.');
    }

    /** Put entries that have no bank account yet (up to the month end) on this reconciliation's bank. */
    public function assignUnassigned($id): RedirectResponse
    {
        $rec = $this->find($id);
        abort_if($rec->isSignedOff(), 403, 'This reconciliation is signed off.');

        $count = DB::transaction(function () use ($rec) {
            $rec = $this->lockForChange($rec, true);
            if ($rec->isSignedOff()) {
                return null;
            }
            $lock = $this->service->lockDateFor($rec->firm_id, null);

            return ClientAccountTransaction::forFirm($rec->firm_id)->whereNull('voided_at')->whereNull('bank_account_id')
                ->whereDate('txn_date', '<=', $rec->period_end->toDateString())
                ->when($lock, fn ($q) => $q->whereDate('txn_date', '>', $lock->toDateString()))
                ->update(['bank_account_id' => $rec->bank_account_id]);
        }, ClientAccountReconciliationService::TX_ATTEMPTS);
        if ($count === null) {
            return redirect()->route('client-account.reconciliations.show', $rec->id)->with('error', 'This reconciliation was signed off meanwhile.');
        }

        activity()->performedOn($rec)->causedBy(auth()->user())
            ->withProperties(['entries' => $count])->log("{$count} client account entries put on {$rec->bankAccount->name}");

        return redirect()->route('client-account.reconciliations.show', $rec->id)
            ->with('success', "{$count} entr" . ($count === 1 ? 'y' : 'ies') . " put on {$rec->bankAccount->name}.");
    }

    public function signOff($id): RedirectResponse
    {
        $rec = $this->find($id);

        return DB::transaction(function () use ($rec) {
            // Same locks as ledger entries and voids, so none can slip in while the figures are read.
            $rec = $this->lockForChange($rec);
            if ($rec->isSignedOff()) {
                return redirect()->route('client-account.reconciliations.show', $rec->id)->with('error', 'Already signed off.');
            }
            $f = $this->service->figures($rec);
            $problems = $this->service->signOffProblems($rec, $f);
            if ($problems) {
                return redirect()->route('client-account.reconciliations.show', $rec->id)->withErrors(['sign_off' => $problems]);
            }

            $rec->update([
                'status' => 'signed_off',
                'cash_book_balance' => $f['cash_book'],
                'uncleared_deposits' => $f['uncleared_deposits_total'],
                'unpresented_payments' => $f['unpresented_payments_total'],
                'ledger_total' => $f['ledger_total'],
                'signed_off_by' => auth()->id(),
                'signed_off_at' => now(),
            ]);
            activity()->performedOn($rec)->causedBy(auth()->user())
                ->withProperties(['cash_book' => $f['cash_book'], 'statement' => $f['statement'], 'ledger_total' => $f['ledger_total']])
                ->log("Client account reconciliation signed off: {$rec->bankAccount->name}, {$rec->period_end->format('M Y')}");

            return redirect()->route('client-account.reconciliations.show', $rec->id)
                ->with('success', 'Signed off. Entries up to ' . $rec->period_end->format('d/m/Y') . ' are now locked for this bank account.');
        }, ClientAccountReconciliationService::TX_ATTEMPTS);
    }

    /** Undo the latest sign-off of a bank account (unlocks its month). */
    public function reopen(Request $request, $id): RedirectResponse
    {
        $rec = $this->find($id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return DB::transaction(function () use ($rec, $data) {
            $rec = $this->lockForChange($rec);
            if (! $rec->isSignedOff()) {
                return redirect()->route('client-account.reconciliations.show', $rec->id)->with('error', 'This reconciliation is not signed off.');
            }
            $later = ClientAccountReconciliation::forFirm($rec->firm_id)->where('bank_account_id', $rec->bank_account_id)
                ->where('status', 'signed_off')->whereDate('period_end', '>', $rec->period_end->toDateString())->exists();
            if ($later) {
                return back()->with('error', 'Reopen the later signed-off months of this bank account first.');
            }

            $rec->update(['status' => 'draft', 'signed_off_by' => null, 'signed_off_at' => null]);
            activity()->performedOn($rec)->causedBy(auth()->user())->withProperties(['reason' => $data['reason']])
                ->log("Client account reconciliation reopened: {$rec->bankAccount->name}, {$rec->period_end->format('M Y')}");

            return redirect()->route('client-account.reconciliations.show', $rec->id)->with('success', 'Reconciliation reopened: the month is unlocked.');
        });
    }

    public function destroy($id): RedirectResponse
    {
        $rec = $this->find($id);
        abort_if($rec->isSignedOff(), 403, 'A signed-off reconciliation cannot be deleted.');
        $deleted = DB::transaction(function () use ($rec) {
            $rec = $this->lockForChange($rec);

            return $rec->isSignedOff() ? false : $rec->delete();
        });
        if (! $deleted) {
            return redirect()->route('client-account.reconciliations.show', $rec->id)->with('error', 'This reconciliation was signed off meanwhile.');
        }

        return redirect()->route('client-account.reconciliations.index')->with('success', 'Draft reconciliation deleted.');
    }

    public function pdf($id)
    {
        $rec = $this->find($id)->load(['preparedBy:id,name', 'signedOffBy:id,name']);
        $f = $this->service->figures($rec);
        $firm = $this->letterhead($rec->firm_id);

        activity()->performedOn($rec)->causedBy(auth()->user())->log('Client account reconciliation printed');

        return Pdf::loadView('pdf.client-account-reconciliation', compact('rec', 'f', 'firm'))
            ->setPaper('A4', 'portrait')
            ->download('reconciliation-' . str($rec->bankAccount->name)->slug() . '-' . $rec->period_end->format('Y-m') . '.pdf');
    }

    /** Firm details for printed reports. */
    public static function letterhead(int $firmId): object
    {
        $settings = \App\Models\FirmSetting::withoutGlobalScopes()->where('firm_id', $firmId)->first();
        $firm = Firm::find($firmId);

        return (object) [
            'name' => $settings->firm_name ?? $firm->name ?? '',
            'registration_number' => $settings->registration_number ?? $firm->registration_number ?? null,
            'address' => $settings->address ?? $firm->address ?? null,
            'phone' => $settings->phone_number ?? $firm->phone ?? null,
            'email' => $settings->email ?? $firm->email ?? null,
        ];
    }
}
