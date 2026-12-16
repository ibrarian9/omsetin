<?php

namespace App\Services;

use Carbon\Carbon;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lightweight, zero-dependency, Octane-safe OpenXML (.xlsx) workbook reader.
 *
 * Uses PHP's built-in ZipArchive + SimpleXML with LIBXML_NONET and uncompressed-size
 * guards so production deployments require zero extra Composer packages.
 */
class XlsxWorkbookReader
{
    protected const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    protected const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Maximum uncompressed XML entry size (64 MB) to prevent zip-bomb memory exhaustion.
     */
    protected const MAX_XML_ENTRY_BYTES = 67_108_864;

    /**
     * Parse an .xlsx file into an ordered array of sheets with row/column associative maps.
     *
     * @return array<int, array{
     *   name: string,
     *   rows: array<int, array<string, string>>
     * }>
     */
    public function readWorkbook(string $filePath): array
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new RuntimeException('File Excel (.xlsx) tidak ditemukan atau tidak dapat dibaca.');
        }

        $zip = new ZipArchive();
        $opened = $zip->open($filePath);
        if ($opened !== true) {
            throw new RuntimeException('File bukan format Excel .xlsx yang valid (pastikan ekstensi .xlsx, bukan .xls lama).');
        }

        try {
            if ($zip->locateName('xl/workbook.xml') === false) {
                throw new RuntimeException('Struktur workbook Excel (.xlsx) tidak valid atau rusak.');
            }

            $sharedStrings = $this->readSharedStrings($zip);
            $relsMap = $this->readWorkbookRelationships($zip);
            $wbXml = $this->loadXmlEntry($zip, 'xl/workbook.xml');
            $wbXml->registerXPathNamespace('m', self::MAIN_NS);

            $sheets = [];
            $sheetNodes = $wbXml->xpath('//m:sheets/m:sheet') ?: [];

            foreach ($sheetNodes as $sheetNode) {
                $attrs = $sheetNode->attributes();
                $relAttrs = $sheetNode->attributes(self::REL_NS);
                $sheetName = trim((string) ($attrs['name'] ?? 'Sheet'));
                $relId = (string) ($relAttrs['id'] ?? '');

                if ($relId === '' || ! isset($relsMap[$relId])) {
                    continue;
                }

                $entryPath = $this->normalizeZipTargetPath($relsMap[$relId]);
                if ($zip->locateName($entryPath) === false) {
                    continue;
                }

                $sheets[] = [
                    'name' => $sheetName,
                    'rows' => $this->readWorksheetRows($zip, $entryPath, $sharedStrings),
                ];
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    /**
     * Convert an Excel date cell value (serial number like 46327 or formatted string) into YYYY-MM-DD.
     */
    public static function parseExcelDate(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $str = trim((string) $raw);
        if ($str === '' || $str === '-' || str_starts_with($str, '#')) {
            return null;
        }

        // 1. Excel serial date number (e.g. 46327 or 46327.0 => 2026-11-01; valid range ~1982..2090)
        if (is_numeric($str)) {
            $serial = (float) $str;
            if ($serial >= 30000 && $serial <= 70000) {
                return Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')
                    ->addDays((int) floor($serial))
                    ->toDateString();
            }

            return null;
        }

        // 2. ISO YYYY-MM-DD (optionally with timestamp)
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:\b|T)/', $str, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
        }

        // 3. Slash/dash DD/MM/YYYY or DD-MM-YY
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/', $str, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if ($y < 100) {
                $y += 2000;
            }
            if ($mo > 12 && $d <= 12) {
                [$d, $mo] = [$mo, $d];
            }
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }

        // 4. Indonesian / English month text (e.g. "15 Des 2026", "1 November 2026")
        $monthReplacements = [
            'januari' => 'Jan', 'februari' => 'Feb', 'maret' => 'Mar', 'april' => 'Apr',
            'mei' => 'May', 'juni' => 'Jun', 'juli' => 'Jul', 'agustus' => 'Aug', 'agu' => 'Aug',
            'september' => 'Sep', 'oktober' => 'Oct', 'okt' => 'Oct', 'november' => 'Nov',
            'desember' => 'Dec', 'des' => 'Dec',
        ];
        $normalized = str_ireplace(array_keys($monthReplacements), array_values($monthReplacements), $str);

        try {
            $parsed = Carbon::parse($normalized);
            if ($parsed->year >= 2000 && $parsed->year <= 2090) {
                return $parsed->toDateString();
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Parse numeric currency/decimal values safely from Excel raw/cached formula values.
     */
    public static function parseExcelNumber(mixed $raw): float
    {
        if ($raw === null) {
            return 0.0;
        }

        $str = trim((string) $raw);
        if ($str === '' || $str === '-' || str_starts_with($str, '#')) {
            return 0.0;
        }

        if (is_numeric($str)) {
            return (float) $str;
        }

        // Strip Rp / spaces; handle Indonesian thousand dots vs decimal comma
        $cleaned = preg_replace('/[^0-9,.\-]/', '', $str) ?? '';
        if ($cleaned === '' || $cleaned === '-') {
            return 0.0;
        }

        if (str_contains($cleaned, ',') && str_contains($cleaned, '.')) {
            if (strrpos($cleaned, ',') > strrpos($cleaned, '.')) {
                $cleaned = str_replace('.', '', $cleaned);
                $cleaned = str_replace(',', '.', $cleaned);
            } else {
                $cleaned = str_replace(',', '', $cleaned);
            }
        } elseif (preg_match('/^-?\d{1,3}(?:\.\d{3})+$/', $cleaned)) {
            $cleaned = str_replace('.', '', $cleaned);
        } elseif (str_contains($cleaned, ',')) {
            $cleaned = str_replace(',', '.', $cleaned);
        }

        return is_numeric($cleaned) ? (float) $cleaned : 0.0;
    }

    /**
     * Clean integer-like string identifiers (lead IDs, tracking numbers, ages) without trailing ".0".
     */
    public static function cleanIdentifierString(mixed $raw): string
    {
        $str = trim((string) ($raw ?? ''));
        if ($str === '' || $str === '-' || str_starts_with($str, '#')) {
            return '';
        }

        if (preg_match('/^(\d+)\.0+$/', $str, $m)) {
            return $m[1];
        }

        // Handle scientific notation for long numeric strings (e.g. 1.3722260136E+14)
        if (preg_match('/^\d+(?:\.\d+)?E\+\d+$/i', $str)) {
            return number_format((float) $str, 0, '', '');
        }

        return $str;
    }

    /**
     * @return array<int, string>
     */
    protected function readSharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $xml = $this->loadXmlEntry($zip, 'xl/sharedStrings.xml');
        $strings = [];

        foreach ($xml->children(self::MAIN_NS) as $si) {
            if ($si->getName() !== 'si') {
                continue;
            }
            $strings[] = $this->extractRichText($si);
        }

        return $strings;
    }

    /**
     * Extract text from <si> or <is> while ignoring East Asian phonetic <rPh> guide nodes.
     */
    protected function extractRichText(SimpleXMLElement $container): string
    {
        $children = $container->children(self::MAIN_NS);
        if (isset($children->t)) {
            return (string) $children->t;
        }

        $buffer = '';
        foreach ($children as $child) {
            if ($child->getName() === 'r') {
                $rChildren = $child->children(self::MAIN_NS);
                if (isset($rChildren->t)) {
                    $buffer .= (string) $rChildren->t;
                }
            }
        }

        return $buffer;
    }

    /**
     * @return array<string, string>
     */
    protected function readWorkbookRelationships(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/_rels/workbook.xml.rels') === false) {
            return [];
        }

        $xml = $this->loadXmlEntry($zip, 'xl/_rels/workbook.xml.rels');
        $map = [];

        foreach ($xml->children() as $rel) {
            $attrs = $rel->attributes();
            $id = (string) ($attrs['Id'] ?? '');
            $target = (string) ($attrs['Target'] ?? '');
            if ($id !== '' && $target !== '') {
                $map[$id] = $target;
            }
        }

        return $map;
    }

    protected function normalizeZipTargetPath(string $target): string
    {
        $clean = ltrim($target, '/');
        if (str_starts_with($clean, 'xl/')) {
            return $clean;
        }

        return 'xl/' . $clean;
    }

    /**
     * @param array<int, string> $sharedStrings
     * @return array<int, array<string, string>>
     */
    protected function readWorksheetRows(ZipArchive $zip, string $entryPath, array $sharedStrings): array
    {
        $xml = $this->loadXmlEntry($zip, $entryPath);
        $mainChildren = $xml->children(self::MAIN_NS);
        if (! isset($mainChildren->sheetData)) {
            return [];
        }

        $rows = [];
        $autoRowIdx = 0;

        foreach ($mainChildren->sheetData->children(self::MAIN_NS) as $rowNode) {
            if ($rowNode->getName() !== 'row') {
                continue;
            }

            $autoRowIdx++;
            $rowAttrs = $rowNode->attributes();
            $rowNumber = isset($rowAttrs['r']) ? (int) $rowAttrs['r'] : $autoRowIdx;
            $cells = [];
            $colCounter = 0;

            foreach ($rowNode->children(self::MAIN_NS) as $cellNode) {
                if ($cellNode->getName() !== 'c') {
                    continue;
                }

                $colCounter++;
                $cAttrs = $cellNode->attributes();
                $cellRef = (string) ($cAttrs['r'] ?? '');
                $colLetters = $cellRef !== ''
                    ? (preg_replace('/\d+/', '', strtoupper($cellRef)) ?: $this->columnIndexToLetters($colCounter))
                    : $this->columnIndexToLetters($colCounter);

                $type = (string) ($cAttrs['t'] ?? '');
                $cChildren = $cellNode->children(self::MAIN_NS);
                $val = '';

                if ($type === 's') {
                    if (isset($cChildren->v)) {
                        $idx = (int) ((string) $cChildren->v);
                        $val = $sharedStrings[$idx] ?? '';
                    }
                } elseif ($type === 'inlineStr') {
                    if (isset($cChildren->is)) {
                        $val = $this->extractRichText($cChildren->is);
                    }
                } elseif ($type === 'b') {
                    $val = isset($cChildren->v) && ((string) $cChildren->v === '1' || strtolower((string) $cChildren->v) === 'true')
                        ? '1'
                        : '0';
                } elseif ($type === 'e') {
                    // Formula error (#DIV/0!, #VALUE!, #N/A) -> treat as empty
                    $val = '';
                } else {
                    $rawV = isset($cChildren->v) ? trim((string) $cChildren->v) : '';
                    if ($rawV !== '' && ! str_starts_with($rawV, '#')) {
                        // Clean spurious trailing ".0" on exact integers stored as floats
                        if (preg_match('/^(-?\d+)\.0+$/', $rawV, $m)) {
                            $val = $m[1];
                        } else {
                            $val = $rawV;
                        }
                    }
                }

                if ($val !== '') {
                    $cells[$colLetters] = $val;
                }
            }

            if (! empty($cells)) {
                $rows[$rowNumber] = $cells;
            }
        }

        return $rows;
    }

    protected function loadXmlEntry(ZipArchive $zip, string $entryName): SimpleXMLElement
    {
        $stat = $zip->statName($entryName);
        if (is_array($stat) && isset($stat['size']) && (int) $stat['size'] > self::MAX_XML_ENTRY_BYTES) {
            throw new RuntimeException('Ukuran isi lembar Excel melebihi batas aman pemrosesan (maks 64 MB XML).');
        }

        $rawXml = $zip->getFromName($entryName);
        if (! is_string($rawXml) || $rawXml === '') {
            throw new RuntimeException("Gagal membaca komponen internal Excel ({$entryName}).");
        }

        $prevErrors = libxml_use_internal_errors(true);
        try {
            $element = simplexml_load_string($rawXml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
            if (! $element instanceof SimpleXMLElement) {
                throw new RuntimeException("Komponen XML Excel ({$entryName}) tidak dapat diparse.");
            }

            return $element;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
        }
    }

    protected function columnIndexToLetters(int $index): string
    {
        $letters = '';
        $n = max(1, $index);
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem) . $letters;
            $n = intdiv($n - 1, 26);
        }

        return $letters;
    }

    public static function columnLettersToIndex(string $letters): int
    {
        $clean = strtoupper(trim($letters));
        $len = strlen($clean);
        $num = 0;
        for ($i = 0; $i < $len; $i++) {
            $num = ($num * 26) + (ord($clean[$i]) - 64);
        }

        return $num;
    }

    public static function indexToColumnLetters(int $index): string
    {
        $letters = '';
        $n = max(1, $index);
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem) . $letters;
            $n = intdiv($n - 1, 26);
        }

        return $letters;
    }
}
