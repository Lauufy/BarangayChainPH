<?php

namespace App\Exports;

use App\Exports\Contracts\AdminExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CitizensExport implements AdminExport
{
    public function __construct(private UsersExport $usersExport) {}

    public function filename(): string
    {
        return 'citizen-accounts';
    }

    public function filterRules(): array
    {
        return [
            'scope' => ['required', 'in:all,date'],
            'date' => ['exclude_unless:scope,date', 'required_if:scope,date', 'date_format:Y-m-d', 'after_or_equal:0001-01-02'],
        ];
    }

    public function headings(): array
    {
        return ['Resident ID', 'Name', 'Email', 'Phone', 'Account Status', 'Date Created (PHT)'];
    }

    public function query(Request $request): Builder
    {
        $query = $this->usersExport->queryForTab('citizens')->withOnly('citizenProfile');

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
        if (! $model instanceof User) {
            throw new InvalidArgumentException('Citizen account exports require User models.');
        }

        $createdAt = $model->getRawOriginal('created_at');

        return [
            $model->citizenProfile?->resident_number,
            $model->name,
            $model->email,
            $model->phone,
            ucfirst($model->status ?? ''),
            $createdAt === null ? null : CarbonImmutable::parse($createdAt, config('app.timezone'))->setTimezone('Asia/Manila')->format('Y-m-d'),
        ];
    }
}
