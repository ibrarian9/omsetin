<?php

namespace App\Services;

use App\Models\Customer;
use Carbon\Carbon;

/**
 * Parses raw WhatsApp Business chat export (.txt) blocks to identify unsaved leads,
 * assign sequential Indonesian-dated contact codes (e.g. A1-10Des26), and build vCard 3.0 (.vcf).
 *
 * Mirrors the exact logic of the operational Python workflow while integrating live
 * Google Contacts phone/name lookups so duplicates and code collisions never happen.
 */
class WaUnsavedContactParserService
{
    /**
     * Indonesian 3-letter month abbreviations (index 1..12).
     *
     * @var array<int, string>
     */
    public const BULAN_ID = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    public const DEFAULT_NAME_TEMPLATE = '{PREFIX}{NO}-{D}{MMM}{YY}';

    /**
     * Curated flexible contact naming presets shown in UI and validated cleanly by the parser.
     *
     * @var array<int, array{key: string, label: string, template: string, example: string}>
     */
    public const NAME_TEMPLATE_PRESETS = [
        [
            'key' => 'indonesian_short',
            'label' => 'A1-12Des26 (Tanggal + Bulan Indonesia)',
            'template' => '{PREFIX}{NO}-{D}{MMM}{YY}',
            'example' => 'A1-12Des26',
        ],
        [
            'key' => 'slash_short',
            'label' => 'K1-15/12/26 (Garis Miring)',
            'template' => '{PREFIX}{NO}-{DD}/{MM}/{YY}',
            'example' => 'K1-15/12/26',
        ],
        [
            'key' => 'dash_short',
            'label' => 'K1-15-12-26 (Strip)',
            'template' => '{PREFIX}{NO}-{DD}-{MM}-{YY}',
            'example' => 'K1-15-12-26',
        ],
        [
            'key' => 'padded_slash',
            'label' => 'K01-15/12/26 (Nomor 2 Digit)',
            'template' => '{PREFIX}{NO2}-{DD}/{MM}/{YY}',
            'example' => 'K01-15/12/26',
        ],
        [
            'key' => 'slash_full_year',
            'label' => 'K1-15/12/2026 (Tahun 4 Digit)',
            'template' => '{PREFIX}{NO}-{DD}/{MM}/{YYYY}',
            'example' => 'K1-15/12/2026',
        ],
        [
            'key' => 'date_first_slash',
            'label' => '15/12/26-K1 (Tanggal di Depan)',
            'template' => '{DD}/{MM}/{YY}-{PREFIX}{NO}',
            'example' => '15/12/26-K1',
        ],
        [
            'key' => 'slash_with_id',
            'label' => 'K1-15/12/26 [ID] (Sertakan ID Chat)',
            'template' => '{PREFIX}{NO}-{DD}/{MM}/{YY} [{ID}]',
            'example' => 'K1-15/12/26 [8900]',
        ],
    ];

    public const MIN_LEAD_ID_DIGITS = 4;

    public const MAX_LEAD_ID_DIGITS = 12;

    public const LEAD_MARKER_REGEX = '/PROMO\s*\[|info harga dan promonya/i';

    public const ANY_PHONE_REGEX = '/(?<!\d)(?:\+[1-9](?:[\s\-.]?\d){7,14}|(?:00[1-9]|62|0)[\s\-.]?8(?:[\s\-.]?\d){7,13})(?!\d)/';

    /**
     * Common international calling prefixes (ordered longest-first for deterministic matching).
     *
     * @var array<string, array{code: string, name: string}>
     */
    protected const COUNTRY_PREFIXES = [
        '670' => ['code' => 'TL', 'name' => 'Timor-Leste'],
        '673' => ['code' => 'BN', 'name' => 'Brunei'],
        '852' => ['code' => 'HK', 'name' => 'Hong Kong'],
        '853' => ['code' => 'MO', 'name' => 'Makau'],
        '855' => ['code' => 'KH', 'name' => 'Kamboja'],
        '856' => ['code' => 'LA', 'name' => 'Laos'],
        '880' => ['code' => 'BD', 'name' => 'Bangladesh'],
        '886' => ['code' => 'TW', 'name' => 'Taiwan'],
        '966' => ['code' => 'SA', 'name' => 'Arab Saudi'],
        '971' => ['code' => 'AE', 'name' => 'UEA'],
        '974' => ['code' => 'QA', 'name' => 'Qatar'],
        '60' => ['code' => 'MY', 'name' => 'Malaysia'],
        '61' => ['code' => 'AU', 'name' => 'Australia'],
        '62' => ['code' => 'ID', 'name' => 'Indonesia'],
        '63' => ['code' => 'PH', 'name' => 'Filipina'],
        '64' => ['code' => 'NZ', 'name' => 'Selandia Baru'],
        '65' => ['code' => 'SG', 'name' => 'Singapura'],
        '66' => ['code' => 'TH', 'name' => 'Thailand'],
        '81' => ['code' => 'JP', 'name' => 'Jepang'],
        '82' => ['code' => 'KR', 'name' => 'Korea Selatan'],
        '84' => ['code' => 'VN', 'name' => 'Vietnam'],
        '86' => ['code' => 'CN', 'name' => 'Tiongkok'],
        '91' => ['code' => 'IN', 'name' => 'India'],
        '44' => ['code' => 'GB', 'name' => 'Inggris'],
        '31' => ['code' => 'NL', 'name' => 'Belanda'],
        '49' => ['code' => 'DE', 'name' => 'Jerman'],
        '33' => ['code' => 'FR', 'name' => 'Prancis'],
        '1' => ['code' => 'US', 'name' => 'AS / Kanada'],
    ];

    /**
     * Normalize Indonesian (08xxx / 628xxx) AND international (+65, +60, +670, +886, etc.)
     * phone numbers into canonical E.164 format with leading '+' (ITU-T E.164: 8..15 digits).
     */
    public function normalizePhone(?string $raw, bool $assumeInternational = false): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || $trimmed === '-') {
            return null;
        }

        $digits = Customer::normalizePhone($trimmed, $assumeInternational);
        if ($digits === '' || str_starts_with($digits, '0')) {
            return null;
        }

        $len = strlen($digits);
        // ITU-T E.164 max is 15 digits; minimum 8 digits covers all active global mobile numbers
        // (e.g. SG +65 8-digit = 10, BN +673 7-digit = 10, TL +670 7-8 digit = 10-11, MY +60 = 11-12)
        if ($len < 8 || $len > 15) {
            return null;
        }

        // Extra sanity guard for Indonesian mobile numbers to avoid partial fragments
        if (str_starts_with($digits, '628') && $len < 10) {
            return null;
        }

        return '+' . $digits;
    }

    /**
     * Identify country ISO code and Indonesian display name from an E.164 phone number.
     *
     * @return array{code: string, name: string}
     */
    public function detectCountry(string $e164Phone): array
    {
        $digits = ltrim($e164Phone, '+');

        foreach (self::COUNTRY_PREFIXES as $prefix => $meta) {
            if (str_starts_with($digits, (string) $prefix)) {
                return $meta;
            }
        }

        return ['code' => 'INTL', 'name' => 'Internasional'];
    }

    public function sanitizeNamePrefix(?string $raw): string
    {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', trim((string) $raw)) ?? '';

        return $clean !== '' ? substr($clean, 0, 12) : 'A';
    }

    public function sanitizeNameTemplate(?string $raw): string
    {
        $collapsed = preg_replace('/[\r\n\t]+/', ' ', trim((string) $raw)) ?? '';
        $clean = preg_replace('/[^A-Za-z0-9\s\-_\/.()\[\]#:|{}]/u', '', $collapsed) ?? '';
        $clean = trim(preg_replace('/\s{2,}/', ' ', $clean) ?? $clean);

        if ($clean === '') {
            return self::DEFAULT_NAME_TEMPLATE;
        }

        // Normalize recognized placeholder tokens to uppercase regardless of how user typed them
        $clean = preg_replace_callback(
            '/\{(prefix|no|no2|no3|dd|d|mmm|mm|m|yyyy|yy|id|wa)\}/i',
            static fn (array $m): string => '{' . strtoupper($m[1]) . '}',
            $clean
        ) ?? $clean;

        return substr($clean, 0, 80);
    }

    public function hasCounterToken(?string $template): bool
    {
        $sanitized = $this->sanitizeNameTemplate($template);

        return preg_match('/\{NO(?:2|3)?\}/', $sanitized) === 1;
    }

    public function formatDateId(string $ymdDate): string
    {
        $dt = Carbon::createFromFormat('Y-m-d', $ymdDate);
        $month = self::BULAN_ID[(int) $dt->month] ?? $dt->format('M');
        $yy = substr($dt->format('Y'), -2);

        return $dt->day . $month . $yy;
    }

    /**
     * Render a contact name from a flexible template (e.g. "K1-15/12/26" or "A1-12Des26").
     */
    public function formatContactName(
        string $template,
        string $prefix,
        int $num,
        string $ymdDate,
        ?string $detectedLeadId = null,
        ?string $waName = null
    ): string {
        $safeTemplate = $this->sanitizeNameTemplate($template);
        if (! $this->hasCounterToken($safeTemplate)) {
            $safeTemplate .= '-{NO}';
        }

        $safePrefix = $this->sanitizeNamePrefix($prefix);
        $dt = Carbon::createFromFormat('Y-m-d', $ymdDate);
        $monthId = self::BULAN_ID[(int) $dt->month] ?? $dt->format('M');

        $cleanId = trim((string) ($detectedLeadId ?? ''));
        $cleanWa = trim(preg_replace('/[\r\n\t]+/', ' ', (string) ($waName ?? '')) ?? '');
        $cleanWa = mb_substr($cleanWa, 0, 30);

        $rendered = strtr($safeTemplate, [
            '{PREFIX}' => $safePrefix,
            '{NO}' => (string) $num,
            '{NO2}' => str_pad((string) $num, 2, '0', STR_PAD_LEFT),
            '{NO3}' => str_pad((string) $num, 3, '0', STR_PAD_LEFT),
            '{D}' => (string) $dt->day,
            '{DD}' => $dt->format('d'),
            '{M}' => (string) $dt->month,
            '{MM}' => $dt->format('m'),
            '{MMM}' => $monthId,
            '{YY}' => $dt->format('y'),
            '{YYYY}' => $dt->format('Y'),
            '{ID}' => $cleanId,
            '{WA}' => $cleanWa,
        ]);

        // Clean empty wrappers when optional {ID} or {WA} token had no value
        if ($cleanId === '' || $cleanWa === '') {
            $rendered = preg_replace('/\[\s*\]|\(\s*\)/', '', $rendered) ?? $rendered;
            $rendered = trim(preg_replace('/\s{2,}/', ' ', $rendered) ?? $rendered);
            if (
                (str_contains($safeTemplate, '{ID}') && $cleanId === '')
                || (str_contains($safeTemplate, '{WA}') && $cleanWa === '')
            ) {
                $rendered = trim($rendered, " \t\n\r\0\x0B");
                $rendered = preg_replace('/\s*[\-_:|]\s*$/', '', $rendered) ?? $rendered;
            }
        } else {
            $rendered = trim(preg_replace('/\s{2,}/', ' ', $rendered) ?? $rendered);
        }

        return mb_substr($rendered !== '' ? $rendered : "{$safePrefix}{$num}", 0, 110);
    }

    /**
     * Build a regex that extracts the numeric counter for a specific YYYY-MM-DD date from existing contact names.
     */
    protected function buildTemplateCounterRegexForDate(string $template, string $prefix, string $ymdDate): ?string
    {
        $safeTemplate = $this->sanitizeNameTemplate($template);
        if (! $this->hasCounterToken($safeTemplate)) {
            return null;
        }

        $safePrefix = $this->sanitizeNamePrefix($prefix);
        $dt = Carbon::createFromFormat('Y-m-d', $ymdDate);
        $monthId = self::BULAN_ID[(int) $dt->month] ?? $dt->format('M');

        return $this->compileTemplateRegex($safeTemplate, $safePrefix, [
            '{D}' => preg_quote((string) $dt->day, '/'),
            '{DD}' => preg_quote($dt->format('d'), '/'),
            '{M}' => preg_quote((string) $dt->month, '/'),
            '{MM}' => preg_quote($dt->format('m'), '/'),
            '{MMM}' => preg_quote($monthId, '/'),
            '{YY}' => preg_quote($dt->format('y'), '/'),
            '{YYYY}' => preg_quote($dt->format('Y'), '/'),
        ], true);
    }

    /**
     * Build a generic regex matching any contact name following the chosen template across any date.
     */
    protected function buildGenericTemplateRegex(string $template, string $prefix): ?string
    {
        $safeTemplate = $this->sanitizeNameTemplate($template);
        if (! $this->hasCounterToken($safeTemplate)) {
            return null;
        }

        return $this->compileTemplateRegex($safeTemplate, $this->sanitizeNamePrefix($prefix), [
            '{D}' => '\d{1,2}',
            '{DD}' => '\d{2}',
            '{M}' => '\d{1,2}',
            '{MM}' => '\d{2}',
            '{MMM}' => '[A-Za-z]{3}',
            '{YY}' => '\d{2}',
            '{YYYY}' => '\d{4}',
        ], false);
    }

    /**
     * @param array<string, string> $dateTokenPatterns
     */
    protected function compileTemplateRegex(
        string $safeTemplate,
        string $safePrefix,
        array $dateTokenPatterns,
        bool $captureCounter
    ): string {
        // Handle optional bracketed {ID} / {WA} segments gracefully so names with or without them both match
        $normalized = preg_replace('/\s*\[\{(?:ID|WA)\}\]/', '{OPT_BRACKET}', $safeTemplate) ?? $safeTemplate;
        $normalized = preg_replace('/\s*\(\{(?:ID|WA)\}\)/', '{OPT_PAREN}', $normalized) ?? $normalized;

        $parts = preg_split('/(\{[A-Z0-9_]+\})/', $normalized, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $regex = '';
        $counterCaptured = false;

        foreach ($parts as $part) {
            if ($part === '{PREFIX}') {
                $regex .= preg_quote($safePrefix, '/');
            } elseif ($part === '{NO}' || $part === '{NO2}' || $part === '{NO3}') {
                if ($captureCounter && ! $counterCaptured) {
                    $regex .= '(\d+)';
                    $counterCaptured = true;
                } else {
                    $regex .= '\d+';
                }
            } elseif (isset($dateTokenPatterns[$part])) {
                $regex .= $dateTokenPatterns[$part];
            } elseif ($part === '{OPT_BRACKET}') {
                $regex .= '(?:\s*\[[^\]]*\])?';
            } elseif ($part === '{OPT_PAREN}') {
                $regex .= '(?:\s*\([^)]*\))?';
            } elseif ($part === '{ID}') {
                $regex .= '[A-Za-z0-9\-]*';
            } elseif ($part === '{WA}') {
                $regex .= '.*?';
            } else {
                $regex .= preg_quote($part, '/');
            }
        }

        return '/^' . $regex . '$/iu';
    }

    /**
     * Find the highest existing counter number already used on a specific date for the active template.
     *
     * @param array<int, string> $knownNames
     */
    protected function findMaxCounterForDate(array $knownNames, string $template, string $prefix, string $ymdDate): int
    {
        $regex = $this->buildTemplateCounterRegexForDate($template, $prefix, $ymdDate);
        if ($regex === null) {
            return 0;
        }

        $max = 0;
        foreach ($knownNames as $name) {
            $trimmed = trim($name);
            if ($trimmed === '' || $trimmed === '-') {
                continue;
            }
            if (preg_match($regex, $trimmed, $m) === 1 && isset($m[1])) {
                $num = (int) $m[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        return $max;
    }

    /**
     * Extract every normalized Indonesian phone number found in arbitrary text (e.g. VCF/CSV).
     *
     * @return array<int, string>
     */
    public function extractPhonesFromText(string $text): array
    {
        if ($text === '') {
            return [];
        }

        preg_match_all(self::ANY_PHONE_REGEX, $text, $matches);
        $found = [];

        foreach ($matches[0] ?? [] as $raw) {
            $normalized = $this->normalizePhone($raw);
            if ($normalized !== null) {
                $found[$normalized] = true;
            }
        }

        return array_keys($found);
    }

    /**
     * Parse raw WA export text and produce the ordered list of unsaved contacts ready to save.
     *
     * @param array{
     *   only_promo_leads?: bool,
     *   reset_per_day?: bool,
     *   start_counter?: int,
     *   name_prefix?: string,
     *   name_template?: string,
     *   cs_phone?: string|null,
     *   ignore_phones?: array<int, string>,
     *   existing_phones?: array<int, string>,
     *   existing_contact_names?: array<int, string>,
     * } $options
     * @return array{
     *   total_blocks: int,
     *   unique_phones: int,
     *   skipped_saved: int,
     *   skipped_non_promo: int,
     *   unsaved_count: int,
     *   cs_phone: string|null,
     *   items: array<int, array{
     *     assigned_name: string,
     *     phone: string,
     *     country_code: string,
     *     country_name: string,
     *     chat_date: string,
     *     date_label: string,
     *     first_time: string,
     *     original_wa_name: string,
     *     is_promo_lead: bool,
     *     detected_lead_id: string|null
     *   }>
     * }
     */
    public function parseRawChatText(string $rawText, array $options = []): array
    {
        $onlyPromoLeads = (bool) ($options['only_promo_leads'] ?? true);
        $resetPerDay = (bool) ($options['reset_per_day'] ?? true);
        $startCounter = max(1, (int) ($options['start_counter'] ?? 1));
        $prefix = $this->sanitizeNamePrefix($options['name_prefix'] ?? 'A');
        $template = $this->sanitizeNameTemplate($options['name_template'] ?? self::DEFAULT_NAME_TEMPLATE);
        if (! $this->hasCounterToken($template)) {
            $template = self::DEFAULT_NAME_TEMPLATE;
        }
        $quotedPrefix = preg_quote($prefix, '/');

        // Recognize previously saved CS contacts in the active template, classic A1-10Des26,
        // slash/dash numeric dates (K1-15/12/26, A1-15-12-26), or Buyer-* format.
        $activeTemplateSavedRegex = $this->buildGenericTemplateRegex($template, $prefix);
        $classicSavedFormatRegex = $prefix === 'A'
            ? '/^(?:A\d+-\d{1,2}(?:[A-Za-z]{3}\d{2}|[\/\-]\d{1,2}[\/\-]\d{2,4})|Buyer-.+)$/i'
            : "/^(?:(?:{$quotedPrefix}|A)\\d+-\\d{1,2}(?:[A-Za-z]{3}\\d{2}|[\\/\\-]\\d{1,2}[\\/\\-]\\d{2,4})|Buyer-.+)$/i";

        // Strip UTF-8 BOM if present
        $cleanText = preg_replace('/^\xEF\xBB\xBF/', '', $rawText) ?? $rawText;
        $blocks = preg_split('/^=== CHAT #\d+ ===\s*$/m', $cleanText) ?: [];
        $header = array_shift($blocks) ?? '';

        $ignoreSet = [];
        foreach ((array) ($options['ignore_phones'] ?? []) as $rawIgnore) {
            $norm = $this->normalizePhone((string) $rawIgnore);
            if ($norm !== null) {
                $ignoreSet[$norm] = true;
            }
        }

        $detectedCsPhone = null;
        if (preg_match('/^#\s*CS_PHONE:\s*([+\d][\d\s\-().]*)/m', $header, $csMatch)) {
            $detectedCsPhone = $this->normalizePhone($csMatch[1], true);
        }
        $explicitCsPhone = $this->normalizePhone(isset($options['cs_phone']) ? (string) $options['cs_phone'] : null, true);
        $effectiveCsPhone = $detectedCsPhone ?? $explicitCsPhone;
        if ($effectiveCsPhone !== null) {
            $ignoreSet[$effectiveCsPhone] = true;
        }
        if ($explicitCsPhone !== null) {
            $ignoreSet[$explicitCsPhone] = true;
        }

        $existingPhoneSet = [];
        foreach ((array) ($options['existing_phones'] ?? []) as $rawExisting) {
            $rawStr = trim((string) $rawExisting);
            $norm = $this->normalizePhone($rawStr, str_starts_with($rawStr, '+'));
            if ($norm !== null) {
                $existingPhoneSet[$norm] = true;
            }
        }
        $useExistingPhones = ! empty($existingPhoneSet);

        // Collect all known contact names (Google Contacts + local sync history + WA phonebook names)
        // so sequence numbering continues seamlessly without collision under ANY date/name template.
        $allKnownNames = [];
        foreach ((array) ($options['existing_contact_names'] ?? []) as $existingName) {
            $trimmed = trim((string) $existingName);
            if ($trimmed !== '' && $trimmed !== '-') {
                $allKnownNames[$trimmed] = true;
            }
        }

        $contacts = [];
        foreach ($blocks as $order => $block) {
            if (! preg_match('/^CHAT_DATE:\s*(\d{4}-\d{2}-\d{2})/m', $block, $dateM)) {
                continue;
            }
            if (! preg_match('/^CUSTOMER_PHONE:\s*([+\d][\d\s\-().]*)/m', $block, $phoneM)) {
                continue;
            }

            $chatDate = $dateM[1];
            $phone = $this->normalizePhone($phoneM[1], true);
            if ($phone === null || isset($ignoreSet[$phone])) {
                continue;
            }

            $contactName = '';
            if (preg_match('/^CONTACT_NAME:\s*(.*)$/m', $block, $nameM)) {
                $rawName = trim($nameM[1]);
                $contactName = ($rawName === '-') ? '' : $rawName;
            }

            $firstTime = '99:99';
            if (preg_match('/^\[(\d{2}:\d{2})\]/m', $block, $timeM)) {
                $firstTime = $timeM[1];
            }

            if ($contactName !== '') {
                $allKnownNames[$contactName] = true;
            }

            $hasCsCode = $contactName !== '' && (
                (bool) preg_match($classicSavedFormatRegex, $contactName)
                || ($activeTemplateSavedRegex !== null && (bool) preg_match($activeTemplateSavedRegex, $contactName))
            );
            $alreadySaved = $hasCsCode || ($useExistingPhones && isset($existingPhoneSet[$phone]));
            $leadDetection = $this->detectLeadFromBlock($block);
            $isPromoLead = $leadDetection['matched'];
            $detectedLeadId = $leadDetection['detected_id'];

            if (! isset($contacts[$phone])) {
                $contacts[$phone] = [
                    'chat_date' => $chatDate,
                    'first_time' => $firstTime,
                    'order' => $order,
                    'contact_name' => $contactName,
                    'already_saved' => $alreadySaved,
                    'is_promo_lead' => $isPromoLead,
                    'detected_lead_id' => $detectedLeadId,
                ];
            } else {
                $contacts[$phone]['already_saved'] = $contacts[$phone]['already_saved'] || $alreadySaved;
                $contacts[$phone]['is_promo_lead'] = $contacts[$phone]['is_promo_lead'] || $isPromoLead;
                if ($detectedLeadId !== null) {
                    $contacts[$phone]['detected_lead_id'] = $detectedLeadId;
                }
                if ($hasCsCode) {
                    $contacts[$phone]['contact_name'] = $contactName;
                } elseif ($contacts[$phone]['contact_name'] === '' && $contactName !== '') {
                    $contacts[$phone]['contact_name'] = $contactName;
                }

                $existingSort = [$contacts[$phone]['chat_date'], $contacts[$phone]['first_time'], $contacts[$phone]['order']];
                $candidateSort = [$chatDate, $firstTime, $order];
                if ($candidateSort < $existingSort) {
                    $contacts[$phone]['chat_date'] = $chatDate;
                    $contacts[$phone]['first_time'] = $firstTime;
                    $contacts[$phone]['order'] = $order;
                }
            }
        }

        $unsaved = [];
        $skippedSaved = 0;
        $skippedNonPromo = 0;

        foreach ($contacts as $phone => $info) {
            if ($info['already_saved']) {
                $skippedSaved++;
            } elseif ($onlyPromoLeads && ! $info['is_promo_lead']) {
                $skippedNonPromo++;
            } else {
                $unsaved[] = ['phone' => $phone, 'info' => $info];
            }
        }

        usort($unsaved, static function (array $a, array $b): int {
            return [$a['info']['chat_date'], $a['info']['first_time'], $a['info']['order']]
                <=> [$b['info']['chat_date'], $b['info']['first_time'], $b['info']['order']];
        });

        $knownNamesList = array_keys($allKnownNames);
        $dailyCounters = [];
        $globalCounter = $startCounter;
        $items = [];

        foreach ($unsaved as $entry) {
            $phone = $entry['phone'];
            $info = $entry['info'];
            $chatDate = $info['chat_date'];
            $tglStr = $this->formatDateId($chatDate);

            if ($resetPerDay) {
                if (! array_key_exists($chatDate, $dailyCounters)) {
                    $dailyCounters[$chatDate] = $this->findMaxCounterForDate($knownNamesList, $template, $prefix, $chatDate);
                }
                $num = $dailyCounters[$chatDate] + 1;
                $dailyCounters[$chatDate] = $num;
            } else {
                $num = $globalCounter;
                $globalCounter++;
            }

            $assignedName = $this->formatContactName(
                $template,
                $prefix,
                $num,
                $chatDate,
                $info['detected_lead_id'] ?? null,
                $info['contact_name'] !== '' ? $info['contact_name'] : null
            );
            $country = $this->detectCountry($phone);
            $items[] = [
                'assigned_name' => $assignedName,
                'phone' => $phone,
                'country_code' => $country['code'],
                'country_name' => $country['name'],
                'chat_date' => $chatDate,
                'date_label' => $tglStr,
                'first_time' => $info['first_time'] === '99:99' ? '-' : $info['first_time'],
                'original_wa_name' => $info['contact_name'],
                'is_promo_lead' => $info['is_promo_lead'],
                'detected_lead_id' => $info['detected_lead_id'] ?? null,
            ];
        }

        return [
            'total_blocks' => count($blocks),
            'unique_phones' => count($contacts),
            'skipped_saved' => $skippedSaved,
            'skipped_non_promo' => $skippedNonPromo,
            'unsaved_count' => count($items),
            'cs_phone' => $effectiveCsPhone,
            'items' => $items,
        ];
    }

    /**
     * Detect whether a chat block belongs to a lead by looking for a 4-12 digit lead ID
     * (including ID [0000], [8900], standalone 4-12 digit IDs even when "PROMO" is deleted)
     * or classic promo template markers inside the message body.
     *
     * @return array{matched: bool, detected_id: ?string}
     */
    public function detectLeadFromBlock(string $block): array
    {
        $lines = preg_split('/\R/u', $block) ?: [];
        $hasMessagesHeader = preg_match('/^MESSAGES\s*(?:\(TEXT ONLY\))?\s*:/im', $block) === 1;
        $inMessages = ! $hasMessagesHeader;
        $customerTexts = [];
        $allMessageTexts = [];

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (preg_match('/^MESSAGES\s*(?:\(TEXT ONLY\))?\s*:/i', $line)) {
                $inMessages = true;

                continue;
            }
            if (preg_match('/^(?:===|CHAT_DATE:|CUSTOMER_PHONE:|CONTACT_NAME:|CS_PHONE:)/i', $line)) {
                continue;
            }
            if (! $inMessages) {
                continue;
            }

            $isCsLine = false;
            $body = $line;
            if (preg_match('/^\[\d{1,2}[:.]\d{2}(?:[:.]\d{2})?(?:\s*(?:AM|PM))?\]\s*([^:]{1,40}):\s*(.*)$/iu', $line, $m)) {
                $sender = trim($m[1]);
                $body = trim($m[2]);
                $isCsLine = (bool) preg_match('/^(?:CS|Admin|Saya|Anda|You)$/iu', $sender);
            } elseif (preg_match('/^(?:\[)?\d{1,2}\/\d{1,2}\/\d{2,4},\s*\d{1,2}[:.]\d{2}(?:[:.]\d{2})?(?:\s*(?:AM|PM))?(?:\])?\s*(?:-\s*)?([^:]{1,60}):\s*(.*)$/iu', $line, $m)) {
                $sender = trim($m[1]);
                $body = trim($m[2]);
                $isCsLine = (bool) preg_match('/^(?:CS|Admin|Saya|Anda|You)$/iu', $sender);
            } elseif (preg_match('/^\[\d{1,2}[:.]\d{2}(?:[:.]\d{2})?\]\s*(.*)$/u', $line, $m)) {
                $body = trim($m[1]);
            }

            if ($body === '') {
                continue;
            }

            $allMessageTexts[] = $body;
            if (! $isCsLine) {
                $customerTexts[] = $body;
            }
        }

        $targets = ! empty($customerTexts) ? $customerTexts : $allMessageTexts;
        if (empty($targets)) {
            return ['matched' => false, 'detected_id' => null];
        }

        // 1. Explicit bracketed or labeled 4-12 digit numeric ID (e.g. "ID [0000]", "[8900]", "PROMO [123456789012]", "ID: 0000")
        foreach (array_reverse($targets) as $text) {
            $explicitPatterns = [
                '/\[\s*([0-9]{' . self::MIN_LEAD_ID_DIGITS . ',' . self::MAX_LEAD_ID_DIGITS . '})\s*\]/u',
                '/(?:^|[\s(])(?:ID|KODE|PROMO|REF|#)\s*[:#\-]?\s*\[?\s*([0-9]{' . self::MIN_LEAD_ID_DIGITS . ',' . self::MAX_LEAD_ID_DIGITS . '})\s*\]?(?=$|[\s\],.!?:;)])/iu',
            ];
            foreach ($explicitPatterns as $pattern) {
                if (preg_match_all($pattern, $text, $matches) && ! empty($matches[1])) {
                    foreach (array_reverse($matches[1]) as $candidate) {
                        if ($this->isValidNumericLeadId($candidate, true)) {
                            return ['matched' => true, 'detected_id' => $candidate];
                        }
                    }
                }
            }
        }

        // 2. Standalone 4-12 digit numeric ID after stripping phone numbers, prices, bank/resi/postal/NIK, dates, times, and units
        foreach (array_reverse($targets) as $text) {
            $cleaned = $this->stripNonIdNumbersFromMessage($text);
            if ($cleaned === '') {
                continue;
            }

            if (preg_match_all('/(?<!\d)([0-9]{' . self::MIN_LEAD_ID_DIGITS . ',' . self::MAX_LEAD_ID_DIGITS . '})(?!\d)/u', $cleaned, $matches) && ! empty($matches[1])) {
                foreach (array_reverse($matches[1]) as $candidate) {
                    if ($this->isValidNumericLeadId($candidate, false)) {
                        return ['matched' => true, 'detected_id' => $candidate];
                    }
                }
            }
        }

        // 3. Fallback: classic promo phrase even without numeric digits (e.g. "PROMO [EROJAN]" or "info harga dan promonya")
        $joined = implode("\n", $targets);
        if (preg_match(self::LEAD_MARKER_REGEX, $joined) === 1) {
            return ['matched' => true, 'detected_id' => null];
        }

        return ['matched' => false, 'detected_id' => null];
    }

    protected function isValidNumericLeadId(string $digits, bool $isExplicitBracketOrLabel): bool
    {
        $len = strlen($digits);
        if (! ctype_digit($digits) || $len < self::MIN_LEAD_ID_DIGITS || $len > self::MAX_LEAD_ID_DIGITS) {
            return false;
        }

        // Always reject phone-like prefixes (08..., 628...) even inside labels
        if (preg_match('/^(?:628|08)\d{6,}$/', $digits) === 1) {
            return false;
        }

        // Reject bare calendar years (2020..2039) unless explicitly written inside [2026] or ID: 2026
        if (! $isExplicitBracketOrLabel && preg_match('/^20[23]\d$/', $digits) === 1) {
            return false;
        }

        return true;
    }

    protected function stripNonIdNumbersFromMessage(string $text): string
    {
        // URLs & WhatsApp links
        $cleaned = preg_replace('#https?://\S+|\bwa\.me/[0-9]+#iu', ' ', $text) ?? $text;
        // Explicit international '+' or '00' phone numbers
        $cleaned = preg_replace('/(?<!\d)\+[1-9]\d{0,3}[\s.\-\/]*(?:\(?\d{1,5}\)?[\s.\-\/]*){1,5}\d{2,6}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/(?<!\d)00[1-9]\d{6,14}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        // Indonesian +62 / 08 mobile numbers
        $cleaned = preg_replace('/(?<!\d)(?:\+?62|0)[\s.\-\/]*8(?:[\s.\-\/]?\d){7,13}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        // Keyword-prefixed phone numbers
        $cleaned = preg_replace('/\b(?:nomor|no\.?\s*hp|no\.?\s*wa|no\.?\s*telp|hp|wa|whatsapp|telp|tlp|telepon|phone|mobile|hubungi|kontak)\b[\s:.\-]*(?:\+?\d[\d\s.\-]{6,15}\d)(?!\d)/iu', ' ', $cleaned) ?? $cleaned;
        // Spaced/hyphenated phone groups (>= 9 digits)
        $cleaned = preg_replace_callback('/(?<!\d)\d{1,4}(?:[\s.\-]+\d{2,5}){2,4}(?!\d)/u', static function (array $m): string {
            $digits = preg_replace('/[^0-9]/', '', $m[0]) ?? '';

            return (strlen($digits) >= 9 && strlen($digits) <= 16) ? ' ' : $m[0];
        }, $cleaned) ?? $cleaned;
        // Very long sequences (> 12 digits) are never 4-12 digit IDs
        $cleaned = preg_replace('/(?<!\d)\d{13,}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        // Prices, currency, bank accounts, resi, postal codes, NIK, dates, times, units
        $cleaned = preg_replace('/\b(?:Rp|IDR)\.?\s*[0-9.,]+|\b\d{1,3}(?:\.\d{3})+\b/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(?:harga|harganya|nominal|total|ongkir|dp|transfer|tf|bayar|diskon|cashback|senilai|sebesar|cod)\b[\s:.\-]*[0-9.,]+/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(?:kode\s*pos|postal|rt|rw|rekening|no\.?\s*rek(?:ening)?|norek|bank|bca|bri|bni|mandiri|bsi|cimb|danamon|permata|ovo|dana|gopay|shopeepay|qris|nik|ktp|npwp|no\.?\s*resi|resi|awb)\b(?:\s+(?:bca|bri|bni|mandiri|bsi|cimb|danamon|permata|jne|j&t|jnt|sicepat|anteraja|tiki|pos|ninja))?[\s:.\-]*[A-Z]{0,4}\d[A-Z0-9\-]{1,20}/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b\d{1,2}[\/\-.]\d{1,2}[\/\-.]\d{2,4}\b/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b\d{4}-\d{2}-\d{2}\b/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b[0-9.,]+\s*(?:rb|ribu|jt|juta|rupiah|gr|gram|kg|ml|liter|pcs|box|botol|sachet|kapsul|tablet|wib|wita|wit)\b/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(?:jam|pukul)\s*[0-9.:]{3,5}\b/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b\d{1,2}[:.]\d{2}\b/u', ' ', $cleaned) ?? $cleaned;

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * Render vCard 3.0 (.vcf) string identical to the Python script's export format.
     *
     * @param array<int, array{assigned_name: string, phone: string}> $items
     */
    public function buildVcfContent(array $items): string
    {
        $vcards = [];

        foreach ($items as $item) {
            $name = str_replace(["\r", "\n"], '', (string) $item['assigned_name']);
            $phone = str_replace(["\r", "\n"], '', (string) $item['phone']);
            $vcards[] = implode("\n", [
                'BEGIN:VCARD',
                'VERSION:3.0',
                "N:;{$name};;;",
                "FN:{$name}",
                "TEL;TYPE=CELL:{$phone}",
                'END:VCARD',
                '',
            ]);
        }

        return implode("\n", $vcards);
    }
}

