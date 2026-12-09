<?php

namespace App\Exports;

use App\Exports\Contracts\AdminExport;
use App\Models\CitizenProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;
use InvalidArgumentException;

class CitizensExport implements AdminExport
{
    public const SCOPES = [
        'all' => 'All Citizens',
        'registered' => 'All Registered Accounts',
        'date' => 'Selected Date',
    ];

    public function __construct(private UsersExport $usersExport) {}

    public function filename(): string
    {
        return 'citizen-accounts';
    }

    public function filterRules(): array
    {
        return [
            'scope' => ['required', 'in:'.implode(',', array_keys(self::SCOPES))],
            'date' => ['exclude_unless:scope,date', 'required_if:scope,date', 'date_format:Y-m-d', 'after_or_equal:0001-01-02'],
        ];
    }

    public function headings(): array
    {
        return ['Resident / Employee ID', 'Name', 'Email', 'Phone', 'Account Status', 'Date Created (PHT)', 'Role'];
    }

    public function query(Request $request): Builder
    {
        $tab = $request->query('scope') === 'all' ? 'citizens' : 'all';

        return $this->filterDate($this->usersExport->queryForTab($tab), $request);
    }

    public function rows(Request $request): LazyCollection
    {
        $accounts = $this->query($request)->reorder()->lazyByIdDesc(250);
        if ($request->query('scope') === 'registered' || ! $request->user()->hasPermission('residents.view')) {
            return $accounts->map($this->row(...));
        }

        $residents = CitizenProfile::query()->activeInRegistry()->whereNull('user_id')->with('latestIdentityVerification');

        return $accounts->concat($this->filterDate($residents, $request)->lazyByIdDesc(250))->map($this->row(...));
    }

    public function selection(array $filters): string
    {
        return isset($filters['date'])
            ? 'Created on '.$filters['date'].' (PHT)'
            : self::SCOPES[$filters['scope']];
    }

    private function filterDate(Builder $query, Request $request): Builder
    {
        if ($request->query('scope') === 'date') {
            $start = CarbonImmutable::parse($request->query('date'), 'Asia/Manila')->startOfDay();
            $storageTimezone = config('app.timezone');
            $query->where('created_at', '>=', $start->setTimezone($storageTimezone))
                ->where('created_at', '<', $start->addDay()->setTimezone($storageTimezone));
        }

        return $query;
    }

    public function row(Model $model): array
    {
        $createdAt = $model->getRawOriginal('created_at');
        $date = $createdAt === null ? null : CarbonImmutable::parse($createdAt, config('app.timezone'))->setTimezone('Asia/Manila')->format('Y-m-d');

        if ($model instanceof CitizenProfile) {
            return [
                $model->resident_number,
                $model->full_name ?: 'Resident',
                $model->contact_email,
                $model->contact_phone,
                $model->identityStatus() === 'verified' ? 'Sign-in details not issued' : 'No online account',
                $date,
                'Citizen',
            ];
        }

        if (! $model instanceof User) {
            throw new InvalidArgumentException('Directory exports require a user or resident profile.');
        }

        $resident = $model->citizenProfile;
        $issued = $model->hasBarangayCredentials();

        return [
            $resident?->resident_number ?? $model->employeeProfile?->employee_id,
            $model->name,
            $issued ? $resident?->contact_email : $model->email,
            $issued ? $resident?->contact_phone : ($model->phone ?: $resident?->contact_phone),
            ucfirst($model->status ?? ''),
            $date,
            $model->role === 'staff' ? 'Employee' : ucfirst($model->role),
        ];
    }
}
