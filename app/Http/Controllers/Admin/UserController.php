<?php

namespace App\Http\Controllers\Admin;

use App\Exports\UsersExport;
use App\Http\Controllers\Controller;
use App\Models\CitizenProfile;
use App\Models\EmployeeProfile;
use App\Models\IdentityVerification;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\SupabaseStorage;
use App\Support\AdminTableQuery;
use App\Support\CacheVersion;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    private const UPLOAD_ERROR = 'The photo could not be uploaded. Please try again.';

    // Same folder the admin profile page uses.
    private const PHOTO_FOLDER = 'admin-profile-photos';

    public const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive', 'suspended' => 'Suspended'];

    public const EMPLOYMENT_TYPES = ['full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract' => 'Contract'];

    private const STATUS_VARIANTS = ['active' => 'success', 'inactive' => 'neutral', 'suspended' => 'danger'];

    public function __construct(
        private SupabaseStorage $avatars,
        private UsersExport $usersExport,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->directoryFilters($request);
        $view = $this->usersExport->tab($request);
        $status = $request->query('users_status');
        $status = is_string($status) && isset(self::STATUSES[$status]) ? $status : null;

        $errors = $request->session()->get('errors');
        $createFailed = $errors !== null && $errors->getBag('default')->hasAny([
            'name',
            'full_name',
            'email',
            'role',
            'employee_id',
            'employment_type',
            'department',
            'position',
            'phone',
            'office',
            'date_hired',
            'hire_year',
            'password',
            'password_confirmation',
            'avatar',
            'date_of_birth',
            'gender',
            'civil_status',
            'nationality',
            'place_of_birth',
            'barangay',
            'city_municipality',
            'province',
            'zip_code',
            'religion',
            'occupation',
            'house_number',
            'street',
            'contact_phone',
            'contact_email',
        ]);
        $createAsResident = $request->query('create') === 'resident' && $request->user()->hasPermission('residents.add');
        $walkInRegistration = $createAsResident && $request->boolean('walk_in') && $request->user()->hasPermission('permits.walk-in');
        $updateErrors = $errors?->getBag('updateUser');
        $reopenId = $updateErrors?->any() ? (int) $request->old('edit_user_id') : null;
        $editOld = $reopenId ? $request->old() : [];
        $statusErrors = $errors?->getBag('updateUserStatus');
        $statusReopenId = $statusErrors?->any() ? (int) $request->old('status_user_id') : null;
        $statusOld = $statusReopenId ? $request->old() : [];
        $permissionErrors = $errors?->getBag('updatePermissions');
        $permissionsReopenId = $permissionErrors?->any()
            ? (int) $request->old('permissions_user_id')
            : null;
        $permissionList = config('permissions.list');
        $oldPermissions = (array) $request->old('permissions', []);
        $permissionsUserId = $request->old('permissions_user_id');
        $statuses = self::STATUSES;
        $statusVariants = self::STATUS_VARIANTS;
        $employmentTypes = self::EMPLOYMENT_TYPES;
        $photoResidentId = $request->integer('take_photo') ?: $request->session()->get('resident_photo_id');
        $photoResident = $photoResidentId && $request->user()->hasPermission('residents.verify-in-person')
            ? CitizenProfile::query()->activeInRegistry()->with('latestIdentityVerification.reviewer')->find($photoResidentId)
            : null;
        $editResident = CitizenProfile::focusedDirectoryRecord($request, 'edit_resident', 'residents.update');
        $detailFields = [
            'status_label' => ['Account Status', null],
            'resident_number' => ['Resident ID', 'citizen'],
            'identity_status_label' => ['Identity Status', 'citizen'],
            'registered_label' => ['Resident Registered', 'citizen'],
            'account_link_label' => ['Online Account', 'citizen'],
            'contact_phone' => ['Contact Phone', 'citizen'],
            'contact_email' => ['Contact Email', 'citizen'],
            'street' => ['Street', 'citizen'],
            'employee_id' => ['Employee ID', 'staff'],
            'employment_type_label' => ['Employment Type', 'staff'],
            'department' => ['Department', 'staff'],
            'position' => ['Position', 'staff'],
            'office' => ['Office', 'staff'],
            'phone' => ['Phone', null],
            'date_hired_label' => ['Date Hired', 'staff'],
            'gender' => ['Gender', 'citizen'],
            'birth_label' => ['Date of Birth', 'citizen'],
            'civil_status' => ['Civil Status', 'citizen'],
            'nationality' => ['Nationality', 'citizen'],
            'place_of_birth' => ['Place of Birth', 'citizen'],
            'religion' => ['Religion', 'citizen'],
            'occupation' => ['Occupation', 'citizen'],
            'address' => ['Address', 'citizen'],
            'created' => ['Account Created', null],
            'updated' => ['Last Updated', null],
        ];

        $viewData = compact(
            'status',
            'createFailed',
            'createAsResident',
            'walkInRegistration',
            'reopenId',
            'editOld',
            'statusReopenId',
            'statusOld',
            'permissionsReopenId',
            'permissionList',
            'oldPermissions',
            'permissionsUserId',
            'view',
            'statuses',
            'statusVariants',
            'employmentTypes',
            'detailFields',
            'photoResident',
            'editResident',
        );

        if (! AdminTableQuery::fullPage($request, ['from', 'to', 'sort', 'users_date']) && ! $reopenId && ! $statusReopenId) {
            return view('admin.users.index', $viewData + ['fullPage' => false]);
        }

        return view('admin.users.index', $viewData + [
            'fullPage' => true,
            'statsData' => $this->statsData($request->user()),
            'tableData' => $this->tableData($request, $filters),
        ]);
    }

    public function employeeIdSuggestion(): JsonResponse
    {
        return response()->json(['employeeId' => $this->nextEmployeeId()]);
    }

    public function sectionStats(Request $request): View
    {
        return view('admin.users.partials.stats', $this->statsData($request->user()));
    }

    private function statsData(User $viewer): array
    {
        $stats = CacheVersion::remember('admin.users', 'admin.users.stats', 60, function (): array {
            $roleStats = User::query()
                ->selectRaw('role, count(*) as total, max(created_at) as last_created')
                ->groupBy('role')
                ->get()
                ->keyBy('role');

            return [
                'counts' => [
                    'total' => $roleStats->sum('total'),
                    'citizen' => $roleStats['citizen']->total ?? 0,
                    'staff' => $roleStats['staff']->total ?? 0,
                    'admin' => $roleStats['admin']->total ?? 0,
                ],
                'latest' => [
                    'total' => $roleStats->max('last_created'),
                    'citizen' => $roleStats['citizen']->last_created ?? null,
                    'staff' => $roleStats['staff']->last_created ?? null,
                    'admin' => $roleStats['admin']->last_created ?? null,
                ],
            ];
        });

        $stats['counts']['citizen'] += $this->accountlessResidentCount($viewer);
        if ($latestCitizen = $stats['latest']['citizen'] ?? null) {
            $stats['latest']['citizen'] = CarbonImmutable::parse($latestCitizen, config('app.timezone'))->setTimezone('Asia/Manila');
        }

        return $stats;
    }

    private function accountlessResidentCount(User $viewer): int
    {
        return $viewer->hasPermission('residents.view')
            ? CitizenProfile::query()->activeInRegistry()->whereNull('user_id')->count()
            : 0;
    }

    public const HISTORY_STATUSES = [
        ServiceRequest::PENDING, ServiceRequest::PROCESSING, ServiceRequest::RESUBMISSION_REQUIRED,
        ServiceRequest::APPROVED, ServiceRequest::REJECTED, ServiceRequest::CANCELLED,
    ];

    public function requestHistory(Request $request, string $record): JsonResponse
    {
        [$kind, $id] = explode('-', $record);
        $query = ServiceRequest::query();
        if ($kind === 'resident') {
            abort_unless($request->user()->hasPermission('residents.view'), 403);
            $resident = CitizenProfile::query()->activeInRegistry()->whereNull('user_id')->findOrFail($id);
            $query->where('citizen_profile_id', $resident->id)->whereNull('user_id')
                ->where('submission_channel', 'walk_in');
        } else {
            $query->visibleToCitizen(User::where('role', 'citizen')->findOrFail($id));
        }

        $filters = $request->validate([
            ...AdminTableQuery::rules($request->query()),
            'status' => ['nullable', 'string', Rule::in(self::HISTORY_STATUSES)],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
        ]);
        if ($filters['status'] ?? null) {
            $query->where('status', $filters['status']);
        }
        AdminTableQuery::dates($query, $filters, 'created_at');
        $history = AdminTableQuery::order($query, $filters, 'created_at')
            ->paginate(5);

        return response()->json([
            'html' => view('admin.users.partials.request-history', compact('history', 'filters'))->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function sectionTable(Request $request): View
    {
        return view('admin.users.partials.table', $this->tableData($request, $this->directoryFilters($request)));
    }

    private function directoryFilters(Request $request): array
    {
        return $request->validate([
            ...AdminTableQuery::rules($request->query()),
            'users_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-02', 'before_or_equal:9999-12-30'],
        ]);
    }

    private function tableData(Request $request, array $filters): array
    {
        $view = $this->usersExport->tab($request);
        $status = $request->query('users_status');
        $status = is_string($status) && isset(self::STATUSES[$status]) ? $status : null;
        $date = $filters['users_date'] ?? null;
        $search = AdminTableQuery::search($request);
        $perPage = $request->integer('per_page', 10);
        $perPage = in_array($perPage, [5, 10, 15, 25], true) ? $perPage : 10;
        $pageName = match ($view) {
            'employees' => 'staff_page',
            'citizens' => 'citizen_page',
            'administrators' => 'admin_page',
            default => 'all_page',
        };
        $directoryParams = array_filter([
            'users_tab' => $view,
            'users_status' => $status,
            ...$filters,
            'search' => $search ?: null,
            'per_page' => $perPage,
        ], fn ($value) => $value !== null);
        if ($request->boolean('full')) {
            $directoryParams['full'] = 1;
        }

        $accountRows = DB::table('users')->selectRaw("'account' as source_type, id as source_id, created_at")
            ->when($view === 'employees', fn ($query) => $query->where('role', 'staff'))
            ->when($view === 'citizens', fn ($query) => $query->where('role', 'citizen'))
            ->when($view === 'administrators', fn ($query) => $query->where('role', 'admin'))
            ->when($status !== null, fn ($query) => $query->where('status', $status));

        $canViewResidents = $request->user()->hasPermission('residents.view');
        $residentRows = CitizenProfile::query()->activeInRegistry()->whereNull('user_id')
            ->selectRaw("'resident' as source_type, id as source_id, created_at")
            ->when(! $canViewResidents || in_array($view, ['employees', 'administrators'], true) || $status !== null,
                fn ($query) => $query->whereRaw('1 = 0'));

        if ($search !== '') {
            $accountRows->where(function ($query) use ($search): void {
                AdminTableQuery::matches($query, $search, ['users.id', 'users.name', 'users.email']);
                $query->orWhereExists(function ($resident) use ($search): void {
                    $resident->from('citizen_profiles')->selectRaw('1')->whereColumn('citizen_profiles.user_id', 'users.id')
                        ->where(fn ($match) => AdminTableQuery::matches($match, $search, ['resident_number', 'full_name']));
                })->orWhereExists(function ($employee) use ($search): void {
                    $employee->from('employee_profiles')->selectRaw('1')->whereColumn('employee_profiles.user_id', 'users.id')
                        ->where(fn ($match) => AdminTableQuery::matches($match, $search, ['employee_id']));
                });
            });
            $residentRows->where(fn ($query) => AdminTableQuery::matches($query, $search, ['citizen_profiles.resident_number', 'citizen_profiles.full_name']));
        }

        $directoryQuery = $accountRows->unionAll($residentRows);
        $directory = DB::query()->fromSub($directoryQuery, 'directory');

        $dateFilters = $date !== null && ! isset($filters['from']) && ! isset($filters['to'])
            ? $filters + ['from' => $date, 'to' => $date]
            : $filters;
        AdminTableQuery::dates($directory, $dateFilters, 'created_at');

        $paginator = AdminTableQuery::order($directory, $filters, 'created_at', 'source_id')->orderBy('source_type')
            ->paginate($perPage, ['*'], $pageName)
            ->setPath(route('admin.users.index'))->appends($directoryParams);

        $pageRecords = $paginator->getCollection();
        $accountIds = $pageRecords->where('source_type', 'account')->pluck('source_id');
        $residentIds = $pageRecords->where('source_type', 'resident')->pluck('source_id');
        $accounts = User::query()->with([
            'employeeProfile',
            'citizenProfile.latestIdentityVerification',
            'latestIdentityVerification',
        ])->whereKey($accountIds)->get()->keyBy('id');
        $residentProfiles = CitizenProfile::query()->with('latestIdentityVerification')
            ->whereKey($residentIds)->get()->keyBy('id');

        $rows = $pageRecords->map(function ($record) use ($accounts, $residentProfiles): object {
            if ($record->source_type === 'resident') {
                $resident = $residentProfiles->get($record->source_id);

                return (object) [
                    'kind' => 'resident',
                    'view_key' => 'resident-'.$resident->id,
                    'id' => $resident->resident_number,
                    'secondary_id' => null,
                    'name' => $resident->full_name ?: 'Resident',
                    'email' => $resident->contact_email,
                    'phone' => $resident->contact_phone,
                    'role' => 'Citizen',
                    'account_status' => null,
                    'identity_status' => $resident->identityStatus(),
                    'avatar' => $this->avatars->url($resident->photo_path),
                    'created_at' => $resident->created_at,
                    'account' => null,
                    'resident' => $resident,
                ];
            }

            $account = $accounts->get($record->source_id);
            $resident = $account->citizenProfile;
            $employee = $account->employeeProfile;
            $issued = $account->hasBarangayCredentials();

            return (object) [
                'kind' => 'account',
                'view_key' => 'account-'.$account->id,
                'id' => $resident?->resident_number
                    ?? $employee?->employee_id
                    ?? ($account->role === 'citizen' ? 'Not registered' : 'Not assigned'),
                'secondary_id' => null,
                'name' => $resident?->full_name ?: $account->name,
                'email' => $issued ? $resident?->contact_email : $account->email,
                'phone' => $issued ? $resident?->contact_phone : ($account->phone ?: $resident?->contact_phone),
                'role' => match ($account->role) {
                    'staff' => 'Employee',
                    'admin' => 'Admin',
                    default => 'Citizen',
                },
                'account_status' => $account->status,
                'identity_status' => $resident?->identityStatus() ?? $account->identityStatus(),
                'avatar' => $account->avatar_url,
                'created_at' => $account->created_at,
                'account' => $account,
                'resident' => $resident,
            ];
        });
        $paginator->setCollection($rows);

        $accountlessCount = $this->accountlessResidentCount($request->user());
        $directoryTabs = [
            'all' => [
                'label' => 'All',
                'count' => User::query()->count() + $accountlessCount,
                'icon' => 'M3 7l9-5 9 5-9 5-9-5Zm0 5 9 5 9-5M3 17l9 5 9-5',
            ],
            'citizens' => [
                'label' => 'Citizen',
                'count' => User::query()->where('role', 'citizen')->count() + $accountlessCount,
                'icon' => 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0Z',
            ],
            'employees' => [
                'label' => 'Employee',
                'count' => User::query()->where('role', 'staff')->count(),
                'icon' => 'M5 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2ZM9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18',
            ],
        ];

        $detailFields = [
            'status_label' => ['Account Status', null],
            'resident_number' => ['Resident ID', 'citizen'],
            'identity_status_label' => ['Identity Status', 'citizen'],
            'registered_label' => ['Resident Registered', 'citizen'],
            'account_link_label' => ['Online Account', 'citizen'],
            'contact_phone' => ['Contact Phone', 'citizen'],
            'contact_email' => ['Contact Email', 'citizen'],
            'street' => ['Street', 'citizen'],
            'employee_id' => ['Employee ID', 'staff'],
            'employment_type_label' => ['Employment Type', 'staff'],
            'department' => ['Department', 'staff'],
            'position' => ['Position', 'staff'],
            'office' => ['Office', 'staff'],
            'phone' => ['Phone', null],
            'date_hired_label' => ['Date Hired', 'staff'],
            'gender' => ['Gender', 'citizen'],
            'birth_label' => ['Date of Birth', 'citizen'],
            'civil_status' => ['Civil Status', 'citizen'],
            'nationality' => ['Nationality', 'citizen'],
            'place_of_birth' => ['Place of Birth', 'citizen'],
            'religion' => ['Religion', 'citizen'],
            'occupation' => ['Occupation', 'citizen'],
            'address' => ['Address', 'citizen'],
            'created' => ['Account Created', null],
            'updated' => ['Last Updated', null],
        ];

        $userRecords = $accounts->mapWithKeys(function (User $user) use ($request): array {
            $employee = $user->employeeProfile;
            $citizen = $user->citizenProfile;
            $issued = $user->hasBarangayCredentials();

            return [$user->id => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $issued ? $citizen?->contact_email : $user->email,
                'is_barangay_issued' => $issued,
                'resident_number' => $citizen?->resident_number,
                'role' => $user->role,
                'status' => $user->status,
                'status_label' => self::STATUSES[$user->status] ?? (filled($user->status) ? ucfirst($user->status) : 'Status unavailable'),
                'is_self' => $request->user()->is($user),
                'is_staff' => $user->isStaff(),
                'permission_count' => count($user->permissions ?? []),
                'permissions' => array_values($user->permissions ?? []),
                'permissions_url' => route('admin.users.permissions.update', $user),
                'status_url' => route('admin.users.status', $user),
                'avatar_url' => $user->avatar_url,
                'phone' => $issued ? $citizen?->contact_phone : $user->phone,
                'employee_id' => $employee?->employee_id,
                'employment_type' => $employee?->employment_type,
                'employment_type_label' => self::EMPLOYMENT_TYPES[$employee?->employment_type] ?? null,
                'department' => $employee?->department,
                'position' => $employee?->position,
                'office' => $employee?->office,
                'date_hired' => $employee?->date_hired?->toDateString(),
                'date_hired_label' => $employee?->date_hired?->format('M j, Y') ?? $employee?->hire_year,
                'has_citizen' => (bool) $citizen,
                'gender' => $citizen?->gender,
                'birth_label' => $citizen?->date_of_birth?->format('M j, Y'),
                'civil_status' => $citizen?->civil_status,
                'nationality' => $citizen?->nationality,
                'place_of_birth' => $citizen?->place_of_birth,
                'religion' => $citizen?->religion,
                'occupation' => $citizen?->occupation,
                'house_number' => $citizen?->house_number,
                'barangay' => $citizen?->barangay,
                'city_municipality' => $citizen?->city_municipality,
                'province' => $citizen?->province,
                'zip_code' => $citizen?->zip_code,
                'address' => $citizen?->full_address,
                'created' => $user->created_at?->format('M j, Y') ?? '—',
                'updated' => $user->updated_at?->format('M j, Y g:i A') ?? '—',
                'update_url' => route('admin.users.update', $user),
            ]];
        });

        $directoryRecords = $rows->mapWithKeys(function (object $row) use ($userRecords, $request): array {
            $account = $row->account;
            $resident = $row->resident;
            $accountData = $account ? ($userRecords->get($account->id) ?? []) : [];
            $needsSignInDetails = ! $account && $row->identity_status === IdentityVerification::VERIFIED;
            $statusLabel = $accountData['status_label'] ?? ($needsSignInDetails ? 'Sign-in details not issued' : 'No online account');
            $canIssue = $needsSignInDetails && $request->user()->hasPermission('residents.issue-sign-in')
                && $resident?->canIssueSignInDetails();

            return [$row->view_key => [
                ...$accountData,
                'id' => $account?->id,
                'record_id' => $row->id,
                'name' => $row->name,
                'email' => $row->email,
                'role' => $account?->role ?? 'citizen',
                'role_label' => $row->role,
                'status' => $account?->status,
                'status_label' => $statusLabel,
                'is_account' => (bool) $account,
                'is_staff' => $account?->isStaff() ?? false,
                'is_self' => $account ? $request->user()->is($account) : false,
                'has_citizen' => (bool) $resident || $account?->isCitizen() === true,
                'resident_number' => $resident?->resident_number ?? 'Not registered',
                'identity_status_label' => ucfirst(str_replace('_', ' ', $row->identity_status)),
                'registered_label' => $resident?->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '—',
                'account_link_label' => $resident
                    ? ($resident->user_id ? 'Linked' : ($needsSignInDetails ? $statusLabel : 'Not linked'))
                    : ($account ? 'No resident profile linked' : 'Not linked'),
                'contact_phone' => $resident?->contact_phone ?: $row->phone ?: '—',
                'contact_email' => $resident?->contact_email ?: $row->email ?: '—',
                'gender' => $resident?->gender ?? $accountData['gender'] ?? null,
                'birth_label' => $resident?->date_of_birth?->format('M j, Y') ?? $accountData['birth_label'] ?? null,
                'civil_status' => $resident?->civil_status ?? $accountData['civil_status'] ?? null,
                'nationality' => $resident?->nationality ?? $accountData['nationality'] ?? null,
                'place_of_birth' => $resident?->place_of_birth ?? $accountData['place_of_birth'] ?? null,
                'religion' => $resident?->religion ?? $accountData['religion'] ?? null,
                'occupation' => $resident?->occupation ?? $accountData['occupation'] ?? null,
                'house_number' => $resident?->house_number ?? $accountData['house_number'] ?? null,
                'street' => $resident?->street,
                'barangay' => $resident?->barangay ?? $accountData['barangay'] ?? null,
                'city_municipality' => $resident?->city_municipality ?? $accountData['city_municipality'] ?? null,
                'province' => $resident?->province ?? $accountData['province'] ?? null,
                'zip_code' => $resident?->zip_code ?? $accountData['zip_code'] ?? null,
                'address' => $resident?->full_address ?? $accountData['address'] ?? null,
                'phone' => $account?->phone ?: '—',
                'created' => ($account?->created_at ?? $resident?->created_at)?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '—',
                'updated' => ($account?->updated_at ?? $resident?->updated_at)?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '—',
                'issue_sign_in_url' => $canIssue
                    ? route('admin.residents.issue-sign-in', $resident)
                    : null,
                'issue_sign_in_version' => $canIssue ? $resident->inPersonVerificationVersion() : null,
                'resident_photo_url' => $row->identity_status !== IdentityVerification::VERIFIED
                    && $resident?->canVerifyInPerson() && $request->user()->hasPermission('residents.verify-in-person')
                    ? $resident->directoryUrl($request->user(), ['take_photo' => $resident->id])
                    : null,
            ]];
        });

        return [
            'paginator' => $paginator,
            'rows' => $rows,
            'directoryTabs' => $directoryTabs,
            'directoryParams' => $directoryParams,
            'activeTab' => in_array($view, ['citizens', 'employees'], true) ? $view : 'all',
            'detailFields' => $detailFields,
            'userRecords' => $userRecords,
            'directoryRecords' => $directoryRecords,
            'statuses' => self::STATUSES,
            'statusVariants' => self::STATUS_VARIANTS,
            'view' => $view,
            'status' => $status,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        abort_if($request->user()->isStaff() && $request->input('role') === 'admin', 403);

        $request->merge(['phone' => Phone::forValidation($request->input('phone'))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(['staff', 'admin'])],
            'employee_id' => ['required_if:role,staff,admin', 'nullable', 'string', 'max:50', 'unique:employee_profiles,employee_id'],
            'employment_type' => ['required_if:role,staff,admin', 'nullable', Rule::in(array_keys(self::EMPLOYMENT_TYPES))],
            'department' => ['required_if:role,staff,admin', 'nullable', 'string', 'max:255'],
            'position' => ['required_if:role,staff,admin', 'nullable', 'string', 'max:255'],
            'phone' => ['bail', 'nullable', Phone::rule(), 'unique:users,phone'],
            'office' => ['nullable', 'string', 'max:255'],
            'date_hired' => ['nullable', 'date', 'before_or_equal:today'],
            'hire_year' => ['bail', 'nullable', 'digits:4', 'integer', 'between:'.EmployeeProfile::MIN_HIRE_YEAR.','.now('Asia/Manila')->year, 'prohibits:date_hired'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'password' => [
                'required',
                'string',
                'max:16',
                Password::min(8)->mixedCase()->numbers()->symbols()->uncompromised(),
            ],
            'password_confirmation' => ['bail', 'required', 'string', 'same:password'],
        ], [
            'hire_year.digits' => 'Select a four-digit hire year.',
            'hire_year.between' => 'Select a hire year no later than the current year.',
            'password_confirmation.required' => 'Re-enter your password.',
            'password_confirmation.same' => 'Passwords do not match.',
        ]);

        $validated = $this->otherValues($validated, $request);

        // Only staff/admin get a photo here. Upload first; it is removed again if the save fails.
        $avatarPath = null;
        if ($validated['role'] !== 'citizen' && $request->hasFile('avatar')) {
            try {
                $avatarPath = $this->avatars->upload($request->file('avatar'), self::PHOTO_FOLDER);
            } catch (\Throwable $e) {
                report($e);

                return back()
                    ->withInput($request->except(['password', 'password_confirmation']))
                    ->withErrors(['avatar' => self::UPLOAD_ERROR]);
            }
        }

        try {
            DB::transaction(function () use ($validated, $avatarPath) {
                // New accounts start as Active (column default).
                $user = User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'phone' => $validated['phone'] ?? null,
                    'password' => $validated['password'],
                    'role' => $validated['role'],
                ]);

                // New staff start with the default access. An admin can change it later.
                if ($validated['role'] === 'staff') {
                    $user->forceFill(['permissions' => array_values(array_filter(config('permissions.staff_defaults'), auth()->user()->hasPermission(...)))])->save();
                }

                if ($validated['role'] !== 'citizen') {
                    $user->employeeProfile()->create([
                        'employee_id' => $validated['employee_id'],
                        'employment_type' => $validated['employment_type'],
                        'department' => $validated['department'],
                        'position' => $validated['position'],
                        'office' => $validated['office'] ?? null,
                        'date_hired' => $validated['date_hired'] ?? null,
                        'hire_year' => $validated['hire_year'] ?? null,
                        'photo_path' => $avatarPath,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            $this->avatars->delete($avatarPath);

            throw $e;
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'The account was created successfully.');
    }

    /**
     * Update an account (staff, admin or citizen).
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->isStaff()) {
            abort_if($user->isAdmin() || $request->input('role') !== $user->role, 403);
            if ($user->isStaff() && ! $request->user()->is($user)) {
                abort_if($request->filled('password') || $request->input('email') !== $user->email, 403);
            }
        }

        $issued = $user->hasBarangayCredentials();
        $citizenProfile = $user->isCitizen() ? $user->citizenProfile : null;
        $request->merge(['edit_user_id' => $user->id]);
        $currentPhone = $issued ? $citizenProfile?->contact_phone : $user->phone;
        if ($request->has('phone')) {
            $request->merge(['phone' => Phone::forValidation($request->input('phone'), $currentPhone)]);
        }

        // Named error bag so the Edit popup (not the Create popup) reopens on errors.
        $validated = $request->validateWithBag('updateUser', [
            'name' => ['required', 'string', 'max:255'],
            'email' => $issued ? ['nullable', 'email', 'max:254'] : [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'role' => ['required', Rule::in($user->role === 'citizen' ? ['citizen'] : ['staff', 'admin'])],
            'employment_type' => ['required_if:role,staff,admin', 'nullable', Rule::in(array_keys(self::EMPLOYMENT_TYPES))],
            'department' => ['required_if:role,staff,admin', 'nullable', 'string', 'max:255'],
            'position' => ['required_if:role,staff,admin', 'nullable', 'string', 'max:255'],
            'phone' => $issued ? ['nullable', Phone::rule($currentPhone)]
                : ['bail', 'nullable', Phone::rule($currentPhone), Rule::unique('users', 'phone')->ignore($user->id)],
            'office' => ['nullable', 'string', 'max:255'],
            'date_hired' => ['nullable', 'date', 'before_or_equal:today'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
            // Leave blank to keep the current password.
            'password' => $issued ? ['prohibited'] : [
                'nullable',
                'string',
                'confirmed',
                'max:16',
                Password::min(8)->mixedCase()->numbers()->symbols()->uncompromised(),
            ],
        ]);

        $validated = $this->otherValues($validated, $request);

        // Citizen details (saved to citizen_profiles)
        $requiredProfileField = fn (string $field): string => ! $issued || filled($citizenProfile?->$field) ? 'required' : 'nullable';
        $citizen = ! $citizenProfile ? [] : $request->validateWithBag('updateUser', [
            'civil_status' => [$requiredProfileField('civil_status'), Rule::in(['Single', 'Married', 'Widowed', 'Separated', 'Divorced'])],
            'religion' => ['nullable', 'max:100'],
            'occupation' => ['nullable', 'max:255'],
            'house_number' => ['nullable', 'max:50'],
            'barangay' => [$requiredProfileField('barangay'), 'max:255'],
            'city_municipality' => [$requiredProfileField('city_municipality'), 'max:255'],
            'province' => [$requiredProfileField('province'), 'max:255'],
            'zip_code' => [$requiredProfileField('zip_code'), 'max:10'],
        ], ['phone.regex' => 'Enter a valid phone number.']);

        $roleChanged = $validated['role'] !== $user->role;

        if ($roleChanged) {
            if ($request->user()->is($user)) {
                return back()
                    ->withInput()
                    ->withErrors(['role' => 'You cannot change your own role.'], 'updateUser');
            }

            if ($user->role === 'admin' && $this->adminCount() <= 1) {
                return back()
                    ->withInput()
                    ->withErrors(['role' => 'The last administrator cannot be demoted.'], 'updateUser');
            }
        }

        // Photo (staff/admin only): upload the new one first, remove the old one after the save succeeded.
        $isEmployee = $validated['role'] !== 'citizen';
        $oldAvatar = $user->employeeProfile?->photo_path;
        $newAvatar = null;

        if ($isEmployee && $request->hasFile('avatar')) {
            try {
                $newAvatar = $this->avatars->upload($request->file('avatar'), self::PHOTO_FOLDER);
            } catch (\Throwable $e) {
                report($e);

                return back()->withInput()->withErrors(['avatar' => self::UPLOAD_ERROR], 'updateUser');
            }
        }

        $removeAvatar = $isEmployee && ! $newAvatar && $request->boolean('remove_avatar');

        try {
            DB::transaction(function () use ($validated, $citizen, $citizenProfile, $user, $issued, $roleChanged, $isEmployee, $newAvatar, $removeAvatar) {
                $attributes = [
                    'name' => $validated['name'],
                    'role' => $validated['role'],
                ];

                if (! $issued) {
                    $attributes['email'] = $validated['email'];
                    if ($attributes['email'] !== $user->email) {
                        $attributes['email_verified_at'] = null;
                    }
                    if (array_key_exists('phone', $validated) && $validated['phone'] !== $user->phone) {
                        $attributes['phone'] = $validated['phone'];
                        $attributes['phone_verified_at'] = null;
                    }
                }

                if (! empty($validated['password'])) {
                    $attributes['password'] = $validated['password'];
                }

                $user->update($attributes);

                if ($roleChanged) {
                    // Staff get the default access; admins don't use the permission list.
                    $user->forceFill([
                        'permissions' => $validated['role'] === 'staff'
                            ? config('permissions.staff_defaults')
                            : null,
                    ])->save();
                }

                if ($isEmployee) {
                    $profile = [
                        'employment_type' => $validated['employment_type'],
                        'department' => $validated['department'],
                        'position' => $validated['position'],
                        'office' => $validated['office'] ?? null,
                        'date_hired' => $validated['date_hired'] ?? null,
                    ];

                    if (filled($profile['date_hired'])) {
                        $profile['hire_year'] = null;
                    }

                    if ($newAvatar) {
                        $profile['photo_path'] = $newAvatar;
                    } elseif ($removeAvatar) {
                        $profile['photo_path'] = null;
                    }

                    $user->employeeProfile()->updateOrCreate(['user_id' => $user->id], $profile);
                }

                if ($citizenProfile) {
                    $profile = $user->citizenProfile()->whereKey($citizenProfile->id)->lockForUpdate()->first();
                    if (! $profile) {
                        throw new \RuntimeException('Resident profile changed during the account update.');
                    }

                    if ($issued) {
                        foreach (['email', 'phone'] as $contact) {
                            if (array_key_exists($contact, $validated)) {
                                $citizen['contact_'.$contact] = $validated[$contact];
                            }
                        }
                        $profile->fill($citizen + ['full_name' => $validated['name']]);
                        if ($profile->isDirty(['house_number', 'barangay', 'city_municipality', 'province', 'zip_code'])) {
                            $profile->address = $profile->full_address;
                        }
                        $profile->save();

                        return;
                    }

                    // Same address format as the citizen's own profile page
                    $citizen['address'] = implode(', ', array_filter([
                        $citizen['house_number'] ?? null,
                        $citizen['barangay'],
                        $citizen['city_municipality'],
                        $citizen['province'],
                        $citizen['zip_code'],
                    ]));

                    $profile->update($citizen + ['full_name' => $validated['name']]);
                }
            });
        } catch (\Throwable $e) {
            $this->avatars->delete($newAvatar);

            throw $e;
        }

        if ($newAvatar || $removeAvatar) {
            $this->avatars->delete($oldAvatar);
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'The account was updated successfully.');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        abort_if($request->user()->isStaff() && $user->isAdmin(), 403);
        $request->merge(['status_user_id' => $user->id]);

        $validated = $request->validateWithBag('updateUserStatus', [
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
        ]);

        if ($request->user()->is($user) && $validated['status'] !== 'active') {
            return back()
                ->withInput()
                ->with('error', 'You cannot deactivate or suspend your own account.')
                ->withErrors(['status' => 'You cannot deactivate or suspend your own account.'], 'updateUserStatus');
        }

        DB::transaction(function () use ($request, $user, $validated): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if($request->user()->isStaff() && ($locked->isAdmin() || ($locked->isStaff() && $locked->isSelfDeactivated())), 403);
            $locked->status = $validated['status'];
            if ($locked->isDirty('status')) {
                $locked->deactivated_at = null;
            }
            $locked->save();
        });

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'The account status was updated successfully.');
    }

    /**
     * Delete an account.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back(fallback: route('admin.users.index'))
                ->with('error', 'You cannot delete your own account.');
        }

        if ($user->role === 'admin' && $this->adminCount() <= 1) {
            return back(fallback: route('admin.users.index'))
                ->with('error', 'The last administrator cannot be deleted.');
        }

        // Remember the photos before the profiles are deleted.
        $photos = [$user->employeeProfile?->photo_path, $user->citizenProfile?->photo_path];

        try {
            $deleted = DB::transaction(function () use ($user): bool {
                // Issued permits must stay available for QR verification and blockchain records.
                if (ServiceRequest::query()
                    ->where('user_id', $user->id)
                    ->whereHas('issuedDocuments')
                    ->exists()
                ) {
                    return false;
                }

                $user->employeeProfile()->delete();
                if ($profile = $user->citizenProfile) {
                    $profile->forceFill([
                        'full_name' => $profile->full_name ?: $user->name,
                        'user_id' => null,
                        'photo_path' => null,
                    ])->save();
                }
                $user->delete();

                return true;
            });
        } catch (QueryException $e) {
            report($e);

            return back(fallback: route('admin.users.index'))
                ->with('error', 'This account still has related records (requests, tickets, etc.), so it cannot be deleted yet.');
        }

        if (! $deleted) {
            return back(fallback: route('admin.users.index'))
                ->with('error', 'This user has issued permits and cannot be deleted. Issued permits must be preserved for QR verification and blockchain records.');
        }

        foreach ($photos as $photo) {
            $this->avatars->delete($photo);
        }

        return back(fallback: route('admin.users.index'))
            ->with('success', 'User deleted successfully.');
    }

    public function permissions(User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);

        return redirect()->route('admin.users.index');
    }

    public function updatePermissions(Request $request, User $user): RedirectResponse
    {
        abort_if($request->user()->is($user), 403);

        abort_unless($user->isStaff(), 404);

        // Named error bag so the Permissions popup (not the Create popup) reopens on errors.
        $data = $request->validateWithBag('updatePermissions', [
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(array_keys(array_merge(config('permissions.list'), ...array_values(config('permissions.actions')))))],
        ]);

        DB::transaction(function () use ($request, $user, $data) {
            $accounts = User::whereKey([$user->id, $request->user()->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $accounts->get($request->user()->id);
            $user = $accounts->get($user->id);
            abort_unless($user?->isStaff() && $actor?->hasPermission('users.manage-permissions'), 403);

            $selected = array_unique($data['permissions'] ?? []);
            foreach ($selected as $permission) {
                abort_unless($actor->hasPermission($permission), 403);
            }

            foreach (config('permissions.actions') as $module => $actions) {
                if (
                    array_intersect(array_keys($actions), $selected)
                    && ! in_array($module, $selected, true)
                ) {
                    throw ValidationException::withMessages([
                        'permissions' => 'Select the module View permission before assigning its actions.',
                    ])->errorBag('updatePermissions');
                }
            }

            // Preserve grants outside this manager's authority unless their parent View is removed.
            $retained = array_filter($user->permissions ?? [], fn ($key) => ! $actor->hasPermission($key));
            $grants = array_unique(array_merge($selected, $retained));
            foreach (config('permissions.actions') as $module => $actions) {
                if (! in_array($module, $grants, true)) {
                    $grants = array_diff($grants, array_keys($actions));
                }
            }
            $user->forceFill(['permissions' => array_values($grants)])->save();
        });

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'The staff permissions were updated.');
    }

    private function adminCount(): int
    {
        return User::where('role', 'admin')->count();
    }

    // "Others" picked: save the typed text instead of the word "others"
    private function otherValues(array $validated, Request $request): array
    {
        foreach (['department', 'position', 'office'] as $field) {
            if (($validated[$field] ?? null) === 'others' && filled($request->input($field.'_other'))) {
                $validated[$field] = trim($request->input($field.'_other'));
            }
        }

        return $validated;
    }

    // Next free ID for this year, e.g. BSLCNPH-2026-0001
    private function nextEmployeeId(): string
    {
        $prefix = 'BSLCNPH-'.now()->year.'-';
        $last = EmployeeProfile::where('employee_id', 'like', $prefix.'%')->max('employee_id');
        $next = $last ? (int) substr($last, -4) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
