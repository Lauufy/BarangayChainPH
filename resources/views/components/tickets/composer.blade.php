@props(['action', 'placeholder' => 'Reply…'])
{{-- Sizes come from the fluid scale (--ctl, --gap, --fs-*) set on the ticket page; the fallbacks keep it usable elsewhere. --}}
<form data-ticket-composer method="POST" enctype="multipart/form-data" action="{{ $action }}" class="space-y-[calc(var(--gap,0.75rem)*0.6)]">
    @csrf
    <x-tickets.outgoing />
    {{-- Selected file chip: shown by the script below when a file is chosen --}}
    <div data-file-chip class="hidden min-w-0 items-center gap-[0.7em] rounded-xl border border-slate-200 bg-(--off-white) px-[1em] py-[0.6em] text-[length:var(--fs-sm,0.875rem)] dark:border-slate-700 dark:bg-(--blue-850)">
        <x-lucide-image data-file-icon="image" aria-hidden="true" class="size-[1.2em] shrink-0" />
        <x-lucide-file-text data-file-icon="file" aria-hidden="true" class="hidden size-[1.2em] shrink-0" />
        <span data-file-name class="min-w-0 truncate font-mono font-semibold"></span>
        <span data-file-size class="shrink-0 font-mono text-[0.8em] text-slate-500 dark:text-slate-400"></span>
        <button type="button" data-file-clear aria-label="Remove attachment"
            class="ml-auto grid size-[1.9em] shrink-0 place-items-center rounded-md text-slate-500 hover:bg-slate-900/5 hover:text-current focus-visible:outline-2 focus-visible:outline-(--blue-600) dark:text-slate-400 dark:hover:bg-white/10">
            <x-lucide-x aria-hidden="true" class="size-[1.2em]" />
        </button>
    </div>

    <div class="flex items-end gap-[calc(var(--gap,0.75rem)*0.7)]">
        {{-- Attach --}}
        <label class="relative grid size-[var(--ctl,2.75rem)] shrink-0 cursor-pointer place-items-center rounded-xl border border-slate-200 bg-(--off-white) text-slate-600 hover:bg-white focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-(--blue-600) dark:border-slate-700 dark:bg-(--blue-850) dark:text-slate-300 dark:hover:bg-white/5"
            title="Attach an image or document">
            <x-lucide-paperclip aria-hidden="true" class="size-[45%]" />
            <input type="file" name="attachment" aria-label="Attach an image or document" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.txt"
                class="absolute inset-0 w-full cursor-pointer opacity-0">
        </label>

        <textarea name="body" data-enter-send aria-label="Message" rows="1" maxlength="1000" placeholder="{{ $placeholder }}"
            class="field-sizing-content placeholder-shown:field-sizing-fixed placeholder-shown:overflow-hidden max-h-32 min-h-[var(--ctl,2.75rem)] min-w-0 flex-1 resize-none rounded-xl border border-slate-200 bg-(--off-white) px-[1em] py-[calc((var(--ctl,2.75rem)-1.5em)/2)] text-[length:max(1rem,var(--fs-base,1rem))] placeholder:text-slate-400 focus:border-slate-400 focus:outline-none dark:border-slate-700 dark:bg-(--blue-850) dark:focus:border-slate-500">{{ old('body') }}</textarea>

        {{-- Send --}}
        <button type="submit" aria-label="Send message"
            class="grid size-[var(--ctl,2.75rem)] shrink-0 place-items-center rounded-xl bg-(--blue-850) text-white hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--blue-600) disabled:opacity-50 dark:ring-1 dark:ring-white/20">
            <x-lucide-send aria-hidden="true" class="size-[45%]" />
        </button>
    </div>
    <span data-selection class="hidden"></span>
    <x-feedbacks.form-errors />
</form>

@once
    <script>
        const formatSize = (b) => b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';

        const showFile = (form) => {
            const file = form.querySelector('input[type="file"]').files[0];
            const chip = form.querySelector('[data-file-chip]');
            chip.classList.toggle('hidden', !file);
            chip.classList.toggle('flex', !!file);
            if (!file) return;

            const isImage = file.type.startsWith('image/');
            chip.querySelector('[data-file-name]').textContent = file.name;
            chip.querySelector('[data-file-size]').textContent = formatSize(file.size);
            chip.querySelector('[data-file-icon="image"]').classList.toggle('hidden', !isImage);
            chip.querySelector('[data-file-icon="file"]').classList.toggle('hidden', isImage);
        };

        document.addEventListener('change', (e) => {
            if (e.target.matches?.('form[data-ticket-composer] input[type="file"]')) showFile(e.target.form);
        });

        document.addEventListener('click', (e) => {
            const clear = e.target.closest?.('[data-file-clear]');
            if (!clear) return;
            const form = clear.closest('form');
            form.querySelector('input[type="file"]').value = ''; // forget the chosen file
            showFile(form);
        });

        document.addEventListener('keydown', (e) => {
            const field = e.target.closest?.('textarea[data-enter-send]');
            if (!field) return;

            // Enter sends; Shift+Enter adds a new line; ignore Enter while typing with an IME
            if (e.key !== 'Enter' || e.shiftKey || e.isComposing) return;
            e.preventDefault();

            const form = field.form;
            const submit = form.querySelector('[type="submit"]');
            const hasFile = form.querySelector('input[type="file"]')?.files.length > 0;

            if (submit?.disabled) return; // already sending
            if (!field.value.trim() && !hasFile) return; // nothing to send

            form.requestSubmit(submit); // fires the normal submit event, so your composer JS still runs
        });
    </script>
@endonce