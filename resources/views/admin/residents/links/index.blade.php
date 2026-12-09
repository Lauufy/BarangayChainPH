@extends('layouts.admin')

@section('title', 'Resident Link Requests')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Resident Link Requests" text="Review requests to connect citizen accounts to on-site resident records." />
        <x-tables.card :paginator="$links" :searchable="false" :per-page-options="[]">
            <x-tables.table :heads="['Request', 'Citizen account', 'Status', 'Submitted', 'Actions']" :empty="$links->isEmpty()" message="No link requests yet.">
                @foreach ($links as $link)
                    <x-tables.row>
                        <td>#{{ $link->id }}</td>
                        <td>{{ $link->user?->name ?? 'Account unavailable' }}</td>
                        <td>
                            <x-tables.badge status :variant="match ($link->status) {'approved' => 'success', 'rejected' => 'danger', default => 'warning'}">
                                @if ($link->status === 'pending')
                                    {{ $link->user?->isIdentityVerified() ? 'Pending staff review' : 'Pending identity verification' }}
                                @else
                                    {{ ucfirst($link->status) }}
                                @endif
                            </x-tables.badge>
                        </td>
                        <td>{{ $link->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td>
                        <td><x-tables.action label="Review" icon="file-search" :href="route('admin.residents.links.show', $link)" /></td>
                    </x-tables.row>
                @endforeach
            </x-tables.table>
        </x-tables.card>
    </div>
@endsection

