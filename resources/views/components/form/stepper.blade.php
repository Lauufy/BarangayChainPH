{{--
    Reusable stepper: resources/views/components/stepper.blade.php

    Use it anywhere:
        <x-stepper id="setup-stepper" title="Verification Setup" :steps="['Personal Details', 'ID Upload', 'Face Scan', 'Review']" :current="1" />

    Change the step from JavaScript (the pills fill, badges, counter, and labels update):
        Stepper.set('setup-stepper', 3);                  // by id
        Stepper.set(element, 2);                          // or by element

    Change the title from JavaScript:
        Stepper.title('setup-stepper', 'Create account');

    Listen for changes:
        document.getElementById('setup-stepper').addEventListener('stepper:change', (e) => e.detail.step);

    Colors follow the theme (light / dark). Active/completed: light = blue-900, dark = celadon-500.
--}}
@props(['steps' => [], 'current' => 1, 'id' => 'stepper', 'title' => 'Setup'])

@php
    $total = max(count($steps), 1);
    $current = max(1, min($total, (int) $current));
@endphp

<div id="{{ $id }}" data-stepper data-current="{{ $current }}" data-total="{{ $total }}"
    {{ $attributes->class('w-full') }}>

    {{-- Header: uppercase title left, "Step X of N" right --}}
    <div class="flex items-center justify-between gap-4">
        <h3 data-stepper-title
            class="text-xs font-semibold uppercase tracking-[0.08em] text-(--gray-500) dark:text-(--gray-400) sm:text-[13px]">
            {{ $title }}
        </h3>
        <span class="shrink-0 text-xs font-medium tabular-nums text-(--gray-600) dark:text-(--gray-400) sm:text-sm">
            Step <span data-stepper-current>{{ $current }}</span> of {{ $total }}
        </span>
    </div>

    {{-- Segmented progress: one bar per step --}}
    <div class="mt-3.5 flex w-full gap-1.5 sm:gap-3"
        role="progressbar" aria-label="Progress" aria-valuemin="1" aria-valuemax="{{ $total }}" aria-valuenow="{{ $current }}">
        @foreach ($steps as $label)
            @php $n = $loop->iteration; @endphp
            <span data-seg="{{ $n }}" data-state="{{ $n <= $current ? 'filled' : 'empty' }}"
                class="h-1 flex-1 rounded-full transition-colors duration-300 motion-reduce:transition-none
                    bg-(--gray-200) dark:bg-(--gray-800)
                    data-[state=filled]:bg-(--blue-900)
                    dark:data-[state=filled]:bg-(--celadon-500)"></span>
        @endforeach
    </div>

    {{-- Step badges (hidden on mobile) + labels --}}
    <ol class="mt-3.5 grid gap-1.5 sm:gap-2" style="grid-template-columns: repeat({{ $total }}, minmax(0, 1fr))">
        @foreach ($steps as $label)
            @php
                $n = $loop->iteration;
                $state = $n < $current ? 'done' : ($n === $current ? 'now' : 'next');
            @endphp

            <li data-step="{{ $n }}" data-state="{{ $state }}" @if ($state === 'now') aria-current="step" @endif
                class="group flex min-w-0 items-center justify-center gap-2.5 transition-colors duration-300 motion-reduce:transition-none sm:justify-start">
                <span data-stepper-badge
                    class="hidden h-6 w-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold tabular-nums transition-colors duration-300 motion-reduce:transition-none sm:flex
                        border-(--gray-200) bg-(--white) text-(--gray-400)
                        dark:border-(--gray-700) dark:bg-(--gray-900) dark:text-(--gray-500)
                        group-data-[state=now]:border-(--blue-900) group-data-[state=now]:bg-(--blue-900) group-data-[state=now]:text-(--white)
                        group-data-[state=done]:border-[color-mix(in_srgb,var(--blue-900)_35%,transparent)] group-data-[state=done]:bg-[color-mix(in_srgb,var(--blue-900)_10%,transparent)] group-data-[state=done]:text-(--blue-900)
                        dark:group-data-[state=now]:border-(--celadon-500) dark:group-data-[state=now]:bg-(--celadon-500) dark:group-data-[state=now]:text-(--gray-950)
                        dark:group-data-[state=done]:border-[color-mix(in_srgb,var(--celadon-500)_35%,transparent)] dark:group-data-[state=done]:bg-[color-mix(in_srgb,var(--celadon-500)_12%,transparent)] dark:group-data-[state=done]:text-(--celadon-400)">
                    @if ($state === 'done')
                        <svg data-stepper-check class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.5 8.5 6.5 11.5 12.5 4.5" />
                        </svg>
                        <span data-stepper-num class="hidden">{{ $n }}</span>
                    @else
                        <svg data-stepper-check class="hidden h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.5 8.5 6.5 11.5 12.5 4.5" />
                        </svg>
                        <span data-stepper-num>{{ $n }}</span>
                    @endif
                </span>

                <span
                    class="truncate text-center text-xs font-medium transition-colors duration-300 motion-reduce:transition-none sm:text-left sm:text-sm
                        text-(--gray-400) dark:text-(--gray-500)
                        group-data-[state=now]:font-semibold group-data-[state=now]:text-(--gray-900) dark:group-data-[state=now]:text-(--white)
                        group-data-[state=done]:text-(--gray-700) dark:group-data-[state=done]:text-(--gray-300)">
                    {{ $label }}
                </span>
            </li>
        @endforeach
    </ol>
</div>

@once
    <script @if (app()->bound('csp-nonce')) nonce="{{ app('csp-nonce') }}" @endif>
        window.Stepper = {
            // Go to a step (1 = first). Steps before it become "done", current is "now", rest "next".
            set(target, step) {
                const el = typeof target === 'string' ? document.getElementById(target) : target;
                if (!el) return;

                const items = [...el.querySelectorAll('[data-step]')];
                step = Math.max(1, Math.min(items.length, Number(step)));

                items.forEach((item, i) => {
                    const n = i + 1;
                    const isDone = n < step;
                    item.dataset.state = isDone ? 'done' : n === step ? 'now' : 'next';

                    if (n === step) item.setAttribute('aria-current', 'step');
                    else item.removeAttribute('aria-current');

                    const check = item.querySelector('[data-stepper-check]');
                    const num = item.querySelector('[data-stepper-num]');
                    if (check && num) {
                        check.classList.toggle('hidden', !isDone);
                        num.classList.toggle('hidden', isDone);
                    }
                });

                el.querySelectorAll('[data-seg]').forEach((seg, i) => {
                    seg.dataset.state = i + 1 <= step ? 'filled' : 'empty';
                });

                const counter = el.querySelector('[data-stepper-current]');
                if (counter) counter.textContent = step;

                const bar = el.querySelector('[role="progressbar"]');
                if (bar) bar.setAttribute('aria-valuenow', step);

                el.dataset.current = step;
                el.dispatchEvent(new CustomEvent('stepper:change', { detail: { step } }));
            },

            // Change the title text: Stepper.title('setup-stepper', 'Create account')
            title(target, text) {
                const el = typeof target === 'string' ? document.getElementById(target) : target;
                const heading = el?.querySelector('[data-stepper-title]');
                if (heading) heading.textContent = text;
            },
        };
    </script>
@endonce