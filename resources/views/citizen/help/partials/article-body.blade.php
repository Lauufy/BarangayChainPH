<div class="max-w-prose space-y-3 text-sm leading-relaxed text-slate-700 dark:text-slate-300
    [&_a]:text-(--blue-700) [&_a]:underline dark:[&_a]:text-(--blue-200)
    [&_h2]:text-base [&_h2]:font-bold [&_h2]:text-slate-900 dark:[&_h2]:text-white
    [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5">
    {!! \Illuminate\Support\Str::markdown($article->body, [
        'html_input' => 'strip',
        'allow_unsafe_links' => false,
    ]) !!}
</div>