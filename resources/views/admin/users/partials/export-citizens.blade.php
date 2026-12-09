@php($exportDate = request()->query('users_date'))

<x-admin.modal id="citizenExportModal" title="Export citizen accounts" size="max-w-md">
    <form id="citizenExportForm" action="{{ route('admin.exports.show', ['module' => 'citizen-accounts']) }}"
        method="GET" data-citizen-export class="space-y-4 px-5 py-5 sm:px-6">
        <div>
            <x-form.input name="format" id="citizen-export-format" label="File format" type="select" value="pdf"
                :options="['pdf' => 'PDF', 'xlsx' => 'Excel (.xlsx)']" aria-describedby="citizen-export-format-error"
                :use-old="false" light required />
            <p id="citizen-export-format-error" data-export-error="format" hidden
                class="mt-1 text-sm text-red-700 dark:text-red-300"></p>
        </div>

        <div>
            <x-form.input name="scope" id="citizen-export-scope" label="Include" type="select"
                :value="$exportDate ? 'date' : 'all'"
                :options="['all' => 'All citizen accounts', 'date' => 'Accounts created on a date']"
                aria-describedby="citizen-export-scope-error" :use-old="false" light required />
            <p id="citizen-export-scope-error" data-export-error="scope" hidden
                class="mt-1 text-sm text-red-700 dark:text-red-300"></p>
        </div>

        <div data-export-date @if (!$exportDate) hidden @endif>
            <x-form.input name="date" id="citizen-export-date" label="Account creation date (PHT)" type="date"
                :value="$exportDate" :required="(bool) $exportDate" :disabled="!$exportDate"
                aria-describedby="citizen-export-date-error" :use-old="false" light />
            <p id="citizen-export-date-error" data-export-error="date" hidden
                class="mt-1 text-sm text-red-700 dark:text-red-300"></p>
        </div>

        <p data-export-failure role="alert" hidden class="text-sm text-red-700 dark:text-red-300"></p>
        <p data-export-status role="status" class="empty:hidden text-sm text-(--gray-600) dark:text-(--gray-300)"></p>
    </form>

    <x-slot:footer>
        <div class="flex justify-end gap-3">
            <button type="button" data-modal-close
                class="inline-flex h-10 items-center rounded-lg px-3 text-sm font-semibold text-(--gray-700) hover:bg-(--gray-100) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-500) dark:text-(--gray-200) dark:hover:bg-white/10">
                Cancel
            </button>
            <x-form.button type="submit" form="citizenExportForm" color="blue" class="h-10 py-0!"
                loading-text="Preparing export…">
                Download
            </x-form.button>
        </div>
    </x-slot:footer>
</x-admin.modal>
