<div class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">Current citizen accounts</h3>
        <form data-all="{{ route('admin.permits.walk-in.registered') }}" method="POST" role="search" action="{{ route('admin.permits.walk-in.registered.search') }}"
            class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            @csrf
            <x-tables.search name="full_name" label="Applicant name" placeholder="Search applicant by name"
                :value="old('full_name', $searchData['full_name'] ?? '')" :max-length="255" />
            @error('full_name')
                <p id="full_name-error" class="w-full text-sm text-red-600 dark:text-red-300">{{ $message }}</p>
            @enderror
        </form>
    </div>

    <div data-accounts aria-live="polite">
        @if ($matches->isNotEmpty())
            <x-tables.table :heads="['Applicant', 'Status', ['label' => 'Actions', 'align' => 'center']]">
                @foreach ($matches as $resident)
                    <x-tables.row :details="false">
                        <td data-person>
                            <x-tables.user-cell :name="$resident->full_name ?: $resident->user->name"
                                :sub="$resident->user->email" :avatar="$resident->user->avatar_url" />
                        </td>
                        <td data-label="Status">
                            <x-tables.badge status variant="success">Active</x-tables.badge>
                        </td>
                        <td data-side="full">
                            <div class="flex justify-center">
                                <x-tables.action label="Select account" icon="file-search"
                                    :href="route('admin.permits.walk-in.registered.services', $resident)" />
                            </div>
                        </td>
                    </x-tables.row>
                @endforeach
            </x-tables.table>
            @if ($searched && $hasMoreMatches)
                <p class="mt-3 text-xs text-(--gray-500) dark:text-(--gray-400)">Showing the first 50 matches. Enter more of the name to narrow the list.</p>
            @elseif (! $searched)
                <div data-pages class="mt-4">{{ $matches->links() }}</div>
            @endif
        @elseif ($searched)
            <p class="mt-3 text-sm text-(--gray-600) dark:text-(--off-white)/70">No active citizen account matched that name. You can continue without an account; no profile will be created.</p>
        @else
            <p class="mt-3 text-sm text-(--gray-600) dark:text-(--off-white)/70">No active citizen accounts are currently available.</p>
        @endif
    </div>
</div>
