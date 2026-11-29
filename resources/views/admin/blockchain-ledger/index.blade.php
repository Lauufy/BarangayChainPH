@extends('layouts.admin')

@use('Illuminate\Support\Str')

@section('title', 'Blockchain Transaction Ledger')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Blockchain Transaction Ledger"
            text="Inspect blockchain transaction references and recorded document hashes." />

        @if ($fullPage)
            @include('admin.blockchain-ledger.partials.stats', $statsData)
            @include('admin.blockchain-ledger.partials.table', $tableData)
        @else
            <x-lazy
                :url="route('admin.blockchain-ledger.sections.stats')"
                :fallback-url="route('admin.blockchain-ledger.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="load"
                skeleton="stat"
                :stat-count="5"
                stat-grid="grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5"
                scope="blockchain-ledger"
            />
            <x-lazy
                :url="route('admin.blockchain-ledger.sections.table', request()->query())"
                :fallback-url="route('admin.blockchain-ledger.index', array_merge(request()->query(), ['full' => 1]))"
                trigger="visible"
                skeleton="table"
                :rows="10"
                :cols="6"
                scope="blockchain-ledger"
            />
        @endif

        <p class="text-xs leading-5 text-slate-500">
            Transaction details come from the records saved when each permit was written to the blockchain.
            Open a transaction link to check it on the public explorer.
        </p>
    </div>
@endsection