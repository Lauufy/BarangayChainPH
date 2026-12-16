@extends('layouts.admin')
@section('title','Payments & Fees')
@section('content')
<div id="payment-results" data-live-query class="admin-module space-y-5 group/query">
    @include('admin.payments.nav')
    @if ($tab === 'methods')
        <x-tables.card :searchable="false" :per-page-options="[]">
            @include('admin.payments.toolbar', ['total' => $options->count()])
            <x-tables.table :heads="['Method', 'Account', 'Instructions', 'Status', 'Actions']"
                :empty="$options->isEmpty()" message="No matching payment methods.">
                @foreach ($options as $option)
                    <x-tables.row :details="false">
                        <td data-title data-label="Method">
                            <div class="flex items-center gap-3">
                                <img class="size-12 shrink-0 rounded-md bg-white object-contain p-1" src="{{ route('admin.payments.qr', $option) }}" alt="{{ $option->name }} QR code">
                                <span class="wrap-anywhere font-medium text-slate-900 dark:text-slate-100">{{ $option->name }}</span>
                            </div>
                        </td>
                        <td data-label="Account" class="wrap-anywhere">
                            {{ $option->account_name }}
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $option->account_number }}</p>
                        </td>
                        <td data-label="Instructions"><p class="wrap-anywhere line-clamp-2 max-w-sm">{{ $option->instructions }}</p></td>
                        <td data-side="right">
                            <x-tables.badge status :variant="$option->active ? 'success' : 'neutral'">{{ $option->active ? 'Active' : 'Disabled' }}</x-tables.badge>
                        </td>
                        <td data-card-footer>
                            <x-tables.action icon="pencil" label="Edit" icon-only aria-haspopup="dialog" data-modal-open="method-{{ $option->id }}" />
                            <form class="inline-flex sm:ml-1" action="{{ route('admin.payments.toggle', $option) }}" method="POST" data-payment-confirm="Change availability?" data-confirm-details="This affects new payment submissions.">
                                @csrf
                                <input type="hidden" name="active" value="{{ $option->active ? 0 : 1 }}">
                                <input type="hidden" name="revision" value="{{ $option->revision }}">
                                <x-tables.action type="submit" :icon="$option->active ? 'circle-slash' : 'circle-check'" icon-only
                                    :label="$option->active ? 'Disable' : 'Enable'" :variant="$option->active ? 'danger' : 'success'"
                                    data-loading data-loading-text="Saving..." />
                            </form>
                        </td>
                    </x-tables.row>
                @endforeach
            </x-tables.table>
        </x-tables.card>
        @foreach ($options->concat([null]) as $option)
            @php($id = 'method-'.($option?->id ?? 'new'))
            @php($retry = old('editor') === $id)
            <x-admin.modal :id="$id" :title="$option ? 'Edit payment method' : 'Add payment method'" :open="$retry" trap-focus>
                <form method="POST" action="{{ route('admin.payments.save') }}" enctype="multipart/form-data" class="grid items-start gap-5 p-4 sm:p-6 md:grid-cols-2" data-payment-confirm="Save payment method?" data-confirm-details="Check the QR code and account number before sharing them with citizens.">
                    @csrf
                    <input type="hidden" name="editor" value="{{ $id }}">
                    @if ($option)
                        <input type="hidden" name="option_id" value="{{ $option->id }}">
                        <input type="hidden" name="revision" value="{{ $option->revision }}">
                    @endif
                    <div class="space-y-4">
                        <x-form.input light name="name" :id="$id.'-name'" label="Method name" :value="$option?->name" :use-old="$retry" required maxlength="80" />
                        <x-form.input light name="account_name" :id="$id.'-holder'" label="Account name" :value="$option?->account_name" :use-old="$retry" required maxlength="120" />
                        <x-form.input light name="account_number" :id="$id.'-number'" label="Account number" :value="$option?->account_number" :use-old="$retry" required maxlength="60" />
                        <x-form.input light name="instructions" :id="$id.'-instructions'" type="textarea" label="Instructions" :value="$option?->instructions" :use-old="$retry" required maxlength="1500" />
                    </div>
                    <div>
                        <x-form.upload-docu name="qr" :id="$id.'-qr'" label="Payment QR code" accept=".jpg,.jpeg,.png,.webp" :max-mb="5" text="Upload a QR image" :required="!$option"
                            :preview-url="$option ? route('admin.payments.qr',$option) : null" :preview-is-image="(bool)$option" :preview-name="$option ? 'Current QR code' : null" />
                        @error('qr') <p role="alert" class="text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <x-form.button type="submit" class="h-14 w-full md:col-span-2" loading-text="Saving…" color="blue">Save payment method</x-form.button>
                </form>
            </x-admin.modal>
        @endforeach
    @else
        @php($isFee = $tab === 'fees')
        @php($rows = $isFee ? collect($services)->values() : $discounts)
        <x-tables.card :searchable="false" :per-page-options="[]">
            @include('admin.payments.toolbar', ['total' => $rows->count()])
            <x-tables.table :heads="$isFee ? ['Service', 'Fee', 'Actions'] : ['Discount', 'Applies to', 'Value', 'Actions']"
                :empty="$rows->isEmpty()" :message="$isFee ? 'No matching service fees.' : 'No matching discounts.'">
                @foreach ($rows as $row)
                    @php($id = $isFee ? 'fee-'.$row['type'] : 'discount-'.$row->id)
                    <x-tables.row :details="false">
                        <td data-title data-label="{{ $isFee ? 'Service' : 'Discount' }}">
                            <p class="wrap-anywhere font-medium text-slate-900 dark:text-slate-100">{{ $isFee ? $row['title'] : $row->name }}</p>
                        </td>
                        @if ($isFee)
                            <td data-side="right" class="tabular-nums">
                                @if ($fees[$row['type']] ?? 0)
                                    ₱{{ number_format($fees[$row['type']] / 100, 2) }}
                                @else
                                    <x-tables.badge status variant="success">Free</x-tables.badge>
                                @endif
                            </td>
                        @else
                            <td data-label="Applies to">{{ $row->service_type ? collect($services)->firstWhere('type', $row->service_type)['title'] : 'All services' }}</td>
                            <td data-side="right" class="tabular-nums">{{ $row->label() }}</td>
                        @endif
                        <td data-card-footer>
                            @if (!$isFee && $row->automatic())
                                <x-tables.badge status variant="success">Automatic · Age 60+</x-tables.badge>
                            @else
                                <x-tables.action icon="pencil" label="Edit" data-card-action aria-haspopup="dialog" data-modal-open="{{ $id }}" />
                            @endif
                        </td>
                    </x-tables.row>
                @endforeach
            </x-tables.table>
        </x-tables.card>
        @foreach ($isFee ? $rows : $rows->concat([null]) as $row)
            @continue(!$isFee && $row?->automatic())
            @php($id = $isFee ? 'fee-'.$row['type'] : 'discount-'.($row?->id ?? 'new'))
            @php($retry = old('editor') === $id)
            <x-admin.modal :id="$id" :title="$isFee ? $row['title'] : ($row ? 'Edit discount' : 'Add discount')" :open="$retry" size="max-w-md">
                <form class="space-y-4 p-4 sm:p-6" method="POST" action="{{ $isFee ? route('admin.payments.fee') : ($row ? route('admin.payments.discount.update',$row) : route('admin.payments.discount')) }}" data-payment-confirm="Save changes?" data-confirm-details="Existing request totals will stay the same.">
                    @csrf
                    <input type="hidden" name="editor" value="{{ $id }}">
                    @if ($isFee)
                        <input type="hidden" name="service_type" value="{{ $row['type'] }}">
                        <x-form.input light name="fee" :id="$id.'-fee'" label="Service fee (₱)" type="number" min="0" max="9999999.99" step="0.01" required :use-old="$retry" :value="number_format(($fees[$row['type']] ?? 0)/100,2,'.','')" />
                    @else
                        <x-form.input light name="name" :id="$id.'-name'" label="Discount name" required maxlength="80" :use-old="$retry" :value="$row?->name" />
                        <x-form.input light name="kind" :id="$id.'-kind'" label="Discount type" type="select" :options="['percent'=>'Percentage (%)','fixed'=>'Fixed amount off (₱)','rate'=>'Special rate · final price (₱)']" :use-old="$retry" :value="$row?->final_price ? 'rate' : $row?->kind" required />
                        <x-form.input light name="service_type" :id="$id.'-service'" type="select" label="Applies to" placeholder="All services" :options="collect(config('barangay_services.services'))->pluck('title','type')->all()" :use-old="$retry" :value="$row?->service_type" />
                        <p class="text-xs text-slate-600 dark:text-slate-300">For a special rate, choose one service and enter the final amount the resident pays.</p>
                        <x-form.input light name="value" :id="$id.'-value'" label="Value" type="number" min="0.01" step="0.01" required :use-old="$retry" :value="$row ? $row->value/100 : null" />
                    @endif
                    <x-form.button type="submit" class="h-14 w-full" color="blue" loading-text="Saving…">Save changes</x-form.button>
                </form>
            </x-admin.modal>
        @endforeach
    @endif
</div>
@include('admin.payments.confirm')
@endsection
