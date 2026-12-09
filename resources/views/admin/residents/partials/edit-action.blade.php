@php
    $fields = $resident->only([
        'gender', 'civil_status', 'nationality', 'place_of_birth', 'barangay', 'city_municipality',
        'province', 'zip_code', 'house_number', 'street', 'religion', 'occupation', 'contact_phone', 'contact_email',
    ]);
    $fields['full_name'] = $resident->full_name ?: $resident->user?->name;
    $fields['date_of_birth'] = $resident->date_of_birth?->toDateString();
@endphp

<x-tables.action label="Edit" icon="pencil" data-modal-open="editResidentDetailsModal"
    :data-resident-fields="json_encode($fields, JSON_THROW_ON_ERROR)"
    :data-resident-update-url="route('admin.residents.update', $resident)"
    :data-resident-number="$resident->resident_number" aria-haspopup="dialog" aria-controls="editResidentDetailsModal" />
