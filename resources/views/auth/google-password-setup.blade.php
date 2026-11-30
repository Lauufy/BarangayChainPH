@extends('layouts.app')

@section('title', 'Set Your Password')

@section('content')
    @php
        $linkClass =
            'font-semibold text-(--blue-700) transition hover:text-(--blue-800) dark:text-(--blue-300) dark:hover:text-(--blue-200)';
    @endphp

    <div class="w-full min-w-0">
        <header class="mb-5">
            <h1 class="text-(--gray-900) dark:text-(--gray-50) text-2xl font-bold leading-tight tracking-tight sm:text-3xl">
                Create a password for your account
            </h1>

            <p class="text-(--gray-600) dark:text-(--gray-300) mt-2 text-sm leading-6">
                Your Google password is not shared with BarangayChain PH. Create a separate password to sign in here.
            </p>
        </header>

        <x-feedbacks.form-errors />

        <div
            class="border-(--gray-200) bg-(--white) dark:border-(--gray-700) dark:bg-(--blue-850)/80 rounded-md border p-3 shadow-sm sm:p-5">

            <form action="{{ route('google.password.setup.store') }}" method="POST" class="space-y-4" data-validate>
                @csrf
                @method('PUT')

                <x-form.input light name="password" label="Password" type="password" data-password-strength minlength="8"
                    maxlength="16" required autofocus autocomplete="new-password" placeholder="Ex: Juan@2026">
                    <x-feedbacks.password-requirement />
                </x-form.input>

                <x-form.input light name="password_confirmation" label="Confirm Password" type="password"
                    data-password-confirmation minlength="8" maxlength="16" required autocomplete="new-password"
                    placeholder="Re-enter your password" error-message="Passwords do not match." />

                <x-form.button type="submit" color="blue" class="w-full" loading-text="Saving password...">
                    Continue to account
                </x-form.button>
            </form>

            <div class="mt-3 flex items-center justify-end gap-6 px-1 text-sm">
                <form action="{{ route('google.password.cancel') }}" method="POST">
                    @csrf
                    <button type="submit" class="{{ $linkClass }} text-sm leading-5">
                        Cancel
                    </button>
                </form>
            </div>
        </div>
    </div>
@endsection
