<?php

namespace App\Domains\Reporting;

use App\Domains\Audit\AuditService;
use App\Models\AuditLog;
use App\Models\EvidenceFile;
use App\Models\Incident;
use App\Models\LocalGovernmentArea;
use App\Models\Observation;
use App\Models\ObserverProfile;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

class ReportExportService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function export(User $actor, string $type, string $format, array $filters = []): Response
    {
        if ($type === 'audit_activity') {
            if (! $actor->can('audit.export')) {
                throw new AuthorizationException('Audit export permission required.');
            }
        } elseif (! $actor->can('reports.export')) {
            throw new AuthorizationException('Report export permission required.');
        }

        $dataset = $this->buildDataset($actor, $type, $filters);
        $scopeLabel = $actor->assignedLga?->name
            ?? $actor->assignedState?->name
            ?? 'All Scoped States';

        $meta = [
            'system' => config('emora.full_name'),
            'organisation' => config('emora.organisation'),
            'report_title' => $dataset['title'],
            'report_type' => $type,
            'reporting_period' => trim(($filters['from'] ?? 'Inception').' to '.($filters['to'] ?? now()->toDateString())),
            'generated_at' => now()->utc()->format('Y-m-d H:i:s').' UTC',
            'generated_by' => $actor->email,
            'data_scope' => $scopeLabel,
            'classification' => 'INTERNAL — RESTRICTED (NON-OFFICIAL)',
            'disclaimer' => config('emora.disclaimer'),
        ];

        $this->audit->record('report.exported', $actor, null, null, [
            'type' => $type,
            'format' => $format,
            'row_count' => count($dataset['rows']),
        ]);

        $filenameBase = "emora_{$type}_".now()->format('Ymd_His');

        return match ($format) {
            'pdf' => $this->toPdf($meta, $dataset['headers'], $dataset['rows'], "{$filenameBase}.pdf"),
            'xlsx' => $this->toXlsx($meta, $dataset['headers'], $dataset['rows'], "{$filenameBase}.xlsx"),
            default => $this->toCsv($meta, $dataset['headers'], $dataset['rows'], "{$filenameBase}.csv"),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headers: list<string>, rows: list<list<string>>}
     */
    private function buildDataset(User $actor, string $type, array $filters): array
    {
        return match ($type) {
            'observer_deployment' => $this->observerDeployment($actor, $filters),
            'geographic_coverage' => $this->geographicCoverage($actor, $filters),
            'verification_evidence' => $this->verificationAndEvidence($actor, $filters),
            'audit_activity' => $this->auditActivity($filters),
            default => $this->incidentDistribution($actor, $filters),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headers: list<string>, rows: list<list<string>>}
     */
    private function observerDeployment(User $actor, array $filters): array
    {
        $rows = ObserverProfile::query()
            ->with(['user:id,name', 'lga:id,name', 'ward:id,name'])
            ->forUser($actor)
            ->when(! empty($filters['lga_id']), fn ($q) => $q->where('lga_id', (int) $filters['lga_id']))
            ->orderBy('observer_code')
            ->get()
            ->map(fn (ObserverProfile $o) => [
                $o->observer_code,
                $o->user?->name ?? 'N/A',
                $o->lga?->name ?? 'N/A',
                $o->ward?->name ?? 'Unassigned',
                $o->training_status,
                $o->operational_status,
            ])->all();

        return [
            'title' => 'Observer Deployment Roster (Non-Official Internal Record)',
            'headers' => ['Observer Code', 'Full Name', 'LGA', 'Ward', 'Training Status', 'Operational Status'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headers: list<string>, rows: list<list<string>>}
     */
    private function geographicCoverage(User $actor, array $filters): array
    {
        $lgas = LocalGovernmentArea::query()
            ->withCount('wards')
            ->when($actor->assigned_lga_id, fn ($q) => $q->where('id', $actor->assigned_lga_id))
            ->when(! empty($filters['lga_id']), fn ($q) => $q->where('id', (int) $filters['lga_id']))
            ->orderBy('name')
            ->get();

        $rows = $lgas->map(function (LocalGovernmentArea $lga) use ($actor): array {
            $obsCount = Observation::query()->forUser($actor)->where('lga_id', $lga->id)->count();
            $incCount = Incident::query()->forUser($actor)->where('lga_id', $lga->id)->count();

            return [
                $lga->code,
                $lga->name,
                (string) $lga->wards_count,
                (string) $obsCount,
                (string) $incCount,
                $lga->verification_status,
            ];
        })->all();

        return [
            'title' => 'Geographic Coverage Summary (Non-Official Internal Record)',
            'headers' => ['LGA Code', 'LGA Name', 'Wards', 'Observations', 'Incidents', 'Geo Source Status'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headers: list<string>, rows: list<list<string>>}
     */
    private function incidentDistribution(User $actor, array $filters): array
    {
        $rows = Incident::query()
            ->with(['category:id,name', 'lga:id,name', 'ward:id,name'])
            ->forUser($actor)
            ->when(! empty($filters['lga_id']), fn ($q) => $q->where('lga_id', (int) $filters['lga_id']))
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('original_reported_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('original_reported_at', '<=', $filters['to']))
            ->latest('id')
            ->limit(500)
            ->get()
            ->map(fn (Incident $i) => [
                $i->reference_code,
                $i->title,
                $i->category?->name ?? 'N/A',
                $i->lga?->name ?? 'N/A',
                $i->severity->value,
                $i->lifecycle_status->value,
                $i->verification_status->label(),
                $i->original_reported_at?->utc()->format('Y-m-d H:i') ?? '',
            ])->all();

        return [
            'title' => 'Incident Distribution & Verification Report (Non-Official)',
            'headers' => ['Reference', 'Title', 'Category', 'LGA', 'Severity', 'Lifecycle', 'Verification Status', 'Reported (UTC)'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headers: list<string>, rows: list<list<string>>}
     */
    private function verificationAndEvidence(User $actor, array $filters): array
    {
        $rows = EvidenceFile::query()
            ->with(['lga:id,name', 'uploader:id,name'])
            ->forUser($actor)
            ->when(! empty($filters['lga_id']), fn ($q) => $q->where('lga_id', (int) $filters['lga_id']))
            ->latest('id')
            ->limit(500)
            ->get()
            ->map(fn (EvidenceFile $e) => [
                $e->public_id,
                $e->original_filename,
                $e->detected_magic_mime,
                $e->lga?->name ?? 'N/A',
                $e->scan_status,
                $e->sha256_hash,
                $e->uploaded_at?->utc()->format('Y-m-d H:i') ?? '',
            ])->all();

        return [
            'title' => 'Evidence Submissions & SHA-256 Custody Register',
            'headers' => ['Public ID', 'Filename', 'Verified MIME', 'LGA', 'Scan Status', 'SHA-256 Hash', 'Uploaded (UTC)'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, headers: list<string>, rows: list<list<string>>}
     */
    private function auditActivity(array $filters): array
    {
        $rows = AuditLog::query()
            ->with('user:id,email')
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('created_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('created_at', '<=', $filters['to']))
            ->latest('id')
            ->limit(500)
            ->get()
            ->map(fn (AuditLog $a) => [
                (string) $a->id,
                $a->action,
                $a->user?->email ?? 'system',
                (string) $a->correlation_id,
                $a->entry_hash,
                $a->created_at?->utc()->format('Y-m-d H:i:s') ?? '',
            ])->all();

        return [
            'title' => 'Tamper-Evident Audit Ledger Extract',
            'headers' => ['ID', 'Action', 'Actor', 'Correlation ID', 'Entry Hash', 'Timestamp (UTC)'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, string>  $meta
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    private function toPdf(array $meta, array $headers, array $rows, string $filename): Response
    {
        $pdf = Pdf::loadView('reports.emora-report-pdf', [
            'meta' => $meta,
            'headers' => $headers,
            'rows' => $rows,
        ])->setPaper('a4', 'landscape');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @param  array<string, string>  $meta
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    private function toXlsx(array $meta, array $headers, array $rows, string $filename): Response
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'emora_xlsx_').'.xlsx';
        $writer = new Writer();
        $writer->openToFile($tempPath);

        $writer->addRow(Row::fromValues([$meta['system']]));
        $writer->addRow(Row::fromValues([$meta['report_title']]));
        $writer->addRow(Row::fromValues(['Reporting Period', $meta['reporting_period'], 'Generated At', $meta['generated_at']]));
        $writer->addRow(Row::fromValues(['Data Scope', $meta['data_scope'], 'Classification', $meta['classification']]));
        $writer->addRow(Row::fromValues(['Disclaimer', $meta['disclaimer']]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues($headers));

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();
        $content = file_get_contents($tempPath);
        @unlink($tempPath);

        return response($content ?: '', 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @param  array<string, string>  $meta
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows
     */
    private function toCsv(array $meta, array $headers, array $rows, string $filename): Response
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, [$meta['system']]);
        fputcsv($handle, [$meta['report_title']]);
        fputcsv($handle, ['Reporting Period', $meta['reporting_period'], 'Generated At', $meta['generated_at']]);
        fputcsv($handle, ['Data Scope', $meta['data_scope'], 'Classification', $meta['classification']]);
        fputcsv($handle, ['Disclaimer', $meta['disclaimer']]);
        fputcsv($handle, []);
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
