@extends('layouts.citizen')

@section('flush', 'true')

@section('content')
    <header class="relative isolate overflow-hidden bg-(--blue-850) px-(--gutter) text-center text-white">
        <x-partials.blueprint aria-hidden="true" base="bg-(--celadon-500)" src="{{ asset('img/photos/ynares-hall-front.jpg') }}"
            pos="object-center lg:object-right" class="pointer-events-none absolute -inset-2 -z-20 opacity-30 blur-xs" />
        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-linear-to-r from-(--blue-850) via-(--blue-850)/90 to-(--blue-850)/45"></div>
        <div class="mx-auto max-w-3xl pt-[clamp(3rem,1.5rem+6vw,8rem)] pb-[clamp(1.5rem,0.5rem+4vw,6rem)]">
            @hasSection('help-intro')
                @yield('help-intro')
            @else
                <h1 class="text-balance text-(length:--fs-display) font-bold">@yield('title')</h1>
            @endif
        </div>
    </header>
    <div class="px-(--gutter) py-[clamp(1.5rem,1rem+3vw,3.5rem)]">
        @yield('help-content')
    </div>
@endsection