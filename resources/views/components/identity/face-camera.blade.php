<div {{ $attributes->class('hidden') }} data-face-camera>
    <div data-face-guide
        class="relative mx-auto aspect-square w-64 max-w-full overflow-hidden rounded-full border-4 border-(--gray-300) bg-(--gray-900) transition-colors sm:w-72">
        <video data-face-video autoplay playsinline muted class="h-full w-full -scale-x-100 object-cover"></video>
    </div>

    <p data-face-status role="status" aria-live="polite"
        class="mt-3 text-center text-sm font-medium text-(--gray-600) dark:text-(--gray-300)"></p>

    <div class="mt-3 flex flex-wrap justify-center gap-2">
        <button type="button" data-face-retry
            class="hidden rounded-md border border-(--gray-300) bg-(--white) px-5 py-2.5 text-sm font-semibold text-(--gray-700) hover:bg-(--gray-50) focus-visible:ring-2 focus-visible:ring-(--blue-300) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">
            Try again
        </button>
        <x-form.button type="button" data-face-capture disabled color="blue" class="rounded-md! px-5! py-2.5!">
            Take Photo
        </x-form.button>
    </div>
</div>
