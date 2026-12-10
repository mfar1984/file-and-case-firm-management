<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use App\Models\FileType;
use Illuminate\Support\Str;

class FileManagementController extends Controller
{
    /**
     * Display the file management page
     */
    public function index(Request $request)
    {
        // Apply firm scope filtering
        $user = auth()->user();

        if ($user->hasRole('Super Administrator')) {
            if (session('current_firm_id')) {
                $query = CaseFile::forFirm(session('current_firm_id'));
            } else {
                $query = CaseFile::withoutFirmScope();
            }
        } else {
            $query = CaseFile::query(); // HasFirmScope trait handles filtering
        }

        // Filter by case reference
        if ($request->filled('case_ref')) {
            $query->byCase($request->case_ref);
        }

        // Filter by file type
        if ($request->filled('file_type')) {
            $query->byType($request->file_type);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->byStatus($request->status);
        }

        $files = $query->latestVersions()->with('fileType')->orderBy('created_at', 'desc')->get();

        // Get available cases for dropdown with firm scope
        if ($user->hasRole('Super Administrator')) {
            if (session('current_firm_id')) {
                $cases = \App\Models\CourtCase::forFirm(session('current_firm_id'))->pluck('case_number')->filter()->values();
            } else {
                $cases = \App\Models\CourtCase::withoutFirmScope()->pluck('case_number')->filter()->values();
            }
        } else {
            $cases = \App\Models\CourtCase::pluck('case_number')->filter()->values();
        }

        // Get file types from DB for dropdowns with firm scope
        if ($user->hasRole('Super Administrator')) {
            if (session('current_firm_id')) {
                $fileTypes = FileType::forFirm(session('current_firm_id'))->active()->orderBy('description')->get(['id','code','description']);
            } else {
                $fileTypes = FileType::withoutFirmScope()->active()->orderBy('description')->get(['id','code','description']);
            }
        } else {
            $fileTypes = FileType::active()->orderBy('description')->get(['id','code','description']);
        }

        return view('file-management', compact('files', 'cases', 'fileTypes'));
    }

    /**
     * Store a newly uploaded file
     */
    public function store(Request $request)
    {
        // Debug logging
        \Log::info('File upload request received', [
            'all_data' => $request->all(),
            'case_ref' => $request->case_ref,
            'file_type' => $request->file_type,
            'has_files' => $request->hasFile('files'),
            'files_count' => $request->hasFile('files') ? count($request->file('files')) : 0
        ]);

        $validator = Validator::make($request->all(), [
            'case_ref' => 'required|string',
            'file_type' => 'required|string',
            'files.*' => 'required|file|mimes:pdf,doc,docx,jpg,jpeg,png,zip,rar|max:10240', // 10MB max
            'description' => 'nullable|string|max:500',
            'shared_with_client' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            \Log::error('File upload validation failed', ['errors' => $validator->errors()]);
            return back()->withErrors($validator)->withInput();
        }

        $uploadedFiles = [];

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                // Random file name on the private disk; the original name is
                // kept in file_name for downloads.
                $filePath = $file->store('case-files', CaseFile::DISK);

                \Log::info('Creating CaseFile record', [
                    'case_ref' => $request->case_ref,
                    'category_id' => $request->file_type,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $filePath
                ]);

                // Get current firm context
                $user = auth()->user();
                $firmId = session('current_firm_id') ?? $user->firm_id;

                $caseFile = CaseFile::create([
                    'case_ref' => $request->case_ref,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $filePath,
                    'category_id' => $request->file_type,
                    'file_size' => $file->getSize(),
                    'mime_type' => $file->getMimeType(),
                    'description' => $request->description,
                    'status' => 'IN',
                    'rack_location' => 'Rack A-01', // Default location
                    'firm_id' => $firmId,
                    'shared_with_client' => $request->boolean('shared_with_client'),
                ]);

                // Log file upload
                activity()
                    ->performedOn($caseFile)
                    ->causedBy(auth()->user())
                    ->withProperties([
                        'ip' => request()->ip(),
                        'case_ref' => $caseFile->case_ref,
                        'file_name' => $caseFile->file_name,
                        'file_size' => $caseFile->file_size
                    ])
                    ->log("File {$caseFile->file_name} uploaded for case {$caseFile->case_ref}");

                // Generate a public view hash and save (without changing schema, reuse id-based hash)
                $caseFile->public_hash = hash('sha256', $caseFile->id . '|' . $caseFile->file_path . '|' . config('app.key'));
                // Note: if model doesn't have column, we won't persist; we'll compute on the fly in view()

                \Log::info('CaseFile created successfully', [
                    'id' => $caseFile->id,
                    'category_id' => $caseFile->category_id
                ]);

                $uploadedFiles[] = $caseFile;
            }
        }

        if ($uploadedFiles && $request->boolean('shared_with_client')) {
            $this->notifyClientsOfShared($uploadedFiles[0], count($uploadedFiles));
        }

        return redirect()->route('file-management.index')
            ->with('success', count($uploadedFiles) . ' file(s) uploaded successfully.');
    }

    /** Email the case's clients that documents were shared with them (when the firm has this on). */
    private function notifyClientsOfShared(CaseFile $file, int $count): void
    {
        $case = \App\Models\CourtCase::withoutGlobalScopes()->where('firm_id', $file->firm_id)->where('case_number', $file->case_ref)->first();
        if ($case) {
            app(\App\Services\ClientNotifier::class)->documentsShared($case, $count);
        }
    }

    /**
     * Download a file
     */
    public function download($id)
    {
        $file = CaseFile::findOrFail($id);
        $disk = $file->storageDisk();

        if (!$disk) {
            return back()->with('error', 'File not found.');
        }

        return $disk->download($file->file_path, $file->file_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Secure view by hash (stream inline)
     */
    public function view($hash)
    {
        // Iterate minimal to find match without exposing path
        $file = CaseFile::latest('id')->get()->first(function ($f) use ($hash) {
            $computed = hash('sha256', $f->id . '|' . $f->file_path . '|' . config('app.key'));
            return hash_equals($computed, $hash);
        });

        if (!$file) {
            abort(404);
        }

        $disk = $file->storageDisk();
        if (!$disk) {
            abort(404);
        }

        // Stream inline; nosniff stops the browser treating it as HTML.
        return $disk->response($file->file_path, $file->file_name ?? basename($file->file_path), [
            'Content-Type' => $file->mime_type ?: $disk->mimeType($file->file_path),
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    /**
     * Update file status (IN/OUT)
     */
    public function updateStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:IN,OUT',
            'taken_by' => 'required_if:status,OUT|nullable|string',
            'purpose' => 'required_if:status,OUT|nullable|string',
            'expected_return' => 'required_if:status,OUT|nullable|date',
            'rack_location' => 'required_if:status,IN|nullable|string',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $file = CaseFile::findOrFail($id);
        $oldStatus = $file->status;

        $file->update([
            'status' => $request->status,
            'taken_by' => $request->status === 'OUT' ? $request->taken_by : null,
            'purpose' => $request->status === 'OUT' ? $request->purpose : null,
            'expected_return' => $request->status === 'OUT' ? $request->expected_return : null,
            'rack_location' => $request->status === 'IN' ? $request->rack_location : null,
            'actual_return' => $request->status === 'IN' ? now() : null,
        ]);

        // Log status change
        activity()
            ->performedOn($file)
            ->causedBy(auth()->user())
            ->withProperties([
                'ip' => request()->ip(),
                'old_status' => $oldStatus,
                'new_status' => $request->status,
                'taken_by' => $request->taken_by,
                'purpose' => $request->purpose
            ])
            ->log("File {$file->file_name} status changed from {$oldStatus} to {$request->status}");

        $statusText = $request->status === 'IN' ? 'returned' : 'taken out';
        return back()->with('success', "File has been {$statusText} successfully.");
    }

    /**
     * Delete a file
     */
    /**
     * Upload a new version of a document. Earlier versions are kept and stay downloadable.
     */
    public function uploadVersion(Request $request, $id)
    {
        $current = CaseFile::findOrFail($id);
        $request->validate([
            'file' => 'required|file|mimes:pdf,doc,docx,jpg,jpeg,png,zip,rar|max:10240',
            'version_note' => 'nullable|string|max:255',
        ]);

        $upload = $request->file('file');
        $path = $upload->store('case-files', CaseFile::DISK);

        $newFile = \DB::transaction(function () use ($current, $upload, $path, $request) {
            $group = $current->versions()->lockForUpdate()->get();
            $next = (int) $group->max('version') + 1;
            CaseFile::withoutGlobalScope(\App\Scopes\FirmScope::class)
                ->where('firm_id', $current->firm_id)
                ->where('document_group', $current->document_group)
                ->update(['is_latest' => false]);

            return CaseFile::create([
                'case_ref' => $current->case_ref,
                'file_name' => $upload->getClientOriginalName(),
                'file_path' => $path,
                'category_id' => $current->category_id,
                'file_size' => $upload->getSize(),
                'mime_type' => $upload->getMimeType(),
                'description' => $current->description,
                'status' => 'IN',
                'rack_location' => $current->rack_location,
                'firm_id' => $current->firm_id,
                'document_group' => $current->document_group,
                'version' => $next,
                'is_latest' => true,
                'version_note' => $request->input('version_note'),
                'shared_with_client' => (bool) $current->shared_with_client,
            ]);
        });

        activity()
            ->performedOn($newFile)
            ->causedBy(auth()->user())
            ->withProperties(['ip' => request()->ip(), 'case_ref' => $newFile->case_ref, 'version' => $newFile->version])
            ->log("Version {$newFile->version} of {$newFile->file_name} uploaded for case {$newFile->case_ref}");

        if ($newFile->shared_with_client) {
            $this->notifyClientsOfShared($newFile, 1);
        }

        return back()->with('success', "Version {$newFile->version} uploaded. Earlier versions are kept in the history.");
    }

    /**
     * Share a document (all its versions) with the client portal, or stop sharing it.
     */
    public function share(Request $request, $id)
    {
        $file = CaseFile::findOrFail($id);
        $shared = $request->boolean('shared_with_client');
        $wasShared = (bool) $file->shared_with_client;

        CaseFile::withoutGlobalScope(\App\Scopes\FirmScope::class)
            ->where('firm_id', $file->firm_id)
            ->where('document_group', $file->document_group)
            ->update(['shared_with_client' => $shared]);

        activity()
            ->performedOn($file)
            ->causedBy(auth()->user())
            ->withProperties(['ip' => request()->ip(), 'case_ref' => $file->case_ref, 'shared_with_client' => $shared])
            ->log(($shared ? 'Shared ' : 'Stopped sharing ')."{$file->file_name} with the client (case {$file->case_ref})");

        if ($shared && ! $wasShared) {
            $this->notifyClientsOfShared($file, 1);
        }

        return back()->with('success', $shared
            ? "{$file->file_name} is now visible to the client in the client portal."
            : "{$file->file_name} is no longer visible to the client.");
    }

    /**
     * Version history of a document (JSON for the history popup).
     */
    public function versions($id)
    {
        $file = CaseFile::findOrFail($id);
        $canDownload = auth()->user()->can('download-files');
        $timezone = optional(\App\Models\SystemSetting::getSystemSettings())->time_zone ?: 'Asia/Kuala_Lumpur';

        return response()->json([
            'versions' => $file->versions()->with('uploader:id,name')->get()->map(fn (CaseFile $v) => [
                'id' => $v->id,
                'version' => $v->version,
                'is_latest' => $v->is_latest,
                'file_name' => $v->file_name,
                'size' => $v->formatted_size,
                'note' => $v->version_note,
                'uploaded_by' => $v->uploader->name ?? null,
                'uploaded_at' => $v->created_at?->copy()->setTimezone($timezone)->format('d/m/Y H:i'),
                'download_url' => $canDownload ? route('file-management.download', $v->id) : null,
            ]),
        ]);
    }

    public function destroy($id)
    {
        $file = CaseFile::findOrFail($id);

        // Log file deletion before deleting
        activity()
            ->performedOn($file)
            ->causedBy(auth()->user())
            ->withProperties([
                'ip' => request()->ip(),
                'case_ref' => $file->case_ref,
                'file_name' => $file->file_name,
                'file_size' => $file->file_size,
                'status' => $file->status
            ])
            ->log("File {$file->file_name} deleted from case {$file->case_ref}");

        // Delete physical file
        $file->deleteStoredFile();

        // Delete database record
        $file->delete();

        // The Edit Case page deletes with fetch(): answer it with JSON, not a redirect.
        if (request()->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'File deleted successfully.']);
        }

        return back()->with('success', 'File deleted successfully.');
    }

    /**
     * Get available cases for dropdown (firm-specific)
     */
    public function getCases()
    {
        // Get cases from current firm only
        $cases = CaseFile::distinct()->pluck('case_ref')->filter()->values();
        return response()->json($cases);
    }

    /**
     * Get file statistics
     */
    public function getStats()
    {
        // Apply firm scope filtering for stats
        $user = auth()->user();

        if ($user->hasRole('Super Administrator')) {
            if (session('current_firm_id')) {
                $stats = [
                    'total_files' => CaseFile::forFirm(session('current_firm_id'))->count(),
                    'files_in' => CaseFile::forFirm(session('current_firm_id'))->where('status', 'IN')->count(),
                    'files_out' => CaseFile::forFirm(session('current_firm_id'))->where('status', 'OUT')->count(),
                    'overdue_files' => CaseFile::forFirm(session('current_firm_id'))
                        ->where('status', 'OUT')
                        ->where('expected_return', '<', now())
                        ->count(),
                ];
            } else {
                $stats = [
                    'total_files' => CaseFile::withoutFirmScope()->count(),
                    'files_in' => CaseFile::withoutFirmScope()->where('status', 'IN')->count(),
                    'files_out' => CaseFile::withoutFirmScope()->where('status', 'OUT')->count(),
                    'overdue_files' => CaseFile::withoutFirmScope()
                        ->where('status', 'OUT')
                        ->where('expected_return', '<', now())
                        ->count(),
                ];
            }
        } else {
            $stats = [
                'total_files' => CaseFile::count(),
                'files_in' => CaseFile::where('status', 'IN')->count(),
                'files_out' => CaseFile::where('status', 'OUT')->count(),
                'overdue_files' => CaseFile::where('status', 'OUT')
                    ->where('expected_return', '<', now())
                    ->count(),
            ];
        }

        return response()->json($stats);
    }
}
