{{-- Live search can load the first dialog into an initially empty table. --}}
@include('components.admin.modal-script')
<x-admin.page-header title="Payments & Fees" text="Review payments and check receipts for barangay services.">
    @if (in_array($tab, ['methods', 'discounts'], true))
        <button type="button" aria-haspopup="dialog" data-modal-open="{{ $tab === 'methods' ? 'method-new' : 'discount-new' }}"
            class="inline-flex h-10 items-center justify-center whitespace-nowrap rounded-lg bg-(--blue-600) px-4 text-sm font-medium text-white hover:bg-(--blue-700) dark:bg-(--blue-500) dark:hover:bg-(--blue-400)">
            {{ $tab === 'methods' ? 'Add payment method' : 'Add discount' }}
        </button>
    @endif
</x-admin.page-header>

@include('admin.payments.stats')

<nav aria-label="Payments &amp; Fees" class="overflow-x-auto border-b border-slate-200 dark:border-slate-700">
    <div class="flex min-w-max gap-1">
        @foreach (['verification' => 'Verification', 'receipts' => 'Receipts', 'fees' => 'Service fees', 'discounts' => 'Discounts', 'methods' => 'Payment methods'] as $key => $label)
            @php($settingsPage = !in_array($key, ['verification', 'receipts'], true))
            @continue($settingsPage && !auth()->user()->isAdmin())
            <a href="{{ route($settingsPage ? 'admin.payments.settings' : 'admin.payments.index', ['tab' => $key]) }}"
                @if ($tab === $key) aria-current="page" @endif
                class="-mb-px border-b-2 px-3 py-3 text-sm font-medium transition {{ $tab === $key ? 'border-blue-600 text-blue-700 dark:border-blue-400 dark:text-blue-300' : 'border-transparent text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>
</nav>
@if ($errors->any()) <p class="text-sm text-red-600" role="alert">{{ $errors->first() }}</p> @endif
