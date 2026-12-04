<?php

namespace App\Actions\Cs;

use App\Models\CsWaChatLead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportWaLeadsSpreadsheetAction
{
    public function __construct(
        protected FormatWaLeadsTxtAction $txtFormatter
    ) {}

    public function download(Builder $baseQuery, string $format, string $startDate, string $endDate, ?string $scopeSlug = null): BinaryFileResponse
    {
        $normalizedFormat = strtolower($format);
        $tempDir = storage_path('app/private/tmp');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $safeScope = $scopeSlug ? preg_replace('/[^a-zA-Z0-9_.\-]+/', '-', trim($scopeSlug)) : '';
        $scopeSegment = ($safeScope !== '' && $safeScope !== '-') ? "_{$safeScope}" : '';

        if ($normalizedFormat === 'txt') {
            $filename = "rekap-id-chat-wa-cs{$scopeSegment}_{$startDate}_sd_{$endDate}.txt";
            $tempPath = $tempDir . '/wa-leads-' . Str::random(12) . '.txt';
            $handle = fopen($tempPath, 'wb');

            if ($handle !== false) {
                $seenLines = [];
                try {
                    (clone $baseQuery)
                        ->where('has_lead_code', true)
                        ->whereNotNull('lead_code')
                        ->where('lead_code', '!=', '')
                        ->select(['id', 'lead_code', 'customer_phone', 'cs_phone'])
                        ->reorder()
                        ->chunkById(500, function ($leads) use ($handle, &$seenLines): void {
                            $lines = [];
                            foreach ($leads as $lead) {
                                /** @var CsWaChatLead $lead */
                                $leadCode = trim((string) ($lead->lead_code ?? ''));
                                if ($leadCode === '' || $leadCode === '-') {
                                    continue;
                                }
                                $line = $this->txtFormatter->formatSingleLine(
                                    $leadCode,
                                    $lead->customer_phone,
                                    $lead->cs_phone
                                );
                                if (isset($seenLines[$line])) {
                                    continue;
                                }
                                $seenLines[$line] = true;
                                $lines[] = $line;
                            }
                            if (!empty($lines)) {
                                fwrite($handle, implode("\n", $lines) . "\n");
                            }
                        });
                } finally {
                    fclose($handle);
                }
            }

            return response()
                ->download($tempPath, $filename, [
                    'Content-Type' => 'text/plain; charset=UTF-8',
                ])
                ->deleteFileAfterSend(true);
        }

        $isCsv = $normalizedFormat === 'csv';
        $ext = $isCsv ? 'csv' : 'xlsx';
        $filename = "rekap-id-chat-wa-cs{$scopeSegment}_{$startDate}_sd_{$endDate}.{$ext}";
        $tempPath = $tempDir . '/wa-leads-' . Str::random(12) . ".{$ext}";

        $writer = $isCsv ? new CsvWriter() : new XlsxWriter();
        $writer->openToFile($tempPath);

        $writer->addRow(Row::fromValues([
            'Tanggal',
            'Tim',
            'Nama CS',
            'ID Chat (Atas)',
            'Status ID',
            'No HP ID / Customer',
            'Nama Kontak WA',
            'No HP CS (WA Business)',
            'Jam Pesan Pertama',
            'Cuplikan Chat Teratas',
            'Sumber Analisis',
        ]));

        $baseQuery
            ->with(['team:id,code,name', 'cs:id,name,cs_code'])
            ->reorder()
            ->chunkById(500, function ($leads) use ($writer): void {
                foreach ($leads as $lead) {
                    /** @var CsWaChatLead $lead */
                    $dateStr = $lead->export_date?->toDateString() ?? (string) $lead->export_date;
                    $writer->addRow(Row::fromValues([
                        $dateStr,
                        $lead->team?->name ?? '-',
                        $lead->cs?->name ?? '-',
                        $lead->lead_code ?? '-',
                        $lead->has_lead_code ? 'Ada ID' : 'Tanpa ID',
                        $lead->customer_phone ?? '-',
                        $lead->customer_name ?? '-',
                        $lead->cs_phone ?? '-',
                        $lead->first_message_time ?? '-',
                        $lead->top_snippet ?? '-',
                        $lead->extraction_source === 'ai' ? '9Router AI' : 'Parser Lokal',
                    ]));
                }
            });

        $writer->close();

        return response()
            ->download($tempPath, $filename, [
                'Content-Type' => $isCsv
                    ? 'text/csv; charset=UTF-8'
                    : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }
}
