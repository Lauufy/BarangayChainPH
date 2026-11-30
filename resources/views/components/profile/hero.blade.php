@props([
    'user',
    'photoPath' => null,
    'photoUrl' => null,
    'photoAction' => null,
    'photoInputId' => 'profile-photo',
    'photoLabelId' => null,
    'autoUpload' => true,
    'photoVersion' => null,
    'photoEnabled' => false,
    'editEnabled' => false,
    'editing' => false,
    'editButtonId' => 'edit-button',
    'verified' => null,
])

@php
    $card =
        'rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--gray-800)';
    $muted = 'text-(--gray-500) dark:text-(--gray-400)';
    $title = 'text-(--gray-900) dark:text-(--gray-50)';
    $primary = 'bg-[#17325c] text-white hover:bg-[#10244a] dark:bg-(--blue-600) dark:hover:bg-(--blue-700)';
    $outline =
        'border border-(--gray-300) text-(--gray-700) hover:bg-(--gray-50) dark:border-(--gray-600) dark:text-(--gray-200) dark:hover:bg-(--gray-700)';
    $roleLabel = match ($user->role) {
        'admin' => 'Admin',
        'staff' => 'Staff',
        'citizen' => 'Citizen',
        default => ucfirst((string) $user->role),
    };
@endphp

<section class="{{ $card }} overflow-hidden">
    <div class="relative h-28 bg-[#17325c] bg-cover bg-center sm:h-40"
        style="background-image: url('{{ asset('img/photos/ynares-hall-front.jpg') }}')">
        <div class="absolute inset-0 bg-[#2457a6]/45 mix-blend-multiply dark:bg-[#0a1630]/80"></div>
        <div
            class="bg-linear-to-t absolute inset-0 from-black/60 via-black/20 to-black/10 shadow-[inset_0_-24px_32px_-12px_rgba(0,0,0,0.45)] dark:from-black/80 dark:via-black/40 dark:to-black/20">
        </div>
    </div>

    <div
        class="flex flex-col items-center gap-4 px-5 pb-5 text-center sm:flex-row sm:items-end sm:justify-between sm:px-6 sm:text-left">
        <div class="flex min-w-0 flex-col items-center gap-3 sm:flex-row sm:items-end sm:gap-4">
            @if ($photoPath)
                <img src="{{ $photoUrl }}{{ $photoUrl && str_contains($photoUrl, '?') ? '&' : '?' }}v={{ $photoVersion ?? $user->updated_at?->timestamp }}"
                    alt="Profile photo"
                    class="border-(--white) dark:border-(--gray-800) relative z-10 -mt-12 h-24 w-24 shrink-0 rounded-full border-4 object-cover sm:-mt-14 sm:h-28 sm:w-28">
            @else
                <span aria-hidden="true"
                    class="border-(--white) bg-(--gray-100) dark:border-(--gray-800) dark:bg-(--gray-700) dark:text-(--blue-300) relative z-10 -mt-12 flex h-24 w-24 shrink-0 items-center justify-center rounded-full border-4 text-3xl font-bold text-[#17325c] sm:-mt-14 sm:h-28 sm:w-28 sm:text-4xl">
                    {{ strtoupper(substr($user->name, 0, 1)) }}
                </span>
            @endif

            <div class="min-w-0 sm:pb-1">
                <div class="flex flex-wrap items-center justify-center gap-x-2 gap-y-1 sm:justify-start">
                    <h2 class="{{ $title }} order-1 w-full text-xl font-bold sm:w-auto">{{ $user->name }}</h2>

                    {{-- Badges: below the email on mobile (order-3), beside the name on sm+ (order-2) --}}
                    <div
                        class="order-3 mt-1 flex w-full flex-wrap items-center justify-center gap-2 sm:order-2 sm:mt-0 sm:w-auto sm:justify-start">
                        <span
                            class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">{{ $roleLabel }}</span>
                        @if ($verified !== null)
                            <span @class([
                                'rounded-full px-2.5 py-0.5 text-xs font-bold',
                                'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' => $verified,
                                'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' => !$verified,
                            ])>{{ $verified ? 'Verified' : 'Not verified' }}</span>
                        @endif
                    </div>

                    <p class="{{ $muted }} order-2 w-full break-all text-sm sm:order-3">
                        {{ $user->email ?: 'No email address' }}</p>
                </div>
            </div>
        </div>

        @if ($photoEnabled || $editEnabled)
            <div
                class="border-(--gray-100) dark:border-(--gray-700) grid w-full grid-cols-2 gap-3 border-t pt-4 sm:flex sm:w-auto sm:items-start sm:border-0 sm:pt-0">
                @if ($photoEnabled && $photoAction)
                    <form method="POST" action="{{ $photoAction }}" enctype="multipart/form-data">
                        @csrf
                        <label for="{{ $photoInputId }}"
                            class="{{ $outline }} block cursor-pointer rounded-md px-4 py-2 text-center text-sm font-semibold">
                            <span
                                @if ($photoLabelId) id="{{ $photoLabelId }}" @endif>{{ $photoPath ? 'Change photo' : 'Add photo' }}</span>
                            <input id="{{ $photoInputId }}" type="file" name="photo" accept=".jpg,.jpeg,.png"
                                class="sr-only" @if ($autoUpload) onchange="this.form.submit()" @endif>
                        </label>
                    </form>
                @endif

                @if ($editEnabled)
                    <button type="button" id="{{ $editButtonId }}" @class([
                        $primary,
                        'rounded-md px-5 py-2 text-sm font-semibold',
                        'hidden' => $editing,
                    ])>Edit</button>
                @endif
            </div>
        @endif
    </div>

    <p id="photo-error" role="alert" @class([
        'px-5 pb-4 text-center text-sm text-red-700 sm:px-6 sm:text-right dark:text-red-300',
        'hidden' => !$errors->has('photo'),
    ])>{{ $errors->first('photo') }}</p>
</section>
