<x-admin.modal id="reportExport" title="Export reports" trap-focus size="max-w-2xl">
    <form id="reportExportForm" action="{{ route('admin.exports.show', ['module' => 'reports']) }}" method="GET"
        data-admin-download data-confirm-title="Export these reports?"
        data-confirm-text="Share this file only with authorized people." class="space-y-5 p-5 sm:p-6">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.input name="scope" id="report-export-scope" label="Include" type="select" value="custom"
                :options="['custom' => 'Customize Export', 'all' => 'Export All']" :use-old="false" light required />
            <x-form.input name="format" id="report-export-format" label="File format" type="select" value="csv"
                :options="['csv' => 'CSV (opens in Excel)', 'xlsx' => 'Excel (.xlsx)', 'pdf' => 'PDF']"
                aria-describedby="report-export-format-error" :use-old="false" light required />
            <p id="report-export-format-error" data-export-error="format" hidden class="text-sm text-red-700 dark:text-red-300 sm:col-span-2"></p>
        </div>

        <p data-report-export-all hidden class="text-sm text-slate-600 dark:text-slate-300">Includes every dataset in all four categories for the chosen filters, plus report insights.</p>
        <fieldset data-report-export-datasets aria-describedby="report-export-datasets-error" class="min-w-0">
            <legend class="mb-2 text-sm font-semibold">Datasets</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (config('reports.categories') as $group => $definition)
                    <div class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700" role="group" aria-labelledby="export-group-{{ $group }}">
                        <p id="export-group-{{ $group }}" class="text-sm font-semibold">{{ $definition['label'] }}</p>
                        @foreach ($definition['datasets'] as $key => $title)
                            <label class="flex min-h-7 items-center gap-2 text-sm">
                                <input type="checkbox" name="datasets[]" value="{{ $key }}" data-report-export-group="{{ $group }}"
                                    @checked($group === $activeTab) class="size-4 shrink-0 accent-blue-700 dark:accent-blue-400">
                                {{ $title }}
                            </label>
                        @endforeach
                    </div>
                @endforeach
            </div>
            <p id="report-export-datasets-error" data-export-error="datasets" data-export-field="datasets[]" hidden class="mt-2 text-sm text-red-700 dark:text-red-300"></p>
        </fieldset>

        <fieldset class="min-w-0">
            <legend class="mb-2 text-sm font-semibold">Report filters</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['from' => 'From (PHT)', 'to' => 'To (PHT)'] as $field => $fieldLabel)
                    <div>
                        <x-form.input :name="$field" :id="'report-export-' . $field" :label="$fieldLabel" type="date"
                            :value="$exportQuery[$field]" :aria-describedby="'report-export-' . $field . '-error'" :use-old="false" light required />
                        <p id="report-export-{{ $field }}-error" data-export-error="{{ $field }}" hidden class="mt-1 text-sm text-red-700 dark:text-red-300"></p>
                    </div>
                @endforeach
                <x-form.input name="permit_type" id="report-export-permit" label="Permit type" type="select"
                    :value="$exportQuery['permit_type'] ?? ''" :options="$permitOptions" placeholder="All permit types" :use-old="false" light />
                <x-form.input name="grouping" id="report-export-grouping" label="Chart grouping" type="select"
                    :value="$exportQuery['grouping']" :options="['daily' => 'Daily', 'monthly' => 'Monthly', 'yearly' => 'Yearly']"
                    :use-old="false" light required />
            </div>
        </fieldset>

        <p data-export-failure role="alert" hidden class="text-sm text-red-700 dark:text-red-300"></p>
        <p data-export-status role="status" class="empty:hidden text-sm text-slate-600 dark:text-slate-300"></p>
    </form>
    <x-slot:footer>
        <div class="flex justify-end gap-3">
            <button type="button" data-modal-close class="{{ $focus }} rounded-lg px-3 text-sm font-semibold hover:bg-slate-100 dark:hover:bg-white/10">Cancel</button>
            <x-form.button type="submit" form="reportExportForm" color="blue" class="h-10 py-0!" loading-text="Preparing export…">Download</x-form.button>
        </div>
    </x-slot:footer>
</x-admin.modal>
