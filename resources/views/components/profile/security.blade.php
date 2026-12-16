@props([
    'passwordAction',
    'twoFactorAction' => null,
    'twoFactorEnabled' => false,
    'passwordModalOpen' => false,
    'twoFactorModalOpen' => false,
    'deactivationAction' => null,
    'passwordUpdatedAt' => null,
])

@php
    $card =
        'rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--gray-800)';
    $title = 'text-(--gray-900) dark:text-(--gray-50)';
    $muted = 'text-(--gray-500) dark:text-(--gray-400)';
    $line = 'border-(--gray-200) dark:border-slate-700/50';
    $outline =
        'border border-(--gray-300) text-(--gray-700) hover:bg-(--gray-50) dark:border-(--gray-600) dark:text-(--gray-200) dark:hover:bg-(--gray-700)';
    $primary = 'bg-[#17325c] text-white hover:bg-[#10244a] dark:bg-(--blue-600) dark:hover:bg-(--blue-700)';

    $row = "$line flex flex-col gap-4 border-t p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5";
    $icon = 'flex size-10 shrink-0 items-center justify-center rounded-lg border';
    $badge = 'rounded-full border px-2.5 py-0.5 text-xs font-medium';
    $button = 'inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg px-4 text-sm font-semibold';
    $gray =
        'border-(--gray-300) bg-(--gray-50) text-(--gray-700) dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200';
    $amber = 'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-400';
    $green = 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400';
    $red = 'border-rose-500/40 bg-rose-500/10 text-rose-700 dark:text-rose-300';
    $svg =
        'class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
@endphp

@if (session('success'))
    <div role="status"
        class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm font-medium text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
        {{ session('success') }}
    </div>
@endif

<section class="{{ $card }}">
    <div class="flex items-start justify-between gap-4 p-4 sm:px-5">
        <div>
            <h2 class="{{ $title }} text-lg font-semibold">Account Security</h2>
            <p class="{{ $muted }} mt-1 text-sm">Manage your password and sign-in verification.</p>
        </div>
        <span class="{{ $icon }} {{ $gray }}">
            <svg {!! $svg !!}>
                <path
                    d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" />
            </svg>
        </span>
    </div>

    {{-- Password --}}
    <div class="{{ $row }}">
        <div class="flex items-start gap-3">
            <span class="{{ $icon }} {{ $gray }}">
                <svg {!! $svg !!}>
                    <path
                        d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z" />
                    <circle cx="16.5" cy="7.5" r=".5" fill="currentColor" />
                </svg>
            </span>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="{{ $title }} text-sm font-semibold">Password</h3>
                    @if ($passwordUpdatedAt)
                        <span class="{{ $badge }} {{ $gray }}">Updated
                            {{ $passwordUpdatedAt->diffForHumans() }}</span>
                    @endif
                </div>
                <p class="{{ $muted }} mt-1 max-w-lg text-sm">Used to sign in to your account.</p>
            </div>
        </div>
        <button type="button" data-modal-open="profile-password-modal"
            class="{{ $button }} {{ $gray }} border">
            <svg {!! $svg !!}>
                <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
                <path d="M7 11V7a5 5 0 0 1 10 0v4" />
            </svg>
            Change Password
        </button>
    </div>

    {{-- Two-factor --}}
    <div class="{{ $row }}">
        <div class="flex items-start gap-3">
            <span class="{{ $icon }} {{ $twoFactorEnabled ? $green : $amber }}">
                <svg {!! $svg !!}>
                    <rect width="14" height="20" x="5" y="2" rx="2" ry="2" />
                    <path d="M12 18h.01" />
                </svg>
            </span>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="{{ $title }} text-sm font-semibold">Two-Factor Authentication</h3>
                    <span
                        class="{{ $badge }} {{ $twoFactorEnabled ? $green : $amber }}">{{ $twoFactorEnabled ? 'Enabled' : 'Disabled' }}</span>
                </div>
                <p class="{{ $muted }} mt-1 max-w-lg text-sm">@if ($twoFactorAction)
                        Ask for a verification code when you sign in.
                    @elseif ($twoFactorEnabled)
                        A verification code is required when you sign in.
                    @else
                        Two-factor authentication turns on automatically when you verify an email address or mobile number.
                    @endif
                </p>
            </div>
        </div>
        @if ($twoFactorAction)
        <button type="button" data-modal-open="profile-two-factor-modal"
            class="{{ $button }} bg-(--blue-860) dark:bg-(--celadon-500) dark:text-(--blue-860) text-white hover:brightness-110">
            <svg {!! $svg !!}>
                <path
                    d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" />
                @if ($twoFactorEnabled)
                <path d="m9 12 2 2 4-4" />@else
                    <path d="M9 12h6M12 9v6" />
                @endif
            </svg>
            {{ $twoFactorEnabled ? 'Manage 2FA' : 'Enable 2FA' }}
        </button>
        @endif
    </div>
</section>

@if ($deactivationAction)
    <section
        class="flex flex-col gap-4 rounded-lg border border-rose-300 bg-rose-50 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5 dark:border-rose-900/60 dark:bg-rose-950/20">
        <div class="flex items-start gap-3">
            <span class="{{ $icon }} {{ $red }}">
                <svg {!! $svg !!}>
                    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" />
                    <path d="M12 9v4M12 17h.01" />
                </svg>
            </span>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold text-rose-800 dark:text-rose-200">Danger Zone</h2>
                    <span
                        class="{{ $red }} rounded-md border px-2 py-0.5 text-xs font-medium">Irreversible</span>
                </div>
                <p class="{{ $muted }} mt-1 max-w-lg text-sm">Your account becomes inactive and you are signed
                    out.</p>
            </div>
        </div>
        <button type="button" data-modal-open="profile-deactivation-modal"
            class="{{ $button }} {{ $red }} border hover:bg-rose-500/20">
            <svg {!! $svg !!}>
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                <circle cx="9" cy="7" r="4" />
                <path d="m17 8 5 5M22 8l-5 5" />
            </svg>
            Deactivate Account
        </button>
    </section>
@endif

<x-admin.modal id="profile-password-modal" title="Change Password"
    subtitle="Confirm your current password and choose a new password." size="max-w-2xl" :open="$passwordModalOpen">
    <form method="POST" action="{{ $passwordAction }}" class="space-y-5 p-5 sm:p-6" data-validate>
        @csrf
        @method('PUT')
        <input type="hidden" name="_form" value="password">

        <x-form.input light placeholder=" " name="current_password" label="Current Password" type="password" required
            autocomplete="current-password" />

        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.input light placeholder=" " name="password" label="New Password" type="password" required
                data-password-strength maxlength="16" autocomplete="new-password">
                <x-feedbacks.password-requirement />
            </x-form.input>

            <x-form.input light placeholder=" " name="password_confirmation" label="Confirm New Password"
                type="password" required data-password-confirmation maxlength="16" autocomplete="new-password"
                aria-describedby="password_confirmation-feedback">
            </x-form.input>
        </div>

        <div
            class="border-(--gray-100) dark:border-(--gray-700) flex flex-col-reverse justify-end gap-3 border-t pt-4 sm:flex-row">
            <button type="button" data-modal-close
                class="{{ $outline }} rounded-md px-5 py-2.5 text-sm font-semibold">Cancel</button>
            <button type="submit" class="{{ $primary }} rounded-md px-5 py-2.5 text-sm font-semibold">Update
                password</button>
        </div>
    </form>
</x-admin.modal>

@if ($deactivationAction)
    <x-admin.modal id="profile-deactivation-modal" title="Deactivate Account"
        subtitle="Your account will become inactive and you will be signed out." size="max-w-md">
        <form method="POST" action="{{ $deactivationAction }}"
            class="flex flex-col-reverse gap-3 p-5 sm:flex-row sm:justify-end sm:p-6">
            @csrf
            <button type="button" data-modal-close
                class="{{ $outline }} rounded-md px-5 py-2.5 text-sm font-semibold">Cancel</button>
            <x-form.button type="submit" variant="danger" loading-text="Deactivating...">Deactivate
                Account</x-form.button>
        </form>
    </x-admin.modal>
@endif

@if ($twoFactorAction)
<x-admin.modal id="profile-two-factor-modal" title="Two-Factor Authentication"
    subtitle="Choose whether a verified code is required every time you log in." size="max-w-2xl" :open="$twoFactorModalOpen">
    <div class="p-5 sm:p-6">
        @include('components.partials.two-factor-form', ['action' => $twoFactorAction])
    </div>
</x-admin.modal>
@endif
