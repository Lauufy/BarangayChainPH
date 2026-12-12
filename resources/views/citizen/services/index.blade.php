@extends('layouts.citizen')

@section('title', 'Barangay Services')

@section('content')
    @php
        // Theme tokens (follow the light / dark toggle)
        $body = 'text-(--gray-600) dark:text-(--gray-300)';
        $link = 'font-semibold text-(--blue-700) underline dark:text-(--blue-300)';
        $btn =
            'inline-flex w-full items-center justify-center rounded-md bg-(--blue-600) px-4 py-2 text-sm font-semibold text-(--white) transition hover:bg-(--blue-700) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--blue-600) focus-visible:ring-offset-2 sm:w-auto dark:bg-(--celadon-500) dark:text-(--blue-850) dark:hover:text-(--celadon-500)';
    @endphp

    <div class="space-y-6">

        {{-- Header --}}
        <header class="border-(--gray-200) dark:border-(--gray-700) space-y-1 border-b pb-2">
            <h1 class="text-(--blue-900) dark:text-(--celadon-500) text-2xl font-bold tracking-tight sm:text-3xl">Barangay
                Services</h1>
            <p class="{{ $body }} text-xs sm:text-sm">Explore common barangay services. Verify your identity before
                submitting
                an online request.</p>
        </header>

        @unless ($verified)
            <x-partials.citizen-notice type="amber" title="Identity verification required" :button-text="$identityStatus === 'pending' ? 'View status' : 'Verify account'" :url="route('citizen.identity-verification')">
                @if ($identityStatus === 'pending')
                    Your application is being reviewed. You can request services once it is approved.
                @else
                    You must verify your identity before you can request any barangay service.
                @endif
            </x-partials.citizen-notice>
        @endunless

        {{-- Services come from config/barangay_services.php (the key is the URL slug) --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach (config('barangay_services.services') as $slug => $service)
                @php
                    $blocker = $blockers->get($service['type']);
                    $needed = implode(' + ', $service['requirements']);
                @endphp

                <article @class([
                    'flex flex-col rounded-md border border-(--gray-200) p-5 dark:border-(--gray-700)',
                    'bg-(--white) dark:bg-(--blue-870)' => $blocker === null,
                    'bg-(--gray-100) dark:bg-(--gray-800)' => $blocker !== null,
                    'opacity-60' => !$verified && $blocker === null,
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

                        @if ($blocker)
                            <p class="{{ $body }} text-sm leading-5" id="service-blocker-{{ $slug }}">
                                {{ $blocker['message'] }}
                            </p>
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                                <button type="button" disabled aria-describedby="service-blocker-{{ $slug }}"
                                    class="bg-(--gray-200) text-(--gray-600) dark:bg-(--gray-700) dark:text-(--gray-300) inline-flex cursor-not-allowed items-center justify-center rounded-md px-3 py-2 text-sm font-semibold">
                                    Request online
                                </button>
                                <a href="{{ route('citizen.applications.show', $blocker['request']) }}" class="{{ $link }} text-sm"
                                    aria-label="View request for {{ $service['title'] }}">View request</a>
                            </div>
                        @elseif (!$verified)
                            <span
                                class="bg-(--gray-100) text-(--gray-600) dark:bg-(--gray-700) dark:text-(--gray-300) inline-flex rounded px-2.5 py-1 text-xs font-semibold">
                                Verification required
                            </span>
                        @else
                            <a href="{{ route('citizen.' . $slug) }}" class="{{ $btn }} w-full">Request
                                online</a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        <x-partials.citizen-notice title="Need help with a request?" button-text="Submit a help request" :url="route('citizen.help.index')">
            Contact your barangay office to confirm current requirements, fees, and processing times.
        </x-partials.citizen-notice>
    </div>
@endsection
