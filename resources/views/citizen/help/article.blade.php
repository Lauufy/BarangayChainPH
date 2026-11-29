@extends('layouts.help')

@section('title', $article->title)
@section('back_url', route('citizen.help.category', $article->category->slug))
@section('back_title', $article->category->name)

@section('help-content')
    <div class="mx-auto max-w-3xl space-y-6">
        <article class="dark:bg-(--blue-850) rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:p-8 dark:border-slate-700">
            <p class="text-(--blue-700) dark:text-(--blue-200) text-xs font-semibold uppercase tracking-wide">
                {{ $article->category->name }}
            </p>
            <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ $article->summary }}</p>

            <div class="mt-5 border-t border-slate-100 pt-5 dark:border-slate-700">
                @include('citizen.help.partials.article-body')
            </div>
        </article>

        <div class="bg-(--blue-50) dark:bg-(--blue-850) rounded-lg border border-slate-200 p-4 text-sm dark:border-slate-700">
            Didn't find what you need?
            <a href="{{ route('citizen.help.create') }}" class="text-(--blue-700) dark:text-(--blue-200) font-semibold underline">Open a ticket</a>
            and the barangay will reply.
        </div>

        @if ($related->isNotEmpty())
            <section>
                <h2 class="text-lg font-bold">Related articles</h2>
                <div class="mt-3 space-y-3">
                    @foreach ($related as $item)
                        @include('citizen.help.partials.article-row', ['article' => $item])
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection