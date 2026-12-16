@php
    [$label, $placeholder, $title] = match ($tab) {
        'verification' => ['Awaiting verification', 'Search applicant or reference', 'Amount'],
        'receipts' => ['Receipts', 'Search receipt or applicant', 'Payment method'],
        'methods' => ['Payment methods', 'Search method or account name', 'Availability'],
        'fees' => ['Service fees', 'Search service name', 'Fee'],
        'discounts' => ['Discounts', 'Search discount name', 'Applies to'],
    };
    $menus = [['name' => 'filter', 'param' => 'filter', 'label' => 'Filters', 'title' => $title, 'options' => $choices]];
@endphp
<x-tables.toolbar :key="$tab" :total="$total" :total-label="$label" :search="true"
    :search-placeholder="$placeholder" :date-action="request()->url()" :date-params="['tab' => $tab] + $filters" :filters="$menus" />
