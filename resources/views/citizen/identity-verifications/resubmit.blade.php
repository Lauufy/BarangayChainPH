@extends('layouts.citizen')
@section('title', 'Identity resubmission required')
@section('content')
    @php($revision = collect($verification->revision_history)->last())
    <form class="mx-auto max-w-xl space-y-4 rounded border p-6" method="POST" enctype="multipart/form-data"
        action="{{ route('citizen.identity-verification.resubmit', $verification) }}">
        @csrf
        <h1 class="text-xl font-semibold">Identity resubmission required</h1>
        <p>{{ $revision['reason'] }}</p>
        @foreach ($revision['items'] as $key)
            <label class="block">{{ \App\Models\IdentityVerification::EVIDENCE[$key] }}
                <input required type="file" name="files[{{ $key }}]">
            </label>
        @endforeach
        @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        <button class="rounded border px-4 py-2">Submit replacements</button>
    </form>
@endsection
