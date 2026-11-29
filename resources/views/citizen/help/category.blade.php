@extends('layouts.help')

@section('title', $category->name)
@section('back_url', route('citizen.help.index'))
@section('back_title', 'Help Center')

@section('help-content')
    <div class="mx-auto max-w-3xl space-y-4">
        <h2 class="text-xl font-bold sm:text-2xl">Articles ({{ $articles->count() }})</h2>

        <div class="space-y-3">
            @forelse ($articles as $article)
                @include('citizen.help.partials.article-row', ['article' => $article])
            @empty
                <p class="text-sm text-slate-500">No articles in this category yet.</p>
            @endforelse
        </div>
    </div>
@endsection