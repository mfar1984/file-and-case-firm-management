<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientDocument;
use App\Scopes\FirmScope;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Client due diligence (KYC / AMLA): status, risk rating and identification documents. */
class ClientKycController extends Controller
{
    public function update(Request $request, $id): RedirectResponse
    {
        $client = $this->findClient($id);
        $data = $request->validate([
            'kyc_status' => ['required', Rule::in(['pending', 'verified', 'rejected'])],
            'kyc_verified_at' => ['nullable', 'required_if:kyc_status,verified', 'date', 'before_or_equal:today'],
            'risk_rating' => ['nullable', 'required_if:kyc_status,verified', Rule::in(['low', 'medium', 'high'])],
            'kyc_review_date' => ['nullable', 'date'],
            'is_pep' => ['nullable', 'boolean'],
            'source_of_funds' => ['nullable', 'string', 'max:255'],
            'source_of_wealth' => ['nullable', 'string', 'max:255'],
            'kyc_notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'kyc_verified_at.required_if' => 'Enter the date the identity was verified.',
            'risk_rating.required_if' => 'Choose a risk rating when marking KYC as verified.',
        ]);

        $isPep = $request->boolean('is_pep');
        $risk = $data['risk_rating'] ?? null;
        // A politically exposed person is always high risk (enhanced due diligence).
        if ($isPep && $risk !== null) {
            $risk = 'high';
        }

        $verifiedAt = $data['kyc_status'] === 'verified' ? Carbon::parse($data['kyc_verified_at']) : null;
        $review = $data['kyc_review_date'] ?? null;
        if ($verifiedAt && ! $review && $risk) {
            $review = $verifiedAt->copy()->addMonths(Client::KYC_REVIEW_MONTHS[$risk])->toDateString();
        }

        $client->forceFill([
            'kyc_status' => $data['kyc_status'],
            'kyc_verified_at' => $verifiedAt?->toDateString(),
            'kyc_verified_by' => $verifiedAt ? auth()->id() : null,
            'kyc_review_date' => $data['kyc_status'] === 'verified' ? $review : null,
            'risk_rating' => $risk,
            'is_pep' => $isPep,
            'source_of_funds' => $data['source_of_funds'] ?? null,
            'source_of_wealth' => $data['source_of_wealth'] ?? null,
            'kyc_notes' => $data['kyc_notes'] ?? null,
        ])->save();

        activity()->performedOn($client)->causedBy(auth()->user())
            ->withProperties(['kyc_status' => $client->kyc_status, 'risk_rating' => $client->risk_rating, 'is_pep' => $client->is_pep])
            ->log('KYC updated');

        return redirect()->to(route('client.show', $client->id) . '#kyc')->with('success', 'KYC details saved.');
    }

    public function storeDocument(Request $request, $id): RedirectResponse
    {
        $client = $this->findClient($id);
        $data = $request->validate([
            'document_type' => ['required', Rule::in(array_keys(ClientDocument::TYPES))],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'expiry_date' => ['nullable', 'date'],
        ]);

        $file = $request->file('file');
        ClientDocument::create([
            'firm_id' => $client->firm_id,
            'client_id' => $client->id,
            'document_type' => $data['document_type'],
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $file->store('client-kyc', ClientDocument::DISK),
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'expiry_date' => $data['expiry_date'] ?? null,
            'uploaded_by' => auth()->id(),
        ]);

        return redirect()->to(route('client.show', $client->id) . '#kyc')->with('success', 'Document uploaded.');
    }

    public function downloadDocument($id, $docId)
    {
        $client = $this->findClient($id);
        $doc = ClientDocument::withoutGlobalScope(FirmScope::class)->where('client_id', $client->id)->findOrFail($docId);
        $disk = Storage::disk(ClientDocument::DISK);
        abort_unless($disk->exists($doc->file_path), 404);

        return $disk->download($doc->file_path, $doc->file_name);
    }

    public function destroyDocument($id, $docId): RedirectResponse
    {
        $client = $this->findClient($id);
        $doc = ClientDocument::withoutGlobalScope(FirmScope::class)->where('client_id', $client->id)->findOrFail($docId);
        Storage::disk(ClientDocument::DISK)->delete($doc->file_path);
        $doc->delete();

        return redirect()->to(route('client.show', $client->id) . '#kyc')->with('success', 'Document deleted.');
    }

    private function findClient($id): Client
    {
        $user = auth()->user();
        $query = $user->hasRole('Super Administrator') && ! session('current_firm_id')
            ? Client::withoutFirmScope()
            : Client::query();

        return $query->findOrFail($id);
    }
}
