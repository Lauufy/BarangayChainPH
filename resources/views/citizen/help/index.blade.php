@extends('layouts.help')

@section('title', 'Help Center')

@section('help-intro')
    <h1 class="text-balance text-4xl font-bold uppercase tracking-tight sm:text-5xl">Help Center</h1>
    <p class="mx-auto mt-3 max-w-xl text-sm text-white/80 sm:text-base">
        Find answers about permits, certificates, and your account.
    </p>

    <search id="help-search" class="relative mx-auto mt-8 block max-w-xl">
        <x-lucide-search aria-hidden="true"
            class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-slate-500" />
        <input name="q" value="{{ $search }}" aria-label="Search help articles" type="search"
            placeholder="Search for articles..."
            class="text-(--blue-850) w-full rounded-full bg-white py-3.5 pl-12 pr-5 text-sm shadow-lg placeholder:text-slate-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
    </search>

    <div class="mt-5 flex flex-wrap items-center justify-center gap-2 text-xs">
        <span class="hidden text-white/80 sm:inline">Popular topics:</span>
        @foreach (['Clearance', 'Residency', 'QR'] as $topic)
            <a href="{{ route('citizen.help.index', ['q' => $topic]) }}" data-help-topic="{{ $topic }}"
                class="rounded-full bg-white/10 px-3 py-1 font-medium text-white ring-1 ring-white/25 transition hover:bg-white hover:text-(--blue-850) focus-visible:outline-2 focus-visible:outline-white">{{ $topic }}</a>
        @endforeach
    </div>
@endsection

@section('help-content')
    <div class="mx-auto max-w-4xl space-y-12 sm:space-y-16">

        {{-- Categories --}}
        <section id="help-categories" aria-label="Browse by category">
            <h2 class="text-xl font-bold sm:text-2xl">Browse by topic</h2>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                @forelse ($categories as $category)
                    @php
                        $icon = match ($category->slug) {
                            'permits-clearances' => 'lucide-file-check',
                            'verification-qr' => 'lucide-qr-code',
                            'account-identity' => 'lucide-user-round-check',
                            default => 'lucide-file-text',
                        };
                    @endphp

                    <a href="{{ route('citizen.help.category', $category->slug) }}"
                        class="dark:bg-(--blue-850) group flex flex-col rounded-lg border border-slate-200 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-(--blue-600) hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-500) dark:border-slate-700 dark:hover:border-(--blue-400)">
                        <span class="flex items-center gap-3">
                            <span
                                class="bg-(--blue-50) text-(--blue-700) dark:text-(--blue-200) grid size-10 shrink-0 place-items-center rounded-md dark:bg-white/10">
                                <x-dynamic-component :component="$icon" aria-hidden="true" class="size-5" />
                            </span>
                            <span class="text-lg font-bold">{{ $category->name }}</span>
                        </span>

                        <span class="mt-4 flex-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">
                            {{ match ($category->slug) {
                                'permits-clearances' => 'Apply for a clearance, track a request, or prepare for renewal.',
                                'certificates' => 'Find the right certificate and learn how to request, save, or correct it.',
                                'verification-qr' => 'Scan a QR code, check a permit number, and understand your verification result.',
                                'account-identity' => 'Set up your account, verify your identity, and manage your profile.',
                                default => $category->articles->first()?->summary,
                            } }}
                        </span>

                        <span class="mt-5 flex items-center justify-between gap-2 border-t border-slate-100 pt-4 dark:border-slate-700">
                            <span class="text-(--blue-700) dark:text-(--blue-200) inline-flex items-center gap-1 text-sm font-semibold">
                                Explore articles
                                <x-lucide-arrow-right aria-hidden="true"
                                    class="size-4 transition group-hover:translate-x-1" />
                            </span>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                {{ $category->articles->count() }}
                                {{ Str::plural('article', $category->articles->count()) }}
                            </span>
                        </span>
                    </a>
                @empty
                    <p class="text-sm">No help categories yet.</p>
                @endforelse
            </div>
        </section>

        {{-- Quick links --}}
        <section id="help-popular">
            <h2 class="text-xl font-bold sm:text-2xl">Quick links</h2>

            <div class="dark:bg-(--blue-850) mt-5 divide-y divide-slate-200 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm dark:divide-slate-700 dark:border-slate-700">
                @foreach ($popular as $article)
                    <details name="help-quick-links" class="group/quick">
                        <summary
                            class="flex cursor-pointer list-none items-center gap-4 px-5 py-4 text-sm font-semibold transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-(--blue-500) dark:hover:bg-white/5 [&::-webkit-details-marker]:hidden">
                            <span class="flex-1">{{ $article->title }}</span>
                            <x-lucide-plus aria-hidden="true" class="size-4 shrink-0 text-slate-500 group-open/quick:hidden" />
                            <x-lucide-minus aria-hidden="true"
                                class="hidden size-4 shrink-0 text-slate-500 group-open/quick:block" />
                        </summary>
                        <div class="px-5 pb-6 text-slate-700 dark:text-slate-300">
                            @include('citizen.help.partials.article-body')
                        </div>
                    </details>
                @endforeach
            </div>
        </section>

        {{-- Search results (shown by the page script) --}}
        <section id="help-results" hidden
            class="bg-(--off-white) dark:bg-(--blue-850) rounded-lg border border-slate-200 p-5 shadow-sm dark:border-slate-700">
            <h2 aria-live="polite" class="text-sm font-semibold">Search results</h2>
            <div class="mt-4 grid items-start gap-3 sm:grid-cols-2">
                @foreach ($categories as $category)
                    <div class="contents" data-category="{{ $category->name }}">
                        @foreach ($category->articles as $article)
                            @include('citizen.help.partials.article-row')
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Support CTA --}}
        <section aria-label="Support tickets"
            class="bg-(--blue-850) relative isolate overflow-hidden rounded-lg px-6 py-12 text-center text-white shadow-lg sm:py-16">
            <div aria-hidden="true" class="absolute -left-10 -top-16 -z-10 size-64 rounded-full bg-violet-500/50 blur-3xl"></div>
            <div aria-hidden="true" class="absolute -bottom-20 -right-10 -z-10 size-64 rounded-full bg-blue-500/40 blur-3xl"></div>

            <h2 class="text-balance text-2xl font-bold sm:text-3xl">
                Need more help?<br>Get in touch with us today!
            </h2>

            <div class="mt-6 flex flex-col items-stretch gap-3 sm:flex-row sm:items-center sm:justify-center">
                <a href="{{ route('citizen.help.create') }}"
                    class="bg-(--blue-700) hover:bg-(--blue-600) inline-flex w-full items-center justify-center gap-2 rounded-full px-5 py-2.5 text-sm font-semibold text-white ring-1 ring-white/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:w-auto">
                    <x-lucide-ticket aria-hidden="true" class="size-4" />
                    Open a support ticket
                </a>
                <a href="{{ route('citizen.help.tickets') }}"
                    class="text-(--blue-850) hover:bg-(--blue-50) inline-flex w-full items-center justify-center rounded-full bg-white px-5 py-2.5 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:w-auto">
                    View my tickets
                </a>
            </div>
        </section>
    </div>
@endsection