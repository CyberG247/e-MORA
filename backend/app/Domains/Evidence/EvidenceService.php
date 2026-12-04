<?php

namespace App\Domains\Evidence;

use App\Domains\Audit\AuditService;
use App\Domains\Audit\CorrelationContext;
use App\Models\ChainOfCustodyRecord;
use App\Models\EvidenceAccessLog;
use App\Models\EvidenceFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request as RequestFacade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EvidenceService
{
    public function __construct(
        private readonly MalwareScannerInterface $scanner,
        private readonly AuditService $audit,
        private readonly CorrelationContext $correlation
    ) {
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function ingest(User $actor, UploadedFile $file, array $meta): EvidenceFile
    {
        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages(['file' => ['Uploaded file could not be read.']]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $magicMime = (string) $finfo->file($realPath);
        $allowedMap = (array) config('emora.evidence.allowed_mime_extensions', []);

        if (! array_key_exists($magicMime, $allowedMap)) {
            throw ValidationException::withMessages([
                'file' => ["Unsupported or spoofed file content detected ({$magicMime})."],
            ]);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedMap[$magicMime], true)) {
            throw ValidationException::withMessages([
                'file' => ["File extension [.{$extension}] does not match verified content type [{$magicMime}]."],
            ]);
        }

        $sizeBytes = (int) $file->getSize();
        $maxBytes = (int) (config('emora.evidence.max_file_bytes')[$magicMime] ?? (25 * 1024 * 1024));
        if ($sizeBytes <= 0 || $sizeBytes > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => ['Evidence file size exceeds allowed limit or is empty.'],
            ]);
        }

        $quarantineDisk = (string) config('emora.evidence.quarantine_disk', 'evidence_quarantine');
        $originalsDisk = (string) config('emora.evidence.originals_disk', 'evidence_originals');
        $previewsDisk = (string) config('emora.evidence.previews_disk', 'evidence_previews');

        $publicId = (string) Str::uuid();
        $quarantinePath = "quarantine/{$publicId}.{$extension}";
        Storage::disk($quarantineDisk)->put($quarantinePath, file_get_contents($realPath));
        $quarantineAbsPath = Storage::disk($quarantineDisk)->path($quarantinePath);

        $scanResult = $this->scanner->scan($quarantineAbsPath);
        if (! $scanResult['clean']) {
            Storage::disk($quarantineDisk)->delete($quarantinePath);
            $this->audit->record('evidence.malware_rejected', $actor, null, null, [
                'filename' => $file->getClientOriginalName(),
                'engine' => $scanResult['engine'],
                'signature' => $scanResult['signature'],
            ]);

            throw ValidationException::withMessages([
                'file' => ['File rejected by malware scanner: '.($scanResult['signature'] ?? 'infected')],
            ]);
        }

        $sha256 = hash_file('sha256', $quarantineAbsPath);
        $originalPath = now()->format('Y/m')."/{$publicId}.{$extension}";
        Storage::disk($originalsDisk)->put($originalPath, Storage::disk($quarantineDisk)->get($quarantinePath));
        Storage::disk($quarantineDisk)->delete($quarantinePath);

        $previewPath = $this->generatePreviewIfImage($originalsDisk, $originalPath, $previewsDisk, $publicId, $magicMime);

        return DB::transaction(function () use (
            $actor,
            $file,
            $meta,
            $publicId,
            $magicMime,
            $sizeBytes,
            $sha256,
            $scanResult,
            $originalPath,
            $previewPath
        ): EvidenceFile {
            $now = now();
            $evidence = EvidenceFile::query()->create([
                'public_id' => $publicId,
                'client_uuid' => $meta['client_uuid'] ?? null,
                'uploader_user_id' => $actor->id,
                'state_id' => $meta['state_id'] ?? $actor->assigned_state_id,
                'lga_id' => $meta['lga_id'] ?? $actor->assigned_lga_id,
                'observation_id' => $meta['observation_id'] ?? null,
                'incident_id' => $meta['incident_id'] ?? null,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType() ?: $magicMime,
                'detected_magic_mime' => $magicMime,
                'size_bytes' => $sizeBytes,
                'sha256_hash' => $sha256,
                'hash_recorded_at' => $now,
                'quarantine_path' => null,
                'original_storage_path' => $originalPath,
                'preview_storage_path' => $previewPath,
                'scan_status' => 'clean',
                'scan_engine' => $scanResult['engine'],
                'scanned_at' => $now,
                'description' => $meta['description'] ?? null,
                'captured_at' => $meta['captured_at'] ?? null,
                'uploaded_at' => $now,
                'is_locked' => true,
            ]);

            $events = [
                ['ingested', $originalPath, 'Initial authenticated upload received.'],
                ['malware_scanned', $originalPath, "Clean scan via {$scanResult['engine']}."],
                ['promoted_immutable', $originalPath, 'Promoted to immutable originals storage; hash does not prove truthfulness.'],
            ];

            if ($previewPath !== null) {
                $events[] = ['preview_generated', $previewPath, 'Separate derivative preview created; original retained intact.'];
            }

            foreach ($events as [$event, $location, $notes]) {
                ChainOfCustodyRecord::query()->create([
                    'evidence_file_id' => $evidence->id,
                    'actor_user_id' => $actor->id,
                    'custody_event' => $event,
                    'sha256_at_event' => $sha256,
                    'storage_location' => $location,
                    'notes' => $notes,
                    'correlation_id' => $this->correlation->get(),
                    'created_at' => $now,
                ]);
            }

            $this->audit->record('evidence.ingested', $actor, $evidence, null, [
                'sha256_hash' => $sha256,
                'mime' => $magicMime,
                'size_bytes' => $sizeBytes,
            ]);

            return $evidence;
        });
    }

    /**
     * @return array{disk: string, path: string, filename: string, mime: string}
     */
    public function prepareOriginalDownload(EvidenceFile $evidence, User $actor, ?string $justification = null): array
    {
        $disk = (string) config('emora.evidence.originals_disk', 'evidence_originals');
        if (! Storage::disk($disk)->exists($evidence->original_storage_path)) {
            throw new RuntimeException('Original evidence file is missing from storage.');
        }

        $actualHash = hash('sha256', Storage::disk($disk)->get($evidence->original_storage_path));
        if (! hash_equals($evidence->sha256_hash, $actualHash)) {
            $this->audit->record('evidence.integrity_mismatch', $actor, $evidence, null, [
                'expected_sha256' => $evidence->sha256_hash,
                'actual_sha256' => $actualHash,
            ]);
            throw new RuntimeException('Evidence SHA-256 integrity verification failed.');
        }

        EvidenceAccessLog::query()->create([
            'evidence_file_id' => $evidence->id,
            'user_id' => $actor->id,
            'access_type' => 'download_original',
            'ip_address' => RequestFacade::ip(),
            'user_agent' => substr((string) RequestFacade::userAgent(), 0, 512) ?: null,
            'justification' => $justification,
            'correlation_id' => $this->correlation->get(),
            'created_at' => now(),
        ]);

        $this->audit->record('evidence.downloaded', $actor, $evidence, null, [
            'access_type' => 'download_original',
        ]);

        return [
            'disk' => $disk,
            'path' => $evidence->original_storage_path,
            'filename' => $evidence->original_filename,
            'mime' => $evidence->detected_magic_mime,
        ];
    }

    private function generatePreviewIfImage(
        string $originalsDisk,
        string $originalPath,
        string $previewsDisk,
        string $publicId,
        string $mime
    ): ?string {
        if (! in_array($mime, ['image/jpeg', 'image/png'], true) || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $bytes = Storage::disk($originalsDisk)->get($originalPath);
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $maxDim = 640;
        $scale = min($maxDim / max($width, 1), $maxDim / max($height, 1), 1.0);
        $newW = max((int) round($width * $scale), 1);
        $newH = max((int) round($height * $scale), 1);

        $thumb = imagescale($image, $newW, $newH);
        imagedestroy($image);

        if ($thumb === false) {
            return null;
        }

        ob_start();
        imagejpeg($thumb, null, 80);
        $previewBytes = ob_get_clean();
        imagedestroy($thumb);

        if ($previewBytes === false) {
            return null;
        }

        $previewPath = now()->format('Y/m')."/{$publicId}_preview.jpg";
        Storage::disk($previewsDisk)->put($previewPath, $previewBytes);

        return $previewPath;
    }
}
