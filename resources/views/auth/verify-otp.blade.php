@extends('layouts.app')

@section('title', 'Enter Verification Code')

@section('content')
    <div class="flex items-center justify-center">
        <section class="w-full max-w-md">

            {{-- Header --}}
            <header class="mb-6">

                <h1 class="text-3xl font-bold leading-tight tracking-tight text-(--gray-900) dark:text-(--gray-50)">
                    Enter your code
                </h1>

                <p class="mt-2 text-sm leading-6 text-(--gray-600) dark:text-(--gray-300)">
                    We sent a 6-digit code to <strong class="text-(--gray-900) dark:text-(--gray-50)">{{ $target }}</strong>.
                    It expires in 10 minutes.
                </p>
            </header>

            {{-- Errors --}}
            <x-feedbacks.form-errors />

            <div class="rounded-md border border-(--gray-200) bg-(--white) p-5 shadow-sm dark:border-(--gray-700) dark:bg-(--blue-850)/80 sm:p-6">
                {{-- Code --}}
                <form id="otp-form" method="POST" action="{{ route('verification.otp.verify') }}" class="space-y-4">
                    @csrf

                    <x-form.otp
                        light
                        name="otp"
                        label="6-digit code"
                        :length="6"
                        required
                        autofocus
                    />

                    <x-form.button type="submit" color="blue" class="w-full" loading-text="Verifying...">
                        VERIFY
                    </x-form.button>
                </form>

                {{-- Resend / Cancel --}}
                <div class="mt-4 flex items-center justify-between text-sm">
                    <form id="resend-form" method="POST" action="{{ route('verification.otp.resend') }}">
                        @csrf
                        <button
                            id="resend-button"
                            type="submit"
                            data-cooldown="{{ $resendCooldown ?? 0 }}"
                            @disabled(($resendCooldown ?? 0) > 0)
                            class="inline-flex items-center gap-2 font-semibold text-(--blue-700) transition hover:text-(--blue-800) disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:text-(--blue-700) dark:text-(--blue-300) dark:hover:text-(--blue-200) dark:disabled:hover:text-(--blue-300)"
                        >
                            <svg id="resend-spinner" class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                            </svg>
                            <span id="resend-label">Resend Code</span>
                        </button>
                    </form>

                    <form method="POST" action="{{ route('verification.cancel') }}">
                        @csrf
                        <button type="submit" class="text-(--gray-500) transition hover:text-(--gray-900) dark:text-(--gray-400) dark:hover:text-(--gray-50)">
                            Cancel
                        </button>
                    </form>
                </div>
            </div>

            <p class="mt-6 text-center text-xs leading-5 text-(--gray-500) dark:text-(--gray-400)">
                Never share this code with anyone.
            </p>

        </section>
    </div>

    <script>
        (() => {
            const form = document.getElementById('resend-form');
            const button = document.getElementById('resend-button');
            const label = document.getElementById('resend-label');
            const spinner = document.getElementById('resend-spinner');

            const seconds = Number(button.dataset.cooldown);
            const endsAt = Date.now() + seconds * 1000;
            let timer;

            const tick = () => {
                const left = Math.max(0, Math.ceil((endsAt - Date.now()) / 1000));

                if (left === 0) {
                    clearInterval(timer);
                    button.disabled = false;
                    label.textContent = 'Resend code';
                    return;
                }

                label.textContent = `Resend code in ${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
            };

            if (seconds > 0) {
                timer = setInterval(tick, 1000);
                tick();
            }

            form.addEventListener('submit', () => {
                button.disabled = true;
                spinner.classList.remove('hidden');
                label.textContent = 'Sending...';
            });

            // Reset a stuck "Sending..." button when the user comes back with the Back button
            window.addEventListener('pageshow', (event) => {
                if (event.persisted) window.location.reload();
            });
        })();
    </script>
@endsection