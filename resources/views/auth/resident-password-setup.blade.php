@extends('layouts.app')

@section('title', 'Set Your Password')

@section('content')
    <header class="mb-5">
        <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">Set your password</h1>
        <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">Choose a new password for signing in with your Resident ID.</p>
    </header>

    <x-feedbacks.form-errors />

    <form action="{{ route('resident.password.setup.store') }}" method="POST"
        class="space-y-4 rounded-lg border border-slate-200 p-4 shadow-sm sm:p-5 dark:border-white/15" data-validate>
        @csrf
        @method('PUT')

        <x-form.input light name="password" label="New password" type="password" data-password-strength
            minlength="8" maxlength="16" required autofocus autocomplete="new-password">
            <x-feedbacks.password-requirement />
        </x-form.input>

        <x-form.input light name="password_confirmation" label="Confirm password" type="password" data-password-confirmation
            minlength="8" maxlength="16" required autocomplete="new-password" error-message="Passwords do not match." />

        <x-form.button type="submit" color="blue" class="w-full" loading-text="Saving password...">
            Save Password and Sign In
        </x-form.button>
    </form>
@endsection
