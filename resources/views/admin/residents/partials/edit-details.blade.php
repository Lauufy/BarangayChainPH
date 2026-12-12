<form method="POST" action="{{ $resident ? route('admin.residents.update', $resident) : '#' }}" data-resident-edit-form>
    @csrf
    @method('PATCH')
    <input type="hidden" name="inline_resident_edit" value="{{ old('inline_resident_edit', '') }}">
    @if ($resident && request()->boolean('return_to_walk_in') && auth()->user()->hasPermission('permits.walk-in'))
        <input type="hidden" name="return_to_walk_in" value="1">
    @endif
    <x-admin.modal id="editResidentDetailsModal" title="Edit Resident Details" subtitle="Update contact information and profile details."
        :open="isset($resident)" :close-on-backdrop="false">
        <div class="space-y-6 p-6">
            <div data-resident-edit-errors><x-feedbacks.form-errors bag="editResident" /></div>
            <x-admin.edit-section label="Account">
                <x-form.input light id="resident-edit-full_name" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="full_name" label="Full name" required :value="$resident?->full_name ?: $resident?->user?->name" />
                <x-form.input light id="resident-edit-contact_email" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="contact_email" label="Email address (optional)" type="email" :value="$resident?->contact_email" />
                <x-form.input light id="resident-edit-role" name="display_role" label="Role" readonly raised :use-old="false" value="Citizen" />
                <x-form.input light id="resident-edit-contact_phone" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="contact_phone" label="Mobile number (optional)" type="tel" prefix="+63" :value="$resident?->contact_phone" :phone-original="$resident?->contact_phone" />
            </x-admin.edit-section>

            <x-admin.edit-section label="Citizen Details"
                :data-address-group="$errors->hasBag('editResident') ? 'restore' : ($resident ? 'auto' : 'manual')"
                :data-address-defaults="json_encode(config('app.resident_address_defaults', []))">
                <x-form.input light id="resident-edit-number" name="display_resident_id" label="Resident ID"
                    readonly raised :use-old="false" :value="$resident?->resident_number" />
                <x-form.input light id="resident-edit-civil_status" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="civil_status" label="Civil status" type="select" required :options="array_combine(['Single', 'Married', 'Widowed', 'Separated', 'Divorced'], ['Single', 'Married', 'Widowed', 'Separated', 'Divorced'])" :value="$resident?->civil_status" />
                <x-form.input light id="resident-edit-religion" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="religion" label="Religion (optional)" :value="$resident?->religion" />
                <x-form.input light id="resident-edit-occupation" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="occupation" label="Occupation (optional)" :value="$resident?->occupation" />
                <x-form.input light id="resident-edit-house_number" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="house_number" label="House / unit number" :value="$resident?->house_number" />
                <x-form.input light id="resident-edit-province" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="province" label="Province" required type="select" data-address="province" :value="$resident?->province" />
                <x-form.input light id="resident-edit-city_municipality" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="city_municipality" label="City / municipality" required type="select" data-address="city" :value="$resident?->city_municipality" />
                <x-form.input light id="resident-edit-barangay" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="barangay" label="Barangay" required type="select" data-address="barangay" :value="$resident?->barangay" />
                <x-form.input light id="resident-edit-zip_code" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="zip_code" label="ZIP code" required :value="$resident?->zip_code" />
                <x-form.input light id="resident-edit-street" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="street" label="Street" :value="$resident?->street" />
                <x-form.input light id="resident-edit-date_of_birth" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="date_of_birth" label="Date of birth" type="date" required :value="$resident?->date_of_birth?->format('Y-m-d')" max="2010-12-31" />
                <x-form.input light id="resident-edit-gender" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="gender" label="Gender" type="select" required :options="\App\Models\CitizenProfile::GENDER_OPTIONS" :value="$resident?->gender" />
                <x-form.input light id="resident-edit-nationality" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="nationality" label="Nationality" required :value="$resident?->nationality" />
                <x-form.input light id="resident-edit-place_of_birth" error-bag="editResident" :use-old="$errors->hasBag('editResident')" name="place_of_birth" label="Place of birth" required :value="$resident?->place_of_birth" />
            </x-admin.edit-section>
        </div>
        <x-slot:footer>
            <div class="grid grid-cols-2 gap-3 sm:ml-auto sm:w-80">
                @if ($resident && request()->boolean('return_to_walk_in') && auth()->user()->hasPermission('permits.walk-in'))
                    <a class="self-center text-center text-sm font-semibold underline" href="{{ route('admin.permits.walk-in.services', $resident) }}">Return to services</a>
                @else
                    <button type="button" data-modal-close
                        class="border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-100) focus-visible:ring-(--blue-500) dark:text-(--gray-200) dark:focus-visible:ring-(--celadon-500) w-full rounded-md border px-4 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 dark:border-white/20 dark:bg-transparent dark:hover:bg-white/10">
                        Cancel
                    </button>
                @endif
                <x-form.button color="#1F3F7A" hoverColor="#173266" type="submit" loading-text="Saving resident details..." class="w-full">
                    Save Changes
                </x-form.button>
            </div>
        </x-slot:footer>
    </x-admin.modal>
</form>
