<details class="group/article dark:bg-(--blue-850) min-w-0 rounded-lg border border-slate-200 bg-white shadow-sm transition hover:border-(--blue-600) open:col-span-full dark:border-slate-700 dark:hover:border-(--blue-400)">
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-lg p-4 focus-visible:outline-2 focus-visible:outline-(--blue-500) [&::-webkit-details-marker]:hidden">
        <span class="min-w-0">
            <span class="block text-sm font-semibold">{{ $article->title }}</span>
            <span class="mt-0.5 block truncate text-xs text-slate-500 group-open/article:whitespace-normal dark:text-slate-400">{{ $article->summary }}</span>
        </span>
        <x-lucide-chevron-right aria-hidden="true" class="size-4 shrink-0 text-slate-500 transition group-open/article:rotate-90" />
    </summary>
    <div class="border-t border-slate-100 px-4 pb-4 pt-4 dark:border-slate-700">
        @include('citizen.help.partials.article-body')
    </div>
</details>