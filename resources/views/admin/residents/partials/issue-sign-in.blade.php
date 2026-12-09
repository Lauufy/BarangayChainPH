<form id="issueResidentSignInForm" method="POST" action="{{ $resident ? route('admin.residents.issue-sign-in', $resident) : '#' }}">
    @csrf
    @if (!$resident)
        <input type="hidden" name="from_directory" value="1">
    @endif
    <input type="hidden" name="verification_version" value="{{ $resident?->inPersonVerificationVersion() }}">

    <x-admin.modal id="issueResidentSignInModal" title="Issue Sign-In Details" size="max-w-md">
        <p class="p-5 text-sm">
            Create a barangay account for <strong data-issue-resident-name>{{ $resident?->full_name }}</strong>.
            The temporary password appears once. Give it directly to the resident.
        </p>
        <x-slot:footer>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" class="rounded-md border border-current/25 px-4 py-2.5 text-sm font-semibold" data-modal-close>Cancel</button>
                <x-form.button type="submit" color="blue" loading-text="Issuing sign-in details...">Issue Sign-In Details</x-form.button>
            </div>
        </x-slot:footer>
    </x-admin.modal>
</form>
