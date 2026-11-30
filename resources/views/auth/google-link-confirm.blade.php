@extends('layouts.app')

@section('title', 'Link Your Google Account')

@section('content')
    @php
        $linkClass =
            'font-semibold text-(--blue-700) transition hover:text-(--blue-800) dark:text-(--blue-300) dark:hover:text-(--blue-200)';
    @endphp

    <div class="w-full min-w-0">
        <header class="mb-5">
            <h1 class="text-(--gray-900) dark:text-(--gray-50) text-2xl font-bold leading-tight tracking-tight sm:text-3xl">
                Link your Google account
            </h1>

            <p class="text-(--gray-600) dark:text-(--gray-300) mt-2 text-sm leading-6">
                An account for <strong>{{ $email }}</strong> already exists.
                @if ($hasPassword)
                    Enter its password to confirm it is yours and link it with Google.
                @else
                    Enter the verification code sent to <strong>{{ $otpTarget }}</strong> to confirm it is yours and link
                    it with Google.
                @endif
            </p>
        </header>

        <x-feedbacks.form-errors />

        <div
            class="border-(--gray-200) bg-(--white) dark:border-(--gray-700) dark:bg-(--blue-850)/80 rounded-md border p-3 shadow-sm sm:p-5">
            <form action="{{ route('google.link.confirm.post') }}" method="POST" class="space-y-4">
                @csrf

                @if ($hasPassword)
                    <x-form.input light name="password" label="Account password" type="password" maxlength="64" required
                        autofocus autocomplete="current-password" placeholder="Enter your account password" />
                @else
                    <x-form.input light name="otp" label="Verification code" type="text" inputmode="numeric"
                        maxlength="6" required autofocus autocomplete="one-time-code"
                        placeholder="Enter the 6-digit code" />
                @endif

                <x-form.button type="submit" color="blue" class="w-full" loading-text="Linking account...">
                    Link Google
                </x-form.button>
            </form>

            <div class="mt-3 flex items-center justify-between gap-6 px-1 text-sm">
                <a href="{{ route('password.request') }}" class="{{ $linkClass }} text-sm leading-5">
                    Forgot password?
                </a>

                <form action="{{ route('google.link.cancel') }}" method="POST">
                    @csrf
                    <button type="submit"
                        class="text-(--gray-500) hover:text-(--gray-900) dark:text-(--gray-400) dark:hover:text-(--gray-50) transition">
                        Cancel
                    </button>
                </form>
            </div>
        </div>
    </div>
@endsection
