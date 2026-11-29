@extends('layouts.citizen')

@use('App\Models\ServiceRequest')

@section('title', 'Barangay Services')

@section('content')
    @php
        $user = auth()->user();
        $verified = $user->isIdentityVerified();
        $identityStatus = $user->identityStatus();

        // Services the user already has an open request for
        $pendingServices = ServiceRequest::query()
            ->whereBelongsTo($user)
            ->whereIn('status', [
                ServiceRequest::PENDING,
                ServiceRequest::PROCESSING,
                ServiceRequest::RESUBMISSION_REQUIRED,
            ])
            ->pluck('service_type')
            ->all();

        // Theme tokens (follow the light / dark toggle)
        $ink = 'text-(--gray-900) dark:text-(--gray-50)';
        $body = 'text-(--gray-600) dark:text-(--gray-300)';
        $muted = 'text-(--gray-500) dark:text-(--gray-400)';
        $link = 'font-semibold text-(--blue-700) underline dark:text-(--blue-300)';
        $btn =
            'inline-flex items-center justify-center rounded-md bg-(--blue-600) px-4 py-2 text-sm font-semibold text-(--white) transition hover:bg-(--blue-700) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-600) focus-visible:ring-offset-2 dark:bg-(--celadon-500) dark:text-(--blue-850) dark:hover:text-(--celadon-500)';
    @endphp

    <div class="space-y-6">

        {{-- Header --}}
        <header class="border-(--gray-200) dark:border-(--gray-700) space-y-1 border-b pb-2">
            <h1 class="text-(--blue-900) dark:text-(--celadon-500) text-2xl font-bold tracking-tight sm:text-3xl">Barangay
                Services</h1>
            <p class="{{ $body }}  text-xs sm:text-sm">Explore common barangay services. Verify your identity before submitting
                an online request.</p>
        </header>

        @unless ($verified)
            <x-partials.citizen-notice type="amber" title="Identity verification required">
                @if ($identityStatus === 'pending')
                    Your application is being reviewed. You can request services once it is approved.
                @else
                    You must verify your identity before you can request any barangay service.
                @endif

                <a href="{{ route('citizen.identity-verification') }}" class="{{ $btn }} mt-3 block w-fit">
                    {{ $identityStatus === 'pending' ? 'View status' : 'Verify account' }}
                </a>
            </x-partials.citizen-notice>
        @endunless

        {{-- Services come from config/barangay_services.php (the key is the URL slug) --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach (config('barangay_services.services') as $slug => $service)
                @php
                    $hasPending = in_array($service['type'], $pendingServices, true);
                    $needed = implode(' + ', $service['requirements']);
                @endphp

                <article @class([
                    'flex flex-col rounded-md border border-(--gray-200) bg-(--white) p-5 dark:border-(--gray-700) dark:bg-(--blue-870)',
                    'opacity-60' => !$verified || $hasPending,
                ])>
                    <div class="flex items-center justify-between">
                        <span
                            class="text-(--blue-850) dark:text-(--celadon-500) font-mono text-xs">{{ sprintf('%02d', $loop->iteration) }}</span>
                        <span
                            class="bg-(--blue-100) text-(--gray-600) dark:bg-(--gray-700) dark:text-(--celadon-500) rounded-full px-2.5 py-1 text-xs font-medium">QR-verifiable</span>
                    </div>

                    <h2 class="text-(--blue-900) dark:text-(--gray-50) mt-4 text-xl font-bold">{{ $service['title'] }}</h2>
                    <p class="{{ $body }} mt-2 flex-1 text-sm leading-6">{{ $service['description'] }}</p>

                    <div class="border-(--gray-200) dark:border-(--gray-700) mt-6 space-y-3 border-t pt-4">
                        @if ($needed)
                            <p class="{{ $body }} text-xs leading-5"><span class="font-semibold">Needed:</span>
                                {{ $needed }}</p>
                        @endif

                        @if (!$verified)
                            <span
                                class="bg-(--gray-100) text-(--gray-600) dark:bg-(--gray-700) dark:text-(--gray-300) inline-flex rounded px-2.5 py-1 text-xs font-semibold">
                                Verification required
                            </span>
                        @elseif ($hasPending)
                            <div class="flex gap-2">
                                <button type="button" disabled
                                    class="bg-(--gray-200) text-(--gray-500) dark:bg-(--gray-700) dark:text-(--gray-400) inline-flex flex-1 cursor-not-allowed items-center justify-center rounded-md px-3 py-2 text-sm font-semibold">
                                    Request pending
                                </button>
                                <a href="{{ route('citizen.applications') }}" class="{{ $btn }} flex-1 px-3">
                                    View Applications
                                </a>
                            </div>
                        @else
                            <a href="{{ route('citizen.' . $slug) }}" class="{{ $btn }} w-full">Request
                                online</a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        <x-partials.citizen-notice title="Need help with a request?">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p>Contact your barangay office to confirm current requirements, fees, and processing times.</p>

                <a href="{{ route('citizen.applications') }}" class="{{ $btn }} shrink-0">
                    View my applications
                </a>
            </div>
        </x-partials.citizen-notice>
    </div>
@endsection
