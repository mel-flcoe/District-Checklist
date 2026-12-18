<?php

namespace App\Services\Admin;

use App\Models\Role;
use App\Models\School;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Tasks\TaskDefinitionService;
use App\Support\HttpsUrl;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CsvImportService
{
    public const KIND_SCHOOLS = 'schools';

    public const KIND_USERS = 'users';

    public const KIND_TASKS = 'tasks';

    public const KIND_ASSIGNMENTS = 'assignments';

    public const MAX_ROWS = 2000;

    /**
     * Entra identifiers are never stored; users bind by email only.
     *
     * @var list<string>
     */
    private const FORBIDDEN_HEADERS = [
        'entra_object_id',
        'entra_oid',
        'object_id',
        'oid',
        'azure_object_id',
        'azure_ad_object_id',
        'entra_id',
    ];

    /**
     * Elevated District Admin is assigned in the Users UI only — never via CSV.
     *
     * @var list<string>
     */
    private const FORBIDDEN_DISTRICT_ADMIN_HEADERS = [
        'is_district_admin',
        'district_admin',
    ];

    public function __construct(
        private TaskDefinitionService $definitions,
    ) {}

    /**
     * @return list<string>
     */
    public function kinds(): array
    {
        return [self::KIND_SCHOOLS, self::KIND_USERS, self::KIND_TASKS, self::KIND_ASSIGNMENTS];
    }

    /**
     * @return array<string, array{label: string, required: list<string>, optional: list<string>, example: string, note: string}>
     */
    public function catalog(): array
    {
        return [
            self::KIND_SCHOOLS => [
                'label' => 'Schools',
                'required' => ['name'],
                'optional' => ['code', 'is_active', 'sort_order'],
                'example' => 'Harbor High,HH,1,10',
                'note' => 'Existing schools are matched by code when a code is present, otherwise by exact name.',
            ],
            self::KIND_USERS => [
                'label' => 'Users',
                'required' => ['first_name', 'last_name', 'email'],
                'optional' => ['display_name', 'title', 'is_disabled', 'is_district_manager', 'is_district_view'],
                'example' => 'Pat,Lee,pat.lee@example.com,Pat Lee,Principal,0,0,0',
                'note' => 'Users are matched by email. Do not include Entra object IDs. District Manager and District View are app-managed flags and cannot both be set. Elevated District Admin (is_district_admin) is not importable — assign it in Users. Title is optional; omit the title column to leave existing titles unchanged.',
            ],
            self::KIND_TASKS => [
                'label' => 'District tasks',
                'required' => [
                    'title',
                    'target_role',
                    'completion_mode',
                    'school_target_mode',
                    'anchor_due_date',
                    'recurrence',
                ],
                'optional' => [
                    'description',
                    'weblink1_name',
                    'weblink1_url',
                    'weblink2_name',
                    'weblink2_url',
                    'school_codes',
                    'recurrence_end_date',
                    'horizon_months',
                    'is_active',
                ],
                'example' => 'Fire drill,Principal,school,selected_schools,2026-04-15,none,<p>Prep exits</p>,Safety form,https://example.com/form,,,HH,,12,1',
                'note' => 'Each row creates a district-origin task and materializes instances. Target role is matched by role name. School codes are semicolon-separated. Description may include HTML (sanitized on save). Weblink URLs must be https:// only; empty weblink cells leave that slot unused. Omitting horizon_months defaults to 12.',
            ],
            self::KIND_ASSIGNMENTS => [
                'label' => 'Role assignments',
                'required' => ['email', 'role'],
                'optional' => ['school_code', 'is_active'],
                'example' => 'pat.lee@example.com,Principal,HH,1',
                'note' => 'Users are matched by email. Role is matched by role name. School-scoped roles need school_code; district-scoped roles must leave school_code empty. Do not include Entra object IDs.',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function headersFor(string $kind): array
    {
        $spec = $this->spec($kind);

        return array_values(array_merge($spec['required'], $spec['optional']));
    }

    public function templateCsv(string $kind): string
    {
        $spec = $this->spec($kind);
        $headers = $this->headersFor($kind);
        $example = str_getcsv($spec['example']);

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Unable to build CSV template.');
        }

        fputcsv($stream, $headers);
        fputcsv($stream, array_pad($example, count($headers), ''));
        rewind($stream);
        $csv = stream_get_contents($stream) ?: '';
        fclose($stream);

        return $csv;
    }

    /**
     * Export district-origin task definitions whose anchor due date is in range (inclusive).
     * Columns match the district tasks import template for round-trip.
     */
    public function exportTasksByAnchorDueDate(string $from, string $to): string
    {
        $headers = $this->headersFor(self::KIND_TASKS);
        $definitions = TaskDefinition::query()
            ->with(['targetRole', 'schools'])
            ->where('origin', 'district')
            ->whereDate('anchor_due_date', '>=', $from)
            ->whereDate('anchor_due_date', '<=', $to)
            ->orderBy('anchor_due_date')
            ->orderBy('id')
            ->get();

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Unable to build CSV export.');
        }

        fputcsv($stream, $headers);

        foreach ($definitions as $definition) {
            $schoolCodes = $definition->school_target_mode === 'selected_schools'
                ? $definition->schools
                    ->pluck('code')
                    ->filter(fn ($code) => filled($code))
                    ->implode(';')
                : '';

            fputcsv($stream, [
                $definition->title,
                $definition->targetRole?->name ?? '',
                $definition->completion_mode,
                $definition->school_target_mode,
                optional($definition->anchor_due_date)->toDateString() ?? '',
                $definition->recurrence,
                $definition->description ?? '',
                $definition->weblink1_name ?? '',
                $definition->weblink1_url ?? '',
                $definition->weblink2_name ?? '',
                $definition->weblink2_url ?? '',
                $schoolCodes,
                optional($definition->recurrence_end_date)->toDateString() ?? '',
                (string) $definition->horizon_months,
                $definition->is_active ? '1' : '0',
            ]);
        }

        rewind($stream);
        $csv = stream_get_contents($stream) ?: '';
        fclose($stream);

        return $csv;
    }

    /**
     * @return array{
     *     kind: string,
     *     created: int,
     *     updated: int,
     *     skipped: int,
     *     errors: list<array{row: int, message: string}>
     * }
     */
    public function import(string $kind, UploadedFile $file, User $actor): array
    {
        $parsed = $this->parse($kind, $file);

        if ($parsed['file_error'] !== null) {
            throw ValidationException::withMessages([
                'csv_file' => $parsed['file_error'],
            ]);
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $seenKeys = [];

        foreach ($parsed['rows'] as $row) {
            try {
                $outcome = match ($kind) {
                    self::KIND_SCHOOLS => $this->importSchool($row['values'], $row['headers'], $seenKeys),
                    self::KIND_USERS => $this->importUser($row['values'], $row['headers'], $seenKeys),
                    self::KIND_TASKS => $this->importTask($row['values'], $row['headers'], $actor),
                    self::KIND_ASSIGNMENTS => $this->importAssignment($row['values'], $row['headers'], $seenKeys),
                    default => throw new RuntimeException('Unknown import kind.'),
                };
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->implode(' ');
                $errors[] = [
                    'row' => $row['number'],
                    'message' => $message !== '' ? $message : 'Row is invalid.',
                ];
                $skipped++;

                continue;
            }

            if ($outcome === 'created') {
                $created++;
            } else {
                $updated++;
            }
        }

        return [
            'kind' => $kind,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * @return array{label: string, required: list<string>, optional: list<string>, example: string, note: string}
     */
    private function spec(string $kind): array
    {
        $catalog = $this->catalog();
        if (! isset($catalog[$kind])) {
            throw ValidationException::withMessages([
                'kind' => 'Import type must be schools, users, tasks, or assignments.',
            ]);
        }

        return $catalog[$kind];
    }

    /**
     * @return array{
     *     file_error: ?string,
     *     rows: list<array{number: int, headers: list<string>, values: array<string, string>}>
     * }
     */
    private function parse(string $kind, UploadedFile $file): array
    {
        $this->spec($kind);

        $path = $file->getRealPath();
        if ($path === false || ! is_readable($path)) {
            return ['file_error' => 'The CSV file could not be read.', 'rows' => []];
        }

        $contents = file_get_contents($path);
        if ($contents === false || trim($contents) === '') {
            return ['file_error' => 'The CSV file is empty.', 'rows' => []];
        }

        if (! mb_check_encoding($contents, 'UTF-8')) {
            return ['file_error' => 'The CSV file must be UTF-8.', 'rows' => []];
        }

        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return ['file_error' => 'The CSV file could not be read.', 'rows' => []];
        }

        fwrite($handle, $contents);
        rewind($handle);

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);

            return ['file_error' => 'The CSV file is empty.', 'rows' => []];
        }

        $delimiter = $this->detectDelimiter($firstLine);
        rewind($handle);

        $rawHeaders = fgetcsv($handle, 0, $delimiter, '"', '');
        if ($rawHeaders === false || $rawHeaders === [null]) {
            fclose($handle);

            return ['file_error' => 'The CSV file is missing a header row.', 'rows' => []];
        }

        $headers = [];
        foreach ($rawHeaders as $header) {
            $normalized = $this->normalizeHeader((string) $header);
            if ($normalized === '') {
                continue;
            }
            if (in_array($normalized, self::FORBIDDEN_HEADERS, true)) {
                fclose($handle);

                return [
                    'file_error' => 'CSV files must not include Entra object IDs. Users are matched by email.',
                    'rows' => [],
                ];
            }
            if (in_array($normalized, self::FORBIDDEN_DISTRICT_ADMIN_HEADERS, true)) {
                fclose($handle);

                return [
                    'file_error' => 'CSV files must not include is_district_admin. Elevated District Admin is assigned in Users only.',
                    'rows' => [],
                ];
            }
            $headers[] = $normalized;
        }

        $missing = array_values(array_diff($this->spec($kind)['required'], $headers));
        if ($missing !== []) {
            fclose($handle);

            return [
                'file_error' => 'Missing required column(s): '.implode(', ', $missing).'.',
                'rows' => [],
            ];
        }

        $rows = [];
        $lineNumber = 1;
        $dataCount = 0;

        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $lineNumber++;

            if ($this->isBlankRow($cells)) {
                continue;
            }

            $dataCount++;
            if ($dataCount > self::MAX_ROWS) {
                fclose($handle);

                return [
                    'file_error' => 'CSV files may contain at most '.self::MAX_ROWS.' data rows.',
                    'rows' => [],
                ];
            }

            $values = [];
            foreach ($headers as $index => $header) {
                $values[$header] = isset($cells[$index]) ? trim((string) $cells[$index]) : '';
            }

            $rows[] = [
                'number' => $lineNumber,
                'headers' => $headers,
                'values' => $values,
            ];
        }

        fclose($handle);

        if ($rows === []) {
            return ['file_error' => 'The CSV file has no data rows.', 'rows' => []];
        }

        return ['file_error' => null, 'rows' => $rows];
    }

    private function detectDelimiter(string $headerLine): string
    {
        $comma = substr_count($headerLine, ',');
        $semicolon = substr_count($headerLine, ';');

        return $semicolon > $comma ? ';' : ',';
    }

    private function normalizeHeader(string $header): string
    {
        $normalized = strtolower(trim($header));
        $normalized = str_replace([' ', '-'], '_', $normalized);

        return $normalized;
    }

    /**
     * @param  list<string|null>  $cells
     */
    private function isBlankRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<string>  $headers
     * @param  array<string, true>  $seenKeys
     * @return 'created'|'updated'
     */
    private function importSchool(array $values, array $headers, array &$seenKeys): string
    {
        $payload = [
            'name' => $values['name'] ?? '',
            'code' => ($values['code'] ?? '') !== '' ? $values['code'] : null,
            'sort_order' => ($values['sort_order'] ?? '') !== '' ? $values['sort_order'] : null,
        ];

        $validator = Validator::make($payload, [
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:20'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $isActive = true;
        if (in_array('is_active', $headers, true)) {
            $isActive = ($values['is_active'] ?? '') === ''
                ? true
                : $this->parseBoolean($values['is_active'], 'is_active');
        }

        $sortOrder = $payload['sort_order'] !== null ? (int) $payload['sort_order'] : null;
        $code = $payload['code'];
        $name = $payload['name'];

        $key = $code !== null ? 'code:'.mb_strtolower($code) : 'name:'.mb_strtolower($name);
        if (isset($seenKeys[$key])) {
            throw ValidationException::withMessages([
                'name' => 'Duplicate school in this file.',
            ]);
        }
        $seenKeys[$key] = true;

        $existing = $this->findSchool($code, $name);

        if ($existing) {
            $existing->fill([
                'name' => $name,
                'code' => $code ?? $existing->code,
                'is_active' => in_array('is_active', $headers, true) ? $isActive : $existing->is_active,
                'sort_order' => in_array('sort_order', $headers, true) ? $sortOrder : $existing->sort_order,
            ])->save();

            return 'updated';
        }

        School::query()->create([
            'name' => $name,
            'code' => $code,
            'is_active' => $isActive,
            'sort_order' => $sortOrder,
        ]);

        return 'created';
    }

    private function findSchool(?string $code, string $name): ?School
    {
        if ($code !== null) {
            $matches = School::query()->where('code', $code)->orderBy('id')->get();
            if ($matches->count() > 1) {
                throw ValidationException::withMessages([
                    'code' => "Multiple schools already use code {$code}.",
                ]);
            }

            return $matches->first();
        }

        $matches = School::query()->where('name', $name)->orderBy('id')->get();
        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                'name' => "Multiple schools already use name {$name}.",
            ]);
        }

        return $matches->first();
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<string>  $headers
     * @param  array<string, true>  $seenKeys
     * @return 'created'|'updated'
     */
    private function importUser(array $values, array $headers, array &$seenKeys): string
    {
        $email = strtolower(trim($values['email'] ?? ''));
        $first = $values['first_name'] ?? '';
        $last = $values['last_name'] ?? '';
        $display = trim($values['display_name'] ?? '');
        if ($display === '') {
            $display = trim("{$first} {$last}");
        }

        $title = trim($values['title'] ?? '');

        $validator = Validator::make([
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'display_name' => $display,
            'title' => $title !== '' ? $title : null,
        ], [
            'first_name' => ['required', 'string', 'max:50'],
            'last_name' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:255'],
            'display_name' => ['required', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:128'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        if (isset($seenKeys[$email])) {
            throw ValidationException::withMessages([
                'email' => 'Duplicate email in this file.',
            ]);
        }
        $seenKeys[$email] = true;

        $isDisabled = false;
        if (in_array('is_disabled', $headers, true)) {
            $isDisabled = ($values['is_disabled'] ?? '') === ''
                ? false
                : $this->parseBoolean($values['is_disabled'], 'is_disabled');
        }

        $isDistrictManager = false;
        if (in_array('is_district_manager', $headers, true)) {
            $isDistrictManager = ($values['is_district_manager'] ?? '') === ''
                ? false
                : $this->parseBoolean($values['is_district_manager'], 'is_district_manager');
        }

        $isDistrictView = false;
        if (in_array('is_district_view', $headers, true)) {
            $isDistrictView = ($values['is_district_view'] ?? '') === ''
                ? false
                : $this->parseBoolean($values['is_district_view'], 'is_district_view');
        }

        $existing = User::query()->where('email', $email)->first();

        $resolvedManager = in_array('is_district_manager', $headers, true)
            ? $isDistrictManager
            : ($existing?->is_district_manager ?? false);
        $resolvedView = in_array('is_district_view', $headers, true)
            ? $isDistrictView
            : ($existing?->is_district_view ?? false);
        $resolvedElevatedAdmin = $existing?->is_district_admin ?? false;

        if (($resolvedManager || $resolvedElevatedAdmin) && $resolvedView) {
            if (in_array('is_district_manager', $headers, true) && $isDistrictManager && ! in_array('is_district_view', $headers, true)) {
                $resolvedView = false;
            } elseif (in_array('is_district_view', $headers, true) && $isDistrictView && ! in_array('is_district_manager', $headers, true)) {
                $resolvedManager = false;
            } else {
                throw ValidationException::withMessages([
                    'is_district_view' => 'A user cannot have District View together with District Manager or District Admin.',
                ]);
            }
        }

        $data = [
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'display_name' => $display,
            'is_disabled' => in_array('is_disabled', $headers, true) ? $isDisabled : ($existing?->is_disabled ?? false),
            'is_district_manager' => $resolvedManager,
            'is_district_view' => $resolvedView,
        ];

        if (in_array('title', $headers, true)) {
            $data['title'] = $title !== '' ? $title : null;
        } elseif (! $existing) {
            $data['title'] = null;
        }

        if ($existing) {
            $existing->fill($data)->save();

            return 'updated';
        }

        User::query()->create($data);

        return 'created';
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<string>  $headers
     * @return 'created'
     */
    private function importTask(array $values, array $headers, User $actor): string
    {
        $horizon = ($values['horizon_months'] ?? '') !== '' ? $values['horizon_months'] : '12';
        $recurrence = $values['recurrence'] ?? '';
        $recurrenceEnd = ($values['recurrence_end_date'] ?? '') !== '' ? $values['recurrence_end_date'] : null;
        if ($recurrence === 'none') {
            $recurrenceEnd = null;
        }

        $weblink1Name = ($values['weblink1_name'] ?? '') !== '' ? $values['weblink1_name'] : null;
        $weblink1Url = ($values['weblink1_url'] ?? '') !== '' ? $values['weblink1_url'] : null;
        $weblink2Name = ($values['weblink2_name'] ?? '') !== '' ? $values['weblink2_name'] : null;
        $weblink2Url = ($values['weblink2_url'] ?? '') !== '' ? $values['weblink2_url'] : null;

        $validator = Validator::make([
            'title' => $values['title'] ?? '',
            'description' => ($values['description'] ?? '') !== '' ? $values['description'] : null,
            'weblink1_name' => $weblink1Name,
            'weblink1_url' => $weblink1Url,
            'weblink2_name' => $weblink2Name,
            'weblink2_url' => $weblink2Url,
            'target_role' => $values['target_role'] ?? '',
            'completion_mode' => $values['completion_mode'] ?? '',
            'school_target_mode' => $values['school_target_mode'] ?? '',
            'anchor_due_date' => $values['anchor_due_date'] ?? '',
            'recurrence' => $values['recurrence'] ?? '',
            'recurrence_end_date' => $recurrenceEnd,
            'horizon_months' => $horizon,
        ], [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:20000'],
            'weblink1_name' => ['nullable', 'string', 'max:200'],
            'weblink1_url' => ['nullable', 'string', 'max:2000', new HttpsUrl],
            'weblink2_name' => ['nullable', 'string', 'max:200'],
            'weblink2_url' => ['nullable', 'string', 'max:2000', new HttpsUrl],
            'target_role' => ['required', 'string', 'max:100'],
            'completion_mode' => ['required', 'in:school,individual'],
            'school_target_mode' => ['required', 'in:all_schools,selected_schools'],
            'anchor_due_date' => ['required', 'date'],
            'recurrence' => ['required', 'in:none,monthly,yearly'],
            'recurrence_end_date' => ['nullable', 'date'],
            'horizon_months' => ['required', 'integer', 'min:1', 'max:60'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $role = $this->findRoleByName($values['target_role']);
        $schoolIds = $this->resolveSchoolIds(
            $values['school_target_mode'],
            $values['school_codes'] ?? '',
        );

        $isActive = true;
        if (in_array('is_active', $headers, true)) {
            $isActive = ($values['is_active'] ?? '') === ''
                ? true
                : $this->parseBoolean($values['is_active'], 'is_active');
        }

        $this->definitions->create([
            'title' => $values['title'],
            'description' => ($values['description'] ?? '') !== '' ? $values['description'] : null,
            'weblink1_name' => $weblink1Name,
            'weblink1_url' => $weblink1Url,
            'weblink2_name' => $weblink2Name,
            'weblink2_url' => $weblink2Url,
            'origin' => 'district',
            'target_role_id' => $role->id,
            'completion_mode' => $values['completion_mode'],
            'school_target_mode' => $values['school_target_mode'],
            'school_ids' => $schoolIds,
            'anchor_due_date' => $values['anchor_due_date'],
            'recurrence' => $values['recurrence'],
            'recurrence_end_date' => $recurrenceEnd,
            'horizon_months' => (int) $horizon,
            'is_active' => $isActive,
        ], $actor);

        return 'created';
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<string>  $headers
     * @param  array<string, true>  $seenKeys
     * @return 'created'|'updated'
     */
    private function importAssignment(array $values, array $headers, array &$seenKeys): string
    {
        $email = strtolower(trim($values['email'] ?? ''));
        $roleName = trim($values['role'] ?? '');
        $schoolCode = trim($values['school_code'] ?? '');

        $validator = Validator::make([
            'email' => $email,
            'role' => $roleName,
            'school_code' => $schoolCode !== '' ? $schoolCode : null,
        ], [
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'string', 'max:100'],
            'school_code' => ['nullable', 'string', 'max:20'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            throw ValidationException::withMessages([
                'email' => "No user exists for {$email}.",
            ]);
        }

        $role = $this->findRoleByName($roleName);
        $schoolId = null;

        if ($role->scope === 'school') {
            if ($schoolCode === '') {
                throw ValidationException::withMessages([
                    'school_code' => 'School is required for school-scoped roles.',
                ]);
            }

            $matches = School::query()->where('code', $schoolCode)->orderBy('id')->get();
            if ($matches->isEmpty()) {
                throw ValidationException::withMessages([
                    'school_code' => "School code {$schoolCode} was not found.",
                ]);
            }
            if ($matches->count() > 1) {
                throw ValidationException::withMessages([
                    'school_code' => "Multiple schools use code {$schoolCode}.",
                ]);
            }
            $schoolId = (int) $matches->first()->id;
        } elseif ($schoolCode !== '') {
            throw ValidationException::withMessages([
                'school_code' => 'School must be empty for district-scoped roles.',
            ]);
        }

        $key = $user->id.'|'.$role->id.'|'.($schoolId ?? 0);
        if (isset($seenKeys[$key])) {
            throw ValidationException::withMessages([
                'role' => 'Duplicate assignment in this file.',
            ]);
        }
        $seenKeys[$key] = true;

        $isActive = true;
        if (in_array('is_active', $headers, true)) {
            $isActive = ($values['is_active'] ?? '') === ''
                ? true
                : $this->parseBoolean($values['is_active'], 'is_active');
        }

        $existing = UserRoleAssignment::query()
            ->where('user_id', $user->id)
            ->where('role_id', $role->id)
            ->when(
                $schoolId === null,
                fn ($query) => $query->whereNull('school_id'),
                fn ($query) => $query->where('school_id', $schoolId),
            )
            ->first();

        if ($existing) {
            $existing->is_active = in_array('is_active', $headers, true) ? $isActive : $existing->is_active;
            $existing->save();

            return 'updated';
        }

        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'school_id' => $schoolId,
            'is_active' => $isActive,
        ]);

        return 'created';
    }

    private function findRoleByName(string $name): Role
    {
        $needle = mb_strtolower(trim($name));
        $matches = Role::query()
            ->get()
            ->filter(fn (Role $role) => mb_strtolower($role->name) === $needle)
            ->values();

        if ($matches->isEmpty()) {
            throw ValidationException::withMessages([
                'target_role' => "Role {$name} was not found.",
            ]);
        }

        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                'target_role' => "Multiple roles are named {$name}.",
            ]);
        }

        /** @var Role $role */
        $role = $matches->first();

        return $role;
    }

    /**
     * @return list<int>
     */
    private function resolveSchoolIds(string $targetMode, string $rawCodes): array
    {
        if ($targetMode === 'all_schools') {
            return [];
        }

        $tokens = preg_split('/[;|]/', $rawCodes) ?: [];
        $codes = [];
        foreach ($tokens as $token) {
            $token = trim($token);
            if ($token !== '') {
                $codes[] = $token;
            }
        }
        $codes = array_values(array_unique($codes));

        if ($codes === []) {
            throw ValidationException::withMessages([
                'school_codes' => 'Selected-school tasks need at least one school code.',
            ]);
        }

        $ids = [];
        foreach ($codes as $code) {
            $matches = School::query()->where('code', $code)->orderBy('id')->get();
            if ($matches->isEmpty()) {
                throw ValidationException::withMessages([
                    'school_codes' => "School code {$code} was not found.",
                ]);
            }
            if ($matches->count() > 1) {
                throw ValidationException::withMessages([
                    'school_codes' => "Multiple schools use code {$code}.",
                ]);
            }
            $ids[] = (int) $matches->first()->id;
        }

        return $ids;
    }

    private function parseBoolean(string $raw, string $field): bool
    {
        $value = strtolower(trim($raw));

        if (in_array($value, ['1', 'true', 'yes', 'y'], true)) {
            return true;
        }

        if (in_array($value, ['0', 'false', 'no', 'n'], true)) {
            return false;
        }

        throw ValidationException::withMessages([
            $field => "{$field} must be yes/no, true/false, or 1/0.",
        ]);
    }
}
