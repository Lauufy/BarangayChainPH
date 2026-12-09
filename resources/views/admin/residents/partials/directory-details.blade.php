@php
    $staff = auth()->user();
    $verified = $resident->identityStatus() === 'verified';
    $canIssue = $staff->hasPermission('residents.issue-sign-in') && $resident->canIssueSignInDetails();
@endphp

<x-admin.modal id="residentDirectoryDetailsModal" title="Record details" :subtitle="$resident->resident_number" :open="true">
    <div class="space-y-5 p-5">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            @foreach ([
                'Name' => $resident->full_name ?: $resident->user?->name,
                'Birth date' => $resident->date_of_birth?->format('M j, Y'),
                'Address' => $resident->address ?: $resident->full_address,
                'Contact phone' => $resident->contact_phone ?: $resident->user?->phone,
                'Contact email' => $resident->contact_email ?: $resident->user?->email,
                'Identity status' => ucfirst(str_replace('_', ' ', $resident->identityStatus())),
                'Verified by' => $resident->latestIdentityVerification?->reviewer?->name,
                'Verified on' => $resident->latestIdentityVerification?->reviewed_at?->timezone('Asia/Manila')->format('M j, Y g:i A'),
            ] as $label => $value)
                <div>
                    <dt class="font-semibold">{{ $label }}</dt>
                    <dd class="mt-1 break-words">{{ $value ?: '—' }}</dd>
                </div>
            @endforeach
        </dl>
        <section aria-label="Application history">
            <h3 class="font-semibold">Application History</h3>
            <ul class="mt-2 space-y-2 text-sm">
                @forelse ($applications as $application)
                    <li>{{ $application->reference_number }} · {{ $application->serviceTitle() }} · {{ ucfirst(str_replace('_', ' ', $application->status)) }}</li>
                @empty
                    <li>No linked applications.</li>
                @endforelse
            </ul>
            <div class="mt-3">{{ $applications->links() }}</div>
        </section>
    </div>
    <x-slot:footer>
        <div class="flex flex-wrap justify-end gap-3 text-sm font-semibold">
            @if (!$verified && $staff->hasPermission('residents.verify-in-person') && $resident->canVerifyInPerson())
                <a class="self-center underline" href="{{ $resident->directoryUrl($staff, ['take_photo' => $resident->id]) }}">Take Resident Photo</a>
            @endif
            @if ($canIssue)
                <x-form.button color="blue" data-modal-open="issueResidentSignInModal">Issue Sign-In Details</x-form.button>
            @endif
        </div>
    </x-slot:footer>
</x-admin.modal>

@if ($canIssue)
    @include('admin.residents.partials.issue-sign-in')
@endif
