@extends('layouts.admin')

@section('title', 'Resident Profile')

@section('content')
    <div class="admin-module space-y-5">
        <x-admin.page-header title="Resident Profile" text="{{ $resident->resident_number }}" />
        <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)]">
            <section class="rounded-xl border border-(--gray-200) bg-(--white) p-5 shadow-sm dark:border-white/10 dark:bg-(--blue-850)">
                <h2 class="mb-4 text-lg font-semibold text-(--gray-900) dark:text-white">Resident Details</h2>
                @if (auth()->user()->hasPermission('residents.update'))
                    <form method="POST" action="{{ route('admin.residents.update', $resident) }}" class="space-y-4">
                        @csrf @method('PATCH')
                        <x-form.input light name="full_name" label="Full name" required :value="$resident->full_name ?: $resident->user?->name" />
                        <x-form.input light name="date_of_birth" label="Date of birth" type="date" required :value="$resident->date_of_birth?->format('Y-m-d')" />
                        <x-form.input light name="gender" label="Gender" type="select" required :options="['Male' => 'Male', 'Female' => 'Female']" :value="$resident->gender" />
                        <x-form.input light name="civil_status" label="Civil status" type="select" required :options="array_combine(['Single', 'Married', 'Widowed', 'Separated', 'Divorced'], ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'])" :value="$resident->civil_status" />
                        <x-form.input light name="nationality" label="Nationality" required :value="$resident->nationality" />
                        <x-form.input light name="place_of_birth" label="Place of birth" required :value="$resident->place_of_birth" />
                        <x-form.input light name="barangay" label="Barangay" required :value="$resident->barangay" />
                        <x-form.input light name="city_municipality" label="City / municipality" required :value="$resident->city_municipality" />
                        <x-form.input light name="province" label="Province" required :value="$resident->province" />
                        <x-form.input light name="zip_code" label="ZIP code" required :value="$resident->zip_code" />
                        <x-form.input light name="house_number" label="House / unit number" :value="$resident->house_number" />
                        <x-form.input light name="street" label="Street" :value="$resident->street" />
                        <x-form.input light name="religion" label="Religion (optional)" :value="$resident->religion" />
                        <x-form.input light name="occupation" label="Occupation (optional)" :value="$resident->occupation" />
                        <x-form.input light name="contact_phone" label="Phone (optional)" type="tel" :value="$resident->contact_phone" />
                        <x-form.input light name="contact_email" label="Email (optional)" type="email" :value="$resident->contact_email" />
                        <p class="text-xs text-slate-500">Contact information is encrypted in the database.</p>
                        <x-form.button color="#1F3F7A" hoverColor="#173266" type="submit" loading-text="Saving...">Save Changes</x-form.button>
                    </form>
                @else
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <dt class="text-slate-500">Name</dt><dd>{{ $resident->full_name ?: $resident->user?->name }}</dd>
                        <dt class="text-slate-500">Birth date</dt><dd>{{ $resident->date_of_birth?->format('M j, Y') ?? '—' }}</dd>
                        <dt class="text-slate-500">Barangay</dt><dd>{{ $resident->barangay ?: '—' }}</dd>
                    </dl>
                @endif
                <dl class="mt-5 grid grid-cols-2 gap-3 border-t border-slate-200 pt-4 text-sm dark:border-slate-700">
                    <dt class="text-slate-500">Resident ID</dt><dd>{{ $resident->resident_number }}</dd>
                    <dt class="text-slate-500">Online account</dt><dd>{{ $resident->user?->name ?? 'Not linked' }}</dd>
                    <dt class="text-slate-500">Identity status</dt><dd class="capitalize">{{ str_replace('_', ' ', $resident->identityStatus()) }}</dd>
                    <dt class="text-slate-500">Registered</dt><dd>{{ $resident->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '—' }}</dd>
                </dl>
            </section>

            <section class="rounded-xl border border-(--gray-200) bg-(--white) p-5 shadow-sm dark:border-white/10 dark:bg-(--blue-850)">
                <h2 class="mb-4 text-lg font-semibold text-(--gray-900) dark:text-white">Application History</h2>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[560px] text-left text-sm">
                        <thead class="text-xs uppercase tracking-wide text-slate-500"><tr><th class="py-2 pr-3">Reference</th><th class="py-2 pr-3">Service</th><th class="py-2 pr-3">Status</th><th class="py-2">Submitted</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($applications as $application)
                                <tr>
                                    <td class="whitespace-nowrap py-3 pr-3">{{ $application->reference_number }}</td>
                                    <td class="py-3 pr-3">{{ $application->serviceTitle() }}</td>
                                    <td class="py-3 pr-3">
                                        <x-tables.badge status :variant="match ($application->status) {
                                            'pending', 'resubmission_required' => 'warning',
                                            'processing' => 'info',
                                            'approved' => 'success',
                                            'rejected' => 'danger',
                                            default => 'neutral',
                                        }">
                                            {{ str_replace('_', ' ', $application->status) }}
                                        </x-tables.badge>
                                    </td>
                                    <td class="whitespace-nowrap py-3">{{ $application->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-8 text-center text-slate-500">No linked applications.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-4">{{ $applications->links() }}</div>
            </section>
        </div>
    </div>
@endsection
