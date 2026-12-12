@extends('layouts.permit-verification')

@section('title', 'Upload a permit')

@section('content')

    <div class="mx-auto mb-6 w-fit max-w-full sm:mb-8">
        <h1 class="text-center text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl lg:text-5xl dark:text-white">
            Verify Permit Authenticity
        </h1>
        <p
            class="mt-3 w-0 min-w-full text-justify text-sm text-slate-600 [text-align-last:center] sm:text-base dark:text-slate-400">
            Validate Barangay San Luis clearances and business permits against our immutable
            ledger hash to detect tampering or unauthorized edits.
        </p>
    </div>

    <form method="POST" action="{{ route('permits.verify.upload') }}" enctype="multipart/form-data"
        class="space-y-6 rounded-xl border border-slate-200 bg-white p-5 sm:p-7 dark:border-slate-800 dark:bg-slate-900">
        @csrf

        {{-- Permit number / QR reference --}}
        <x-form.input name="ref" id="ref" label="Permit number or QR reference" type="text" :value="$reference"
            :light="true" :use-old="false" required maxlength="64" :readonly="\Illuminate\Support\Str::isUuid($reference)" :aria-invalid="isset($fieldErrors['ref']) ? 'true' : null"
            :aria-describedby="'ref-help' . (isset($fieldErrors['ref']) ? ' ref-error' : '')">
            <p id="ref-help" class="mt-2 text-sm text-slate-600 dark:text-slate-300">Enter the Permit Number printed on
                the document. Older permits may label it Document Number or show a BRGY reference number.</p>
            @if (isset($fieldErrors['ref']))
                <p id="ref-error" role="alert" class="mt-1 text-sm font-medium text-red-800 dark:text-red-300">
                    {{ $fieldErrors['ref'][0] }}</p>
            @endif
        </x-form.input>

        {{-- Permit file --}}
        <div class="space-y-2">
            <x-form.upload-docu name="permit" id="permit" label="Permit file"
                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" :maxMb="10"
                text="Choose a file or drop it here" compact :preview-pdf="true" required :aria-invalid="isset($fieldErrors['permit']) ? 'true' : null"
                :aria-describedby="'permit-help' . (isset($fieldErrors['permit']) ? ' permit-error' : '')" />
            <p id="permit-help" class="text-sm text-slate-600 dark:text-slate-300">Use the original PDF. JPEG and PNG scans
                can be checked for field differences.</p>
            @if (isset($fieldErrors['permit']))
                <p id="permit-error" role="alert" class="text-sm font-medium text-red-800 dark:text-red-300">
                    {{ $fieldErrors['permit'][0] }}</p>
            @endif
        </div>

        <div class="flex justify-end">
            <x-form.button type="submit" color="#17325c" hover-color="#244778" loading-text="Verifying..."
                class="w-full">
                Verify Document
            </x-form.button>
        </div>
    </form>
@endsection
