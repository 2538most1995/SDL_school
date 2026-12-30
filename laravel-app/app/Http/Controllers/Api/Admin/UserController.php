<?php

namespace App\Http\Controllers\Api\Admin;

use App\Domain\Learning\DemoLearningPortal;
use App\Domain\Learning\DemoResponseMeta;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class UserController extends Controller
{
    public function __construct(private readonly DatabaseManager $database) {}

    public function __invoke(Request $request, DemoLearningPortal $demo): JsonResponse
    {
        return $this->index($request, $demo);
    }

    public function index(Request $request, DemoLearningPortal $demo): JsonResponse
    {
        $filters = $request->validate([
            'role' => ['nullable', Rule::in(['student', 'teacher', 'admin', 'super_admin'])],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        if (! (bool) config('system_data.enabled')) {
            $counts = array_count_values(array_column($demo->users(), 'role'));
            $matches = $demo->users($filters['role'] ?? null, $filters['search'] ?? null);
            $pagination = $this->pagination($filters, count($matches));
            $items = array_map(static function (array $item): array {
                [$firstName, $lastName] = array_pad(explode(' ', (string) $item['display_name'], 2), 2, '');

                return [...$item, 'first_name' => $firstName, 'last_name' => $lastName, 'assigned_groups' => $item['group'] ? [$item['group']] : [], 'can_edit' => false, 'can_delete' => false];
            }, array_slice($matches, ($pagination['current_page'] - 1) * $pagination['per_page'], $pagination['per_page']));

            return response()->json(['data' => $items, 'meta' => [
                ...DemoResponseMeta::collection(count($matches), $filters),
                'pagination' => $pagination,
                'summary' => $this->summary($counts),
                'read_only' => true,
                'allowed_roles' => ['teacher', 'admin'],
                'available_groups' => [],
            ]]);
        }
        $districtId = $this->districtId($request);
        $viewer = $request->user();
        $availableGroups = $this->availableGroups($districtId);
        $groupNames = collect($availableGroups)->pluck('label', 'code')->all();
        $query = $this->userDirectoryConnection()->table('users as user')
            ->whereIn('user.role', ['student', 'teacher', 'admin', 'super_admin'])
            ->where(function (Builder $scope) use ($districtId, $viewer): void {
                $scope->where('user.district_id', $districtId);
                if ($viewer->role === 'super_admin') {
                    $scope->orWhere('user.role', 'super_admin');
                }
            });

        // The tiles cover the entire authorized directory, independent of the table filters.
        $counts = (clone $query)->select('user.role')->selectRaw('COUNT(*) AS aggregate')
            ->groupBy('user.role')->pluck('aggregate', 'role')->all();
        $total = array_sum($counts);
        if (isset($filters['role'])) {
            $query->where('user.role', $filters['role']);
            $total = (int) ($counts[$filters['role']] ?? 0);
        }
        if (filled($filters['search'] ?? null)) {
            $this->filterDirectory($query, trim($filters['search']), $groupNames);
            $total = (clone $query)->count();
        }

        $pagination = $this->pagination($filters, $total);
        $items = $query->leftJoin('districts as district', 'district.id', '=', 'user.district_id')
            ->select([
                'user.id', 'user.username', 'user.first_name', 'user.last_name', 'user.role',
                'user.district_id', 'user.assigned_groups', 'user.disabled_at', 'district.name as district_name',
            ])
            ->orderBy('user.role')->orderBy('user.first_name')->orderBy('user.id')
            ->forPage($pagination['current_page'], $pagination['per_page'])->get()
            ->map(fn (object $row): array => $this->payload($row, $viewer->role === 'super_admin' || $row->role !== 'super_admin', $groupNames))
            ->values()->all();

        return response()->json(['data' => $items, 'meta' => [
            'source' => 'system_database',
            'read_only' => ! $this->writeEnabled(),
            'district_id' => $districtId,
            'pagination' => $pagination,
            'summary' => $this->summary($counts),
            'allowed_roles' => $viewer->role === 'super_admin'
                ? ['student', 'teacher', 'admin', 'super_admin']
                : ['student', 'teacher', 'admin'],
            'available_groups' => $availableGroups,
        ]]);
    }

    private function pagination(array $filters, int $total): array
    {
        $perPage = (int) ($filters['per_page'] ?? 25);
        $last = max(1, (int) ceil($total / $perPage));
        $page = min($last, (int) ($filters['page'] ?? 1));

        return [
            'page' => $page, 'current_page' => $page, 'last_page' => $last,
            'per_page' => $perPage, 'total' => $total,
            'from' => $total === 0 ? null : ($page - 1) * $perPage + 1,
            'to' => $total === 0 ? null : min($page * $perPage, $total),
        ];
    }

    private function summary(array $counts): array
    {
        return [
            'total' => array_sum($counts),
            'teachers' => (int) ($counts['teacher'] ?? 0),
            'admins' => (int) ($counts['admin'] ?? 0) + (int) ($counts['super_admin'] ?? 0),
        ];
    }

    private function filterDirectory(Builder $query, string $search, array $groupNames): void
    {
        $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $sqlite = $query->getConnection()->getDriverName() === 'sqlite';
        $fullName = $sqlite
            ? "COALESCE(user.first_name, '') || ' ' || COALESCE(user.last_name, '')"
            : "CONCAT_WS(' ', user.first_name, user.last_name)";
        $groupCodes = array_keys(array_filter($groupNames, fn (string $label): bool => mb_stripos($label, $search) !== false));

        $query->where(function (Builder $part) use ($pattern, $fullName, $groupCodes, $sqlite): void {
            $part->whereRaw("LOWER(user.username) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER({$fullName}) LIKE ? ESCAPE '!'", [$pattern]);

            // Match individual assigned codes as well as their current district labels.
            if ($sqlite) {
                $part->orWhereExists(function (Builder $groups) use ($pattern, $groupCodes): void {
                    $groups->selectRaw('1')->fromRaw('json_each(user.assigned_groups)')
                        ->whereRaw("LOWER(value) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereIn('value', array_map('strval', $groupCodes));
                });

                return;
            }

            $part->orWhereRaw("JSON_SEARCH(LOWER(user.assigned_groups), 'one', ?, '!') IS NOT NULL", [$pattern]);
            foreach ($groupCodes as $code) {
                $part->orWhereJsonContains('user.assigned_groups', (string) $code);
            }
        });
    }

    public function store(Request $request): JsonResponse
    {
        $this->assertWriteEnabled();
        $validated = $this->validated($request, true);
        $districtId = $this->targetDistrictId($request, $validated['role'], $validated['district_id'] ?? null);
        $this->assertUsernameAvailable($validated['username']);

        $username = trim($validated['username']);
        $firstName = trim($validated['first_name']);
        $lastName = trim($validated['last_name']);
        $id = $this->write()->table('users')->insertGetId([
            'name' => trim($firstName.' '.$lastName),
            'email' => $this->systemEmail($username),
            'username' => $username,
            'password' => Hash::make($validated['password']),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'role' => $validated['role'],
            'district_id' => $districtId,
            'assigned_groups' => json_encode($validated['assigned_groups'] ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'student_code' => $validated['role'] === 'student' ? $username : null,
            'auth_source' => 'local',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $row = $this->userRow($request, $id, true);
        $this->audit($request, 'admin.user.created', $id, null, $this->auditPayload($row));

        return response()->json(['data' => $this->payload($row, true, $this->groupNames($this->districtId($request)))], 201);
    }

    public function update(Request $request, int $user): JsonResponse
    {
        $this->assertWriteEnabled();
        $before = $this->userRow($request, $user, true);
        $validated = $this->validated($request, false);
        $districtId = $this->targetDistrictId($request, $validated['role'], $validated['district_id'] ?? $before->district_id);
        $this->assertUsernameAvailable($validated['username'], $user);

        if ((int) $request->user()->id === $user
            && ($validated['role'] !== $before->role || $districtId !== ($before->district_id === null ? null : (int) $before->district_id))) {
            throw ValidationException::withMessages(['role' => ['ไม่สามารถเปลี่ยนสิทธิ์หรืออำเภอของบัญชีที่กำลังใช้งาน']]);
        }

        $username = trim($validated['username']);
        $firstName = trim($validated['first_name']);
        $lastName = trim($validated['last_name']);
        $changes = [
            'name' => trim($firstName.' '.$lastName),
            'email' => $this->systemEmail($username),
            'username' => $username,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'role' => $validated['role'],
            'district_id' => $districtId,
            'assigned_groups' => json_encode($validated['assigned_groups'] ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'student_code' => $validated['role'] === 'student' ? $username : null,
            'auth_source' => 'local',
            'updated_at' => now(),
        ];
        if (filled($validated['password'] ?? null)) {
            $changes['password'] = Hash::make($validated['password']);
        }
        $this->write()->table('users')->where('id', $user)->update($changes);
        $after = $this->userRow($request, $user, true);
        $this->audit($request, 'admin.user.updated', $user, $this->auditPayload($before), $this->auditPayload($after));

        return response()->json(['data' => $this->payload($after, true, $this->groupNames($this->districtId($request)))]);
    }

    public function destroy(Request $request, int $user): JsonResponse
    {
        $this->assertWriteEnabled();
        $before = $this->userRow($request, $user, true);

        if ($before->role !== 'teacher') {
            throw ValidationException::withMessages([
                'user' => ['อนุญาตให้ลบได้เฉพาะบัญชีครูเท่านั้น'],
            ]);
        }

        $connection = $this->write();
        $connection->transaction(function () use ($connection, $before, $user): void {
            $schema = $connection->getSchemaBuilder();
            foreach (['sessions', 'student_api_clients', 'statistics_report_preferences'] as $table) {
                if ($schema->hasTable($table) && $schema->hasColumn($table, 'user_id')) {
                    $connection->table($table)->where('user_id', $user)->delete();
                }
            }

            if ($schema->hasTable('personal_access_tokens')
                && $schema->hasColumn('personal_access_tokens', 'tokenable_type')
                && $schema->hasColumn('personal_access_tokens', 'tokenable_id')) {
                $connection->table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->where('tokenable_id', $user)
                    ->delete();
            }

            if ($schema->hasTable('password_reset_tokens')
                && $schema->hasColumn('password_reset_tokens', 'email')) {
                $connection->table('password_reset_tokens')->where('email', $before->email)->delete();
            }

            abort_unless(
                $connection->table('users')->where('id', $user)->where('role', 'teacher')->delete() === 1,
                404,
            );
        });

        $this->audit($request, 'admin.user.deleted', $user, $this->auditPayload($before), null);

        return response()->json(['data' => ['deleted' => true, 'id' => $user]]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $creating): array
    {
        $roles = $request->user()->role === 'super_admin'
            ? ['student', 'teacher', 'admin', 'super_admin']
            : ['student', 'teacher', 'admin'];

        return $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._@-]+$/'],
            'password' => [$creating ? 'required' : 'nullable', 'string', 'min:8', 'max:72'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'role' => ['required', Rule::in($roles)],
            'district_id' => ['nullable', 'integer', Rule::exists('districts', 'id')->where('is_active', true)],
            'assigned_groups' => ['sometimes', 'array', 'max:200'],
            'assigned_groups.*' => ['string', 'max:64'],
        ]);
    }

    private function targetDistrictId(Request $request, string $role, mixed $requested): ?int
    {
        if ($role === 'super_admin') {
            abort_unless($request->user()->role === 'super_admin', 403);

            return null;
        }

        $context = $this->districtId($request);
        if ($request->user()->role !== 'super_admin') {
            return $context;
        }

        $target = (int) ($requested ?: $context);
        abort_unless($target === $context, 422, 'กรุณาเลือกอำเภอเป้าหมายจากเมนูด้านบนก่อนบันทึก');

        return $target;
    }

    private function userRow(Request $request, int $id, bool $forWrite = false): object
    {
        $districtId = $this->districtId($request);
        $viewer = $request->user();
        $connection = $forWrite ? $this->write() : $this->read();
        $row = $connection->table('users as user')
            ->leftJoin('districts as district', 'district.id', '=', 'user.district_id')
            ->select('user.*', 'district.name as district_name')
            ->where('user.id', $id)
            ->where(function (Builder $scope) use ($districtId, $viewer): void {
                $scope->where('user.district_id', $districtId);
                if ($viewer->role === 'super_admin') {
                    $scope->orWhere('user.role', 'super_admin');
                }
            })->first();

        abort_unless($row, 404);
        abort_if($viewer->role !== 'super_admin' && $row->role === 'super_admin', 403);

        return $row;
    }

    private function assertUsernameAvailable(string $username, ?int $except = null): void
    {
        $query = $this->write()->table('users')->where('username', trim($username));
        if ($except !== null) {
            $query->where('id', '!=', $except);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['username' => ['ชื่อผู้ใช้นี้มีอยู่ในระบบแล้ว']]);
        }
    }

    /** @return array<string, mixed> */
    private function payload(object $row, bool $canEdit, array $groupNames = []): array
    {
        $groups = $this->groups($row->assigned_groups);

        return [
            'id' => (int) $row->id,
            'display_name' => trim((string) $row->first_name.' '.(string) $row->last_name),
            'first_name' => (string) $row->first_name,
            'last_name' => (string) $row->last_name,
            'username' => (string) $row->username,
            'role' => (string) $row->role,
            'district_id' => $row->district_id === null ? null : (int) $row->district_id,
            'district_name' => (string) ($row->district_name ?? 'ทุกอำเภอ'),
            'assigned_groups' => $groups,
            'assigned_group_names' => array_map(static fn (string $code): string => (string) ($groupNames[$code] ?? $code), $groups),
            'group' => implode(', ', array_map(static fn (string $code): string => (string) ($groupNames[$code] ?? $code), $groups)) ?: null,
            'status' => $row->disabled_at === null ? 'active' : 'disabled',
            'can_edit' => $canEdit,
            'can_delete' => $canEdit && $this->writeEnabled() && $row->role === 'teacher',
        ];
    }

    /** @return list<string> */
    private function groups(mixed $value): array
    {
        $groups = is_array($value) ? $value : json_decode((string) ($value ?? '[]'), true);

        return is_array($groups) ? array_values(array_unique(array_filter(array_map('strval', $groups)))) : [];
    }

    /** @return list<array{code: string, name: string, label: string, level: string|null, advisor: string|null, meeting_place: string|null}> */
    private function availableGroups(int $districtId): array
    {
        $connection = $this->read();
        if (! $connection->getSchemaBuilder()->hasTable('import_batches')
            || ! $connection->getSchemaBuilder()->hasTable('import_history')) {
            return [];
        }

        $batch = $connection->table('import_batches as ib')
            ->join('import_history as ih', function ($join): void {
                $join->on('ih.id', '=', 'ib.import_history_id')
                    ->on('ih.batch_key', '=', 'ib.batch_key')
                    ->on('ih.district_id', '=', 'ib.district_id');
            })
            ->where('ih.status', 'success')
            ->where('ib.district_id', $districtId)
            ->orderByRaw('COALESCE(ib.created_at, ih.created_at) DESC')
            ->orderByDesc('ib.batch_key')
            ->select('ib.batch_key')
            ->first();
        $batchKey = trim((string) ($batch->batch_key ?? ''));
        if (preg_match('/^import_\d{10}_[A-Za-z0-9]+$/', $batchKey) !== 1) {
            return [];
        }

        $tables = array_values(array_filter(
            $connection->getSchemaBuilder()->getTableListing(null, false),
            static fn (string $table): bool => str_starts_with($table, 'db_'.$batchKey.'_')
                && str_ends_with($table, '_group'),
        ));
        sort($tables, SORT_NATURAL | SORT_FLAG_CASE);
        $groups = [];
        foreach ($tables as $table) {
            if (preg_match('/^db_'.preg_quote($batchKey, '/').'_[A-Za-z0-9]+_group$/', $table) !== 1) {
                continue;
            }
            foreach ($connection->table($table)->select(['grp_code', 'grp_name', 'grp_class', 'grp_advis', 'grp_meet'])->get() as $row) {
                $code = trim((string) $row->grp_code);
                if ($code === '') {
                    continue;
                }
                $name = trim((string) $row->grp_name) ?: $code;
                $level = match (trim((string) $row->grp_class)) {
                    '1' => 'ประถมศึกษา',
                    '2' => 'มัธยมศึกษาตอนต้น',
                    '3' => 'มัธยมศึกษาตอนปลาย',
                    default => null,
                };
                $groups[$code] = [
                    'code' => $code,
                    'name' => $name,
                    'label' => $level === null ? $name : $level.' · '.$name,
                    'level' => $level,
                    'advisor' => trim((string) $row->grp_advis) ?: null,
                    'meeting_place' => trim((string) $row->grp_meet) ?: null,
                ];
            }
        }
        uasort($groups, static fn (array $left, array $right): int => strnatcasecmp($left['name'], $right['name']));

        return array_values($groups);
    }

    /** @return array<string, string> */
    private function groupNames(int $districtId): array
    {
        return collect($this->availableGroups($districtId))->pluck('label', 'code')->all();
    }

    /** @return array<string, mixed> */
    private function auditPayload(object $row): array
    {
        return array_intersect_key($this->payload($row, true), array_flip([
            'id', 'username', 'first_name', 'last_name', 'role', 'district_id', 'assigned_groups',
        ]));
    }

    private function audit(Request $request, string $event, int $id, ?array $before, ?array $after): void
    {
        $entry = [
            'user_id' => $request->user()->id,
            'district_id' => $this->districtId($request),
            'event' => $event,
            'auditable_type' => 'system_user',
            'auditable_id' => $id,
            'ip_address' => $request->ip(),
            'before' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'after' => $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ];

        try {
            $connection = DB::connection();
            if (! $connection->getSchemaBuilder()->hasTable('audit_logs')) {
                Log::warning('admin.user.audit_fallback', [
                    ...$entry,
                    'reason' => 'missing_audit_logs_table',
                ]);

                return;
            }

            $connection->table('audit_logs')->insert($entry);
        } catch (Throwable $exception) {
            // Keep an audit trail in the application log if the system audit
            // table is temporarily unavailable after the user write commits.
            Log::warning('admin.user.audit_fallback', [
                ...$entry,
                'exception' => $exception::class,
            ]);
        }
    }

    private function districtId(Request $request): int
    {
        return (int) $request->attributes->get('district_id');
    }

    private function systemEmail(string $username): string
    {
        return 'user+'.hash('sha256', mb_strtolower($username)).'@system.invalid';
    }

    private function writeEnabled(): bool
    {
        return (bool) config('system_data.write_enabled');
    }

    private function assertWriteEnabled(): void
    {
        abort_unless($this->writeEnabled(), 503, 'ระบบเขียนข้อมูลยังไม่เปิดใช้งาน');
    }

    private function read()
    {
        return $this->database->connection();
    }

    private function userDirectoryConnection()
    {
        return $this->writeEnabled() ? $this->write() : $this->read();
    }

    private function write()
    {
        return $this->database->connection();
    }
}
