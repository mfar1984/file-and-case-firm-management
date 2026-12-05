<?php

namespace App\Models;

use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class CaseFile extends Model
{
    use HasFactory, LogsActivity, HasFirmScope;

    protected $fillable = [
        'case_ref',
        'file_name',
        'file_path',
        'category_id',
        'file_size',
        'mime_type',
        'description',
        'status',
        'taken_by',
        'purpose',
        'expected_return',
        'actual_return',
        'rack_location',
        'firm_id',
        'document_group',
        'version',
        'is_latest',
        'version_note',
        'uploaded_by',
        'workflow_step_id',
        'shared_with_client',
    ];

    protected $casts = [
        'expected_return' => 'date',
        'actual_return' => 'date',
        'version' => 'integer',
        'is_latest' => 'boolean',
        'shared_with_client' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new \App\Scopes\ClientPortalScope('case_ref'));
        // A portal client only sees the documents staff have shared with them.
        static::addGlobalScope('shared_with_client', function (\Illuminate\Database\Eloquent\Builder $query) {
            if (\App\Support\ClientPortal::restrictedCaseIds() !== null) {
                $query->where($query->qualifyColumn('shared_with_client'), true);
            }
        });
        // Each new file starts its own version group unless it is added as a new version.
        static::creating(function (CaseFile $file) {
            $file->document_group = $file->document_group ?: (string) \Illuminate\Support\Str::uuid();
            $file->version = $file->version ?: 1;
            $file->is_latest = $file->is_latest ?? true;
            $file->uploaded_by = $file->uploaded_by ?: auth()->id();
        });

        // Deleting the latest version makes the previous one current again.
        static::deleted(function (CaseFile $file) {
            if ($file->is_latest && $file->document_group) {
                $previous = static::withoutGlobalScope(\App\Scopes\FirmScope::class)
                    ->where('document_group', $file->document_group)
                    ->orderByDesc('version')
                    ->first();
                $previous?->forceFill(['is_latest' => true])->saveQuietly();
            }
        });
    }

    /** Only the current version of each document. */
    public function scopeLatestVersions($query)
    {
        return $query->where('is_latest', true);
    }

    /** All versions of this document, newest first. */
    public function versions()
    {
        return static::withoutGlobalScope(\App\Scopes\FirmScope::class)
            ->where('firm_id', $this->firm_id)
            ->where('document_group', $this->document_group)
            ->orderByDesc('version');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Get the formatted file size
     */
    public function getFormattedSizeAttribute()
    {
        $fileSize = $this->file_size;
        
        // If file_size is already formatted (e.g., "2.5 MB"), return as is
        if (is_string($fileSize) && preg_match('/^\d+(\.\d+)?\s*(B|KB|MB|GB)$/i', $fileSize)) {
            return $fileSize;
        }
        
        // If it's numeric, format it
        if (is_numeric($fileSize)) {
            $bytes = (float) $fileSize;
            $units = ['B', 'KB', 'MB', 'GB'];
            
            for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
                $bytes /= 1024;
            }
            
            return round($bytes, 1) . ' ' . $units[$i];
        }
        
        // Fallback
        return $fileSize ?? 'Unknown';
    }

    /**
     * Get the file size in bytes
     */
    public function getSizeInBytesAttribute()
    {
        $fileSize = $this->file_size;
        
        // If it's already numeric, return as is
        if (is_numeric($fileSize)) {
            return (int) $fileSize;
        }
        
        // If it's formatted string, convert to bytes
        if (is_string($fileSize) && preg_match('/^(\d+(?:\.\d+)?)\s*(B|KB|MB|GB)$/i', $fileSize, $matches)) {
            $size = (float) $matches[1];
            $unit = strtoupper($matches[2]);
            
            switch ($unit) {
                case 'B':
                    return (int) $size;
                case 'KB':
                    return (int) ($size * 1024);
                case 'MB':
                    return (int) ($size * 1024 * 1024);
                case 'GB':
                    return (int) ($size * 1024 * 1024 * 1024);
                default:
                    return 0;
            }
        }
        
        return 0;
    }

    /**
     * Get the file icon based on MIME type
     */
    public function getFileIconAttribute()
    {
        $mimeType = $this->mime_type;
        
        if (str_contains($mimeType, 'pdf')) {
            return 'picture_as_pdf';
        } elseif (str_contains($mimeType, 'word') || str_contains($mimeType, 'document')) {
            return 'description';
        } elseif (str_contains($mimeType, 'image')) {
            return 'image';
        } elseif (str_contains($mimeType, 'zip') || str_contains($mimeType, 'rar')) {
            return 'folder_zip';
        } else {
            return 'insert_drive_file';
        }
    }

    /**
     * Get the file icon color based on MIME type
     */
    public function getFileIconColorAttribute()
    {
        $mimeType = $this->mime_type;
        
        if (str_contains($mimeType, 'pdf')) {
            return 'text-red-500';
        } elseif (str_contains($mimeType, 'word') || str_contains($mimeType, 'document')) {
            return 'text-blue-500';
        } elseif (str_contains($mimeType, 'image')) {
            return 'text-green-500';
        } elseif (str_contains($mimeType, 'zip') || str_contains($mimeType, 'rar')) {
            return 'text-purple-500';
        } else {
            return 'text-gray-500';
        }
    }

    /**
     * Get the file type badge color
     */
    public function getFileTypeBadgeColorAttribute()
    {
        $typeColors = [
            'contract' => 'bg-blue-100 text-blue-800',
            'evidence' => 'bg-green-100 text-green-800',
            'correspondence' => 'bg-yellow-100 text-yellow-800',
            'court_document' => 'bg-purple-100 text-purple-800',
            'invoice' => 'bg-orange-100 text-orange-800',
            'other' => 'bg-gray-100 text-gray-800',
        ];
        
        return $typeColors[$this->file_type] ?? 'bg-gray-100 text-gray-800';
    }

    /**
     * Get the status badge color
     */
    public function getStatusBadgeColorAttribute()
    {
        return $this->status === 'IN' 
            ? 'bg-green-100 text-green-800' 
            : 'bg-red-100 text-red-800';
    }

    /**
     * Scope for filtering by case reference
     */
    public function scopeByCase($query, $caseRef)
    {
        return $query->where('case_ref', $caseRef);
    }

    /**
     * Scope for filtering by file type
     */
    public function scopeByType($query, $fileType)
    {
        return $query->where('category_id', $fileType);
    }

    /**
     * Scope for filtering by status
     */
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Check if file is overdue (OUT for more than expected return date)
     */
    public function getIsOverdueAttribute()
    {
        if ($this->status === 'OUT' && $this->expected_return) {
            return now()->isAfter($this->expected_return);
        }
        return false;
    }

    /**
     * Scope for ordering by file size
     */
    public function scopeOrderBySize($query, $direction = 'desc')
    {
        return $query->orderByRaw('
            CASE 
                WHEN file_size REGEXP "^[0-9]+$" THEN CAST(file_size AS UNSIGNED)
                WHEN file_size REGEXP "^[0-9]+(\.[0-9]+)?\\s*KB$" THEN CAST(SUBSTRING_INDEX(file_size, " ", 1) AS DECIMAL(10,2)) * 1024
                WHEN file_size REGEXP "^[0-9]+(\.[0-9]+)?\\s*MB$" THEN CAST(SUBSTRING_INDEX(file_size, " ", 1) AS DECIMAL(10,2)) * 1024 * 1024
                WHEN file_size REGEXP "^[0-9]+(\.[0-9]+)?\\s*GB$" THEN CAST(SUBSTRING_INDEX(file_size, " ", 1) AS DECIMAL(10,2)) * 1024 * 1024 * 1024
                ELSE 0
            END ' . $direction
        );
    }

    /**
     * Scope for filtering by file size range
     */
    public function scopeSizeBetween($query, $minSize, $maxSize)
    {
        return $query->whereRaw('
            CASE 
                WHEN file_size REGEXP "^[0-9]+$" THEN CAST(file_size AS UNSIGNED)
                WHEN file_size REGEXP "^[0-9]+(\.[0-9]+)?\\s*KB$" THEN CAST(SUBSTRING_INDEX(file_size, " ", 1) AS DECIMAL(10,2)) * 1024
                WHEN file_size REGEXP "^[0-9]+(\.[0-9]+)?\\s*MB$" THEN CAST(SUBSTRING_INDEX(file_size, " ", 1) AS DECIMAL(10,2)) * 1024 * 1024
                WHEN file_size REGEXP "^[0-9]+(\.[0-9]+)?\\s*GB$" THEN CAST(SUBSTRING_INDEX(file_size, " ", 1) AS DECIMAL(10,2)) * 1024 * 1024 * 1024
                ELSE 0
            END BETWEEN ? AND ?', [$minSize, $maxSize]
        );
    }

    public function fileType()
    {
        return $this->belongsTo(FileType::class, 'category_id');
    }

    /**
     * Get the firm that owns this case file
     */
    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }

    /**
     * Get the case associated with this file
     */
    public function case(): BelongsTo
    {
        return $this->belongsTo(CourtCase::class, 'case_ref', 'case_number');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['case_ref', 'file_name', 'status', 'category_id', 'file_size', 'firm_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /** Disk that holds uploaded case documents (not web-accessible). */
    public const DISK = 'case_files';

    public static function storage(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return \Illuminate\Support\Facades\Storage::disk(self::DISK);
    }

    /**
     * The disk that currently holds this file. Files uploaded before the move
     * to private storage stay on the public disk until
     * `php artisan case-files:make-private` has been run.
     */
    public function storageDisk(): ?\Illuminate\Contracts\Filesystem\Filesystem
    {
        if (empty($this->file_path)) {
            return null;
        }

        foreach ([self::DISK, 'public'] as $name) {
            $disk = \Illuminate\Support\Facades\Storage::disk($name);
            if ($disk->exists($this->file_path)) {
                return $disk;
            }
        }

        return null;
    }

    public function deleteStoredFile(): void
    {
        $this->storageDisk()?->delete($this->file_path);
    }
}
