@extends('layouts.guest')

@section('title', 'Create Account')

@section('content')
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>

    <div class="w-full min-w-0">

        {{-- Header --}}
        <header class="mb-5">

            <h1 class="text-(--gray-900) dark:text-(--gray-50) text-2xl font-bold leading-tight tracking-tight sm:text-3xl">
                Create an Account
            </h1>

            <p class="text-(--gray-600) dark:text-(--gray-300) mt-2 text-sm leading-6">
                Register to access BarangayChain PH services.
            </p>
        </header>

        {{-- Errors --}}
        <x-feedbacks.form-errors />

        {{-- Registration form --}}
        <form action="{{ route('register.store') }}" method="POST" class="space-y-4" data-validate data-register-form>
            @csrf

            {{-- Sign up with an email or with a mobile number --}}
            <x-form.contact-tabs email-name="email" email-label="Email Address" email-placeholder="juan@gmail.com" />

            {{-- Full name --}}
            <x-form.input light name="name" label="User Name" required autofocus autocomplete="name"
                placeholder="Ex: Juan Dela Cruz" />

            {{-- Password + Confirm Password --}}
            <div class="grid grid-cols-1 items-start gap-4 sm:grid-cols-2">
                {{-- Weak password text is hidden here, the requirement list below covers it --}}
                <x-form.input light name="password" label="Password" type="password" data-password-strength maxlength="16"
                    required autocomplete="new-password" placeholder="Ex: Juan@2026">
                    <x-feedbacks.password-requirement />
                </x-form.input>

                <x-form.input light name="password_confirmation" label="Confirm Password" type="password"
                    data-password-confirmation maxlength="16" required autocomplete="new-password"
                    placeholder="Re-enter your password" error-message="Passwords do not match." />
            </div>

            {{-- reCAPTCHA (its theme follows the site theme) --}}
            <div class="min-w-0">
                <div class="max-w-full overflow-x-auto">
                    <div id="recaptcha-box" class="g-recaptcha" data-theme="light"
                        data-sitekey="{{ config('services.recaptcha.site_key') }}"></div>
                    <script>
                        document.getElementById('recaptcha-box').dataset.theme =
                            document.documentElement.classList.contains('dark') ? 'dark' : 'light';
                    </script>
                </div>

                @error('g-recaptcha-response')
                    <p class="text-(--red-600) dark:text-(--red-500) mt-2 text-xs font-medium">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            {{-- Terms --}}
            <div>
                <div class="flex items-start gap-2.5">
                    <span class="relative mt-0.5 flex h-4 w-4 shrink-0">
                        <input id="terms" type="checkbox" name="terms" value="1" @checked(old('terms')) required
                            @error('terms') aria-invalid="true" aria-describedby="terms-error" @enderror
                            class="peer h-4 w-4 cursor-pointer appearance-none rounded-sm border border-(--gray-700) bg-(--white) transition checked:border-(--green-600) checked:bg-(--green-600) focus:outline-none focus-visible:ring-2 focus-visible:ring-(--green-400) dark:border-(--gray-400) dark:bg-(--gray-800) dark:checked:border-(--green-600) dark:checked:bg-(--green-600)">
                        <svg class="pointer-events-none absolute inset-0 m-auto h-3 w-3 text-(--white) opacity-0 transition peer-checked:opacity-100"
                            viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.5 8.5l3 3 6-6.5" />
                        </svg>
                    </span>

                    <div class="text-sm leading-5 text-(--gray-800) dark:text-(--gray-200)">
                        <label for="terms" class="cursor-pointer">I agree to the</label>
                        <button type="button" data-modal-open="registration-terms-modal" aria-haspopup="dialog"
                            aria-controls="registration-terms-modal"
                            class="cursor-pointer font-semibold text-(--blue-700) transition hover:text-(--blue-800) hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-500) dark:text-(--blue-300) dark:hover:text-(--blue-200)">
                            Terms of Service
                        </button>
                        and
                        <button type="button" data-modal-open="registration-privacy-modal" aria-haspopup="dialog"
                            aria-controls="registration-privacy-modal"
                            class="cursor-pointer font-semibold text-(--green-600) transition hover:text-(--green-700) hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--green-500) dark:text-(--green-300) dark:hover:text-(--green-200)">
                            Privacy Policy
                        </button>.
                    </div>
                </div>

                @error('terms')
                    <p id="terms-error" class="text-(--red-600) dark:text-(--red-500) mt-2 text-xs font-medium">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            {{-- Submit --}}
            <x-form.button type="submit" color="blue" class="w-full" loading-text="Signing up..." disabled>
                CREATE ACCOUNT
            </x-form.button>
        </form>

        <x-admin.modal id="registration-terms-modal" title="Terms of Service" size="max-w-4xl">
            <div class="px-5 py-5 sm:px-6">
                @include('legal.partials.terms-content')
            </div>
        </x-admin.modal>

        <x-admin.modal id="registration-privacy-modal" title="Privacy Policy" size="max-w-4xl">
            <div class="px-5 py-5 sm:px-6">
                @include('legal.partials.privacy-content')
            </div>
        </x-admin.modal>

        <script>
            (() => {
                const form = document.querySelector('[data-register-form]');
                const submitButton = form?.querySelector('button[type="submit"]');
                if (!form || !submitButton) return;

                const requiredFieldsAreFilled = () => {
                    const fields = [...form.querySelectorAll('input[required], select[required], textarea[required]')]
                        .filter(field => !field.disabled && !field.closest('[hidden]'));

                    return fields.length > 0 && fields.every(field =>
                        field.type === 'checkbox' ? field.checked : field.value.trim() !== ''
                    );
                };

                const syncSubmitButton = () => {
                    submitButton.disabled = !requiredFieldsAreFilled();
                };

                form.addEventListener('input', syncSubmitButton);
                form.addEventListener('change', syncSubmitButton);
                document.addEventListener('click', event => {
                    if (event.target.closest('[data-contact-tabs] [data-tab]')) syncSubmitButton();
                });
                document.addEventListener('DOMContentLoaded', syncSubmitButton, { once: true });

                syncSubmitButton();
            })();
        </script>

        {{-- Login link --}}
        <p class="text-(--gray-600) dark:text-(--gray-300) mt-5 text-center text-sm">
            Already have an account?
            <a href="{{ route('login') }}"
                class="text-(--gray-900) hover:text-(--blue-700) dark:text-(--gray-50) dark:hover:text-(--blue-300) font-semibold transition">
                Sign in
            </a>
        </p>

        {{-- Verification notice --}}
        <p class="text-(--gray-500) dark:text-(--gray-400) mt-3 text-center text-xs leading-5">
            To keep your account secure, we'll send a verification code to your email or mobile number to confirm your
            details during registration
        </p>

    </div>
@endsection

@section('panel')
    <x-partials.journey-panel :active="1" />
@endsection
