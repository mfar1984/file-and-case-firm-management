<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Services\ClientAccountReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The firm's bank accounts (client / office), used by the client account and its reconciliation. */
class BankAccountController extends Controller
{
    private function firmId(): int
    {
        $firmId = session('current_firm_id') ?? auth()->user()->firm_id;
        abort_unless($firmId, 403, 'Choose a firm first.');

        return (int) $firmId;
    }

    public function index(): View
    {
        $firmId = $this->firmId();
        $accounts = BankAccount::forFirm($firmId)->withCount(['transactions', 'reconciliations'])
            ->orderByDesc('is_active')->orderBy('type')->orderBy('name')->get();

        return view('client-account.banks', compact('accounts'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $account = BankAccount::create($data + ['firm_id' => $this->firmId(), 'is_active' => true]);
        activity()->performedOn($account)->causedBy(auth()->user())->log("Bank account {$account->name} added");

        return redirect()->route('bank-accounts.index')->with('success', "Bank account \"{$account->name}\" added.");
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $firmId = $this->firmId();
        BankAccount::forFirm($firmId)->findOrFail($id);
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');

        // Under the row lock that ledger entries take, so no entry can land while the type changes.
        $account = DB::transaction(function () use ($firmId, $id, $data) {
            // Same lock order as ledger entries, voids and sign-off: the firm's client banks first.
            app(ClientAccountReconciliationService::class)->lockBanks($firmId, null);
            $account = BankAccount::forFirm($firmId)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($account->type !== $data['type'] && ($account->transactions()->exists() || $account->reconciliations()->exists())) {
                return null;
            }
            $account->update($data);

            return $account;
        }, ClientAccountReconciliationService::TX_ATTEMPTS);
        if (! $account) {
            return back()->withErrors(['type' => 'This account already has client account entries or reconciliations: its type cannot change.'])->withInput();
        }
        activity()->performedOn($account)->causedBy(auth()->user())->log("Bank account {$account->name} updated");

        return redirect()->route('bank-accounts.index')->with('success', "Bank account \"{$account->name}\" saved.");
    }

    public function destroy($id): RedirectResponse
    {
        $firmId = $this->firmId();
        $deleted = DB::transaction(function () use ($firmId, $id) {
            app(ClientAccountReconciliationService::class)->lockBanks($firmId, null);
            $account = BankAccount::forFirm($firmId)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($account->transactions()->exists() || $account->reconciliations()->exists()) {
                return false;
            }

            return $account->delete();
        }, ClientAccountReconciliationService::TX_ATTEMPTS);
        if (! $deleted) {
            return back()->with('error', 'This account has entries or reconciliations: deactivate it instead of deleting it.');
        }

        return redirect()->route('bank-accounts.index')->with('success', 'Bank account deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:50'],
            'type' => ['required', Rule::in(array_keys(BankAccount::TYPES))],
        ]);
    }
}
