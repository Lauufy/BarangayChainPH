@props(['steps' => [], 'current' => 1, 'id' => 'stepper', 'title' => 'Setup', 'states' => []])

<div id="{{ $id }}" data-stepper data-current="{{ min(max((int) $current, 1), max(count($steps), 1)) }}"
    {{ $attributes->class('w-full') }}>

    {{-- Header: uppercase title left, "Step X of N" right --}}
    <div class="flex items-center justify-between gap-4">
        <h3 data-stepper-title
            class="text-[11px] font-semibold uppercase tracking-[0.08em] text-(--gray-500) dark:text-(--gray-400) sm:text-[13px]">
            {{ $title }}
        </h3>
        <span class="shrink-0 text-xs font-medium tabular-nums text-(--gray-600) dark:text-(--gray-400) sm:text-sm">
            Step <span data-stepper-current>{{ min(max((int) $current, 1), max(count($steps), 1)) }}</span> of {{ max(count($steps), 1) }}
        </span>
    </div>

    <ol aria-label="Progress" class="mt-4 flex items-start sm:mt-5">
        @foreach ($steps as $step)
            <li data-step="{{ $loop->iteration }}"
                data-state="{{ $states[$loop->iteration] ?? ($loop->iteration < (int) $current ? 'done' : ($loop->iteration === (int) $current ? 'current' : 'upcoming')) }}"
                @if ($loop->iteration === (int) $current) aria-current="step" @endif
                class="group relative flex min-w-0 flex-1 flex-col items-center text-center">

                {{-- Connector to the next step: filled once this step is finished --}}
                @unless ($loop->last)
                    <span data-stepper-line aria-hidden="true"
                        class="absolute left-1/2 top-3 z-0 h-0.5 w-full transition-colors duration-300 motion-reduce:transition-none sm:top-4
                            bg-(--gray-200) dark:bg-(--gray-700)
                            group-data-[state=done]:bg-green-500
                            group-data-[state=error]:bg-red-500
                            group-data-[state=cancelled]:bg-slate-300 dark:group-data-[state=cancelled]:bg-slate-600"></span>
                @endunless

                {{-- Circle --}}
                <span data-stepper-badge
                    class="relative z-10 flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold transition-colors duration-300 motion-reduce:transition-none sm:h-8 sm:w-8 sm:text-sm
                        border-2 border-(--gray-300) bg-(--white) text-(--gray-400)
                        dark:border-(--gray-600) dark:bg-(--gray-800)
                        group-data-[state=done]:border-transparent group-data-[state=done]:bg-green-500 group-data-[state=done]:text-white
                        group-data-[state=current]:border-transparent group-data-[state=current]:bg-blue-600 group-data-[state=current]:text-white group-data-[state=current]:ring-2 group-data-[state=current]:ring-blue-200 sm:group-data-[state=current]:ring-4 dark:group-data-[state=current]:ring-blue-900
                        group-data-[state=warning]:border-transparent group-data-[state=warning]:bg-amber-500 group-data-[state=warning]:text-white group-data-[state=warning]:ring-2 group-data-[state=warning]:ring-amber-200 sm:group-data-[state=warning]:ring-4 dark:group-data-[state=warning]:ring-amber-900
                        group-data-[state=error]:border-transparent group-data-[state=error]:bg-red-500 group-data-[state=error]:text-white
                        group-data-[state=cancelled]:border-transparent group-data-[state=cancelled]:bg-slate-400 group-data-[state=cancelled]:text-white">

                    {{-- Check (done) --}}
                    <svg class="hidden h-3 w-3 group-data-[state=done]:block sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>

                    {{-- X (error / cancelled) --}}
                    <svg class="hidden h-3 w-3 group-data-[state=error]:block group-data-[state=cancelled]:block sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>

                    {{-- ! (warning) --}}
                    <svg class="hidden h-3 w-3 group-data-[state=warning]:block sm:h-4 sm:w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 6v8M12 18h.01" /></svg>

                    {{-- Pulsing dot (current) --}}
                    <span class="absolute hidden h-full w-full animate-ping rounded-full bg-blue-400 opacity-40 group-data-[state=current]:inline-flex motion-reduce:animate-none" aria-hidden="true"></span>
                    <span class="relative hidden h-1.5 w-1.5 rounded-full bg-white group-data-[state=current]:block sm:h-2.5 sm:w-2.5"></span>

                    {{-- Number (upcoming) --}}
                    <span data-stepper-num class="tabular-nums group-data-[state=done]:hidden group-data-[state=current]:hidden group-data-[state=warning]:hidden group-data-[state=error]:hidden group-data-[state=cancelled]:hidden">{{ $loop->iteration }}</span>
                </span>

                {{-- Text --}}
                <p class="mt-2 px-0.5 text-[10px] font-semibold leading-tight transition-colors duration-300 motion-reduce:transition-none sm:text-xs md:text-sm
                    text-(--gray-500) dark:text-(--gray-400)
                    group-data-[state=done]:text-(--gray-900) dark:group-data-[state=done]:text-(--gray-50)
                    group-data-[state=current]:text-(--gray-900) dark:group-data-[state=current]:text-(--gray-50)
                    group-data-[state=warning]:text-amber-700 dark:group-data-[state=warning]:text-amber-400
                    group-data-[state=error]:text-red-700 dark:group-data-[state=error]:text-red-400">
                    {{ data_get($step, 'label', $step) }}
                </p>
                @if (data_get($step, 'hint'))
                    <p class="hidden text-[10px] text-(--gray-500) sm:block md:text-xs dark:text-(--gray-400)">{{ data_get($step, 'hint') }}</p>
                @endif
            </li>
        @endforeach
    </ol>
</div>

@once
    <script @if (app()->bound('csp-nonce')) nonce="{{ app('csp-nonce') }}" @endif>
        window.Stepper = {
            find(target) {
                return typeof target === 'string' ? document.getElementById(target) : target;
            },

            // Go to a step (1 = first). Before = done, this = current, after = upcoming. Clears overrides.
            set(target, step, silent = false) {
                const el = this.find(target);
                if (!el) return;

                const items = [...el.querySelectorAll('[data-step]')];
                step = Math.max(1, Math.min(items.length, Number(step)));

                items.forEach((item, i) => {
                    const n = i + 1;
                    item.dataset.state = n < step ? 'done' : n === step ? 'current' : 'upcoming';
                    this.sync(item);
                });

                const counter = el.querySelector('[data-stepper-current]');
                if (counter) counter.textContent = step;

                el.dataset.current = step;
                if (!silent) el.dispatchEvent(new CustomEvent('stepper:change', { detail: { step } }));
            },

            // Override one step: Stepper.state('setup-stepper', 3, 'error')
            // States: done | current | warning | error | cancelled | upcoming
            state(target, n, state) {
                const el = this.find(target);
                const item = el?.querySelector(`[data-step="${n}"]`);
                if (!item) return;
                item.dataset.state = state;
                this.sync(item);
            },

            // aria-current follows the active step (current or warning)
            sync(item) {
                if (['current', 'warning'].includes(item.dataset.state)) item.setAttribute('aria-current', 'step');
                else item.removeAttribute('aria-current');
            },

            // Change the title text: Stepper.title('setup-stepper', 'Create account')
            title(target, text) {
                const heading = this.find(target)?.querySelector('[data-stepper-title]');
                if (heading) heading.textContent = text;
            },
        };

        // Normalize server-rendered steppers (clamps an out-of-range :current) without wiping :states
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-stepper]').forEach((el) => {
                const overrides = [...el.querySelectorAll('[data-step]')].map((item) => item.dataset.state);
                Stepper.set(el, el.dataset.current, true);
                overrides.forEach((state, i) => {
                    if (['warning', 'error', 'cancelled'].includes(state)) Stepper.state(el, i + 1, state);
                });
            });
        });
    </script>
@endonce