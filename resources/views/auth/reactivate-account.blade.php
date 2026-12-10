@extends('layouts.app')

@section('title', 'Reactivate Account')

@section('content')
    <section class="mx-auto w-full max-w-md">
        <h1 class="text-3xl font-bold tracking-tight text-(--gray-900) dark:text-(--gray-50)">Reactivate Account</h1>
        <p class="mt-2 text-sm leading-6 text-(--gray-600) dark:text-(--gray-300)">
            Your account is inactive. Would you like to reactivate it?
        </p>

        <div class="mt-6">
            <x-feedbacks.form-errors />
        </div>

        <div class="rounded-md border border-(--gray-200) bg-(--white) p-5 shadow-sm dark:border-(--gray-700) dark:bg-(--blue-850)/80 sm:p-6">
            @if ($channels)
                <form method="POST" action="{{ route('account.reactivation.send') }}" class="space-y-4">
                    @csrf
                    <fieldset class="space-y-2" @error('channel') aria-invalid="true" @enderror>
                        <legend class="mb-2 text-sm font-semibold">Send a code to</legend>
                        @foreach ($channels as $channel => $masked)
                            <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-md border border-(--gray-200) px-3 py-2 text-sm dark:border-(--gray-700)">
                                <input type="radio" name="channel" value="{{ $channel }}" required
                                    @checked(old('channel', array_key_first($channels)) === $channel)>
                                <span>{{ $channel === 'sms' ? 'Text message (SMS)' : 'Email' }}
                                    <span class="block text-xs text-(--gray-500) dark:text-(--gray-400)">{{ $masked }}</span>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>

                    <x-form.button type="submit" color="blue" class="w-full" loading-text="Sending code...">
                        Yes, send a code
                    </x-form.button>
                </form>
            @else
                <p class="text-sm leading-6">A verified email address or mobile number is required. Please contact barangay staff to reactivate your account.</p>
            @endif

            <form method="POST" action="{{ route('verification.cancel') }}" class="mt-4 text-center">
                @csrf
                <button type="submit" class="min-h-11 px-4 text-sm text-(--gray-600) hover:underline dark:text-(--gray-300)">Cancel</button>
            </form>
        </div>
    </section>
@endsection
