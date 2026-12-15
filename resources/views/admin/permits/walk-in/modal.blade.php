<dialog id="walk-in-modal" aria-labelledby="walk-in-question"
    class="fixed inset-0 m-auto max-h-[90dvh] w-[94%] max-w-4xl overflow-y-auto rounded-xl border border-(--blue-700)/15 bg-(--gray-50) p-5 shadow-xl backdrop:bg-black/60 sm:p-8 dark:border-white/10 dark:bg-slate-900">
    <form method="dialog" class="absolute right-3 top-3">
        <button type="submit" aria-label="Close" class="size-9 rounded-lg text-2xl text-(--gray-700) hover:bg-black/10 dark:text-white dark:hover:bg-white/10">&times;</button>
    </form>
    <div data-choice>
        @include('admin.permits.walk-in.choice')
    </div>
    <p role="status" class="my-3 text-center text-sm text-(--gray-700) empty:hidden dark:text-white"></p>
    <div hidden data-search>
        <h2 id="walk-in-search" class="pr-8 text-xl font-semibold text-(--blue-900) dark:text-(--off-white)">Find Existing Citizen Account</h2>
        <p class="mt-1 mb-5 text-sm text-slate-600 dark:text-slate-400">Search by name and select the applicant’s account to link it to this walk-in application.</p>
        <div class="space-y-5" data-results></div>
    </div>
</dialog>

@include('admin.permits.walk-in.live-search')
