@extends('layouts.citizen')

@section('title', 'My Documents')

@section('content')
    <div class="space-y-6">

        {{-- Header --}}
        <header class="space-y-1 border-b border-(--gray-200) pb-2 dark:border-(--gray-700)">
            <h1 class="text-2xl font-bold tracking-tight text-(--blue-900) sm:text-3xl dark:text-(--celadon-500)">
                My documents
            </h1>
            <p class="text-xs text-(--gray-600) sm:text-sm dark:text-(--gray-300)">
                View barangay documents issued to you and their verification details.
            </p>
        </header>

        {{-- Documents table --}}
        @if ($fullPage)
            @include('citizen.documents.partials.table')
        @else
            <x-lazy
                :url="route('citizen.documents.sections.table', request()->query())"
                :fallback-url="route('citizen.documents', [...request()->query(), 'full' => 1])"
                trigger="visible"
                skeleton="table"
                :rows="10"
                :cols="5"
                scope="citizen-documents" />
        @endif

        {{-- Notice --}}
        <x-partials.citizen-notice type="blue" title="No requests yet?" button-text="Request a Document"
            :url="route('citizen.services')">
            You have not requested any documents. Request a barangay document and the Barangay San Luis Office
            will process it. You can track its status and download it from this page once it's ready.
        </x-partials.citizen-notice>
    </div>

    @include('citizen.applications.partials.payment-dialog')
    {{-- Document preview modal --}}
    <x-admin.modal id="citizen-document-preview" title="View Document" size="max-w-2xl">
        <div data-document-loading role="status" class="flex items-center justify-center gap-2 px-5 py-12 text-sm">
            <x-loading-indicator />
            Loading document…
        </div>

        <div data-document-content></div>

        <x-slot:footer>
            <div class="space-y-2">
                <p data-document-error role="alert" class="text-sm text-rose-700 dark:text-rose-300" hidden></p>

                <div class="flex items-center justify-end gap-2 sm:gap-3">
                    <p data-document-status role="status"
                        class="min-w-0 flex-1 text-xs font-semibold text-slate-700 dark:text-slate-300" hidden></p>

                    <x-form.button color="red" data-modal-close
                        class="min-h-11 min-w-18 shrink-0 border border-rose-500 bg-transparent! px-3! py-2! text-xs! text-rose-700! hover:bg-rose-50! sm:min-w-24 dark:text-rose-300! dark:hover:bg-rose-950!">
                        Cancel
                    </x-form.button>

                    <form data-document-download method="POST" hidden>
                        @csrf
                        <input type="hidden" name="document_uuid">

                        <x-form.button type="submit" loading-text="Downloading PDF…" disabled
                            class="min-h-11 min-w-22 bg-(--blue-850) px-3! py-2! text-xs! text-(--celadon-500) hover:bg-(--blue-800)! sm:min-w-28 dark:bg-(--celadon-500) dark:text-(--blue-900) dark:hover:bg-(--celadon-600)!">
                            Download PDF
                        </x-form.button>
                    </form>
                </div>
            </div>
        </x-slot:footer>
    </x-admin.modal>

    <x-admin.modal id="citizen-document-reissue" title="Request Reissue" size="max-w-xl"
        :close-on-backdrop="false" trap-focus>
        <form id="citizen-reissue-form" method="POST" enctype="multipart/form-data" novalidate
            class="space-y-4 px-5 py-4 sm:px-6">
            @csrf
            <dl class="grid grid-cols-2 gap-3 rounded-lg bg-slate-100 p-3 text-sm dark:bg-white/5">
                @foreach (['name' => 'Document name', 'reference' => 'Reference number', 'number' => 'Document number', 'issued' => 'Issue date', 'expiry' => 'Expiry date'] as $key => $label)
                    <div @class(['min-w-0', 'col-span-full' => $key === 'name'])>
                        <dt class="text-xs text-slate-600 dark:text-slate-300">{{ $label }}</dt>
                        <dd data-reissue-detail="{{ $key }}" class="break-words font-semibold"></dd>
                    </div>
                @endforeach
            </dl>

            <p data-reissue-message role="alert" class="text-sm text-rose-700 dark:text-rose-300" hidden></p>
            @foreach ([
                'contact_number' => 'Contact number',
                'address' => 'Current address',
                'purpose' => 'Purpose',
                'other_purpose' => 'Specify purpose',
                'reissue_reason' => 'Reason for reissue',
                'requirements.reissue_support' => 'Supporting file (optional)',
                'agree_truth' => 'I confirm that the information in this request is correct.',
            ] as $field => $label)
                <div @if ($field === 'other_purpose') data-reissue-other hidden @endif>
                    @switch($field)
                        @case('contact_number')
                            <x-form.input :name="$field" :label="$label" type="tel" autocomplete="tel" light required :use-old="false" />
                            @break
                        @case('purpose')
                            <x-form.input :name="$field" :label="$label" type="select" light required :use-old="false" />
                            @break
                        @case('reissue_reason')
                            <x-form.input :name="$field" :label="$label" type="textarea" rows="3" maxlength="1000" light required :use-old="false" />
                            @break
                        @case('requirements.reissue_support')
                            <x-form.upload-docu id="reissue-support" name="requirements[reissue_support]" :label="$label" compact />
                            @break
                        @case('agree_truth')
                            <x-form.checkbox :name="$field" required>{{ $label }}</x-form.checkbox>
                            @break
                        @default
                            <x-form.input :name="$field" :label="$label" maxlength="500" light required :use-old="false" />
                    @endswitch
                    <p data-reissue-error="{{ $field }}" id="reissue-error-{{ $loop->index }}"
                        class="mt-1 text-xs font-medium text-rose-700 dark:text-rose-300" hidden></p>
                </div>
            @endforeach
        </form>

        <x-slot:footer>
            <div class="flex justify-end gap-2">
                <x-form.button color="slate" data-modal-close>Cancel</x-form.button>
                <x-form.button type="submit" form="citizen-reissue-form" color="blue" loading-text="Submitting reissue…">
                    Submit
                </x-form.button>
            </div>
        </x-slot:footer>
    </x-admin.modal>
@endsection
