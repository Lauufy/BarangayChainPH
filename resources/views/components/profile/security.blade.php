@props([
    'passwordAction',
    'twoFactorAction',
    'twoFactorEnabled' => false,
    'passwordModalOpen' => false,
    'twoFactorModalOpen' => false,
])

@php
    $card = 'rounded-lg border border-(--gray-200) bg-(--white) shadow-sm dark:border-(--gray-700) dark:bg-(--gray-800)';
    $title = 'text-(--gray-900) dark:text-(--gray-50)';
    $muted = 'text-(--gray-500) dark:text-(--gray-400)';
    $outline = 'border border-(--gray-300) text-(--gray-700) hover:bg-(--gray-50) dark:border-(--gray-600) dark:text-(--gray-200) dark:hover:bg-(--gray-700)';
    $primary = 'bg-[#17325c] text-white hover:bg-[#10244a] dark:bg-(--blue-600) dark:hover:bg-(--blue-700)';
@endphp

@if (session('success'))
    <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm font-medium text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
        {{ session('success') }}
    </div>
@endif

<section class="{{ $card }} flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
    <div>
        <h2 class="{{ $title }} text-base font-semibold">Account security</h2>
        <p class="{{ $muted }} mt-1 text-sm">Two-factor authentication is
            <span @class([
                'font-semibold',
                'text-emerald-700 dark:text-emerald-300' => $twoFactorEnabled,
                'text-(--gray-700) dark:text-(--gray-200)' => !$twoFactorEnabled,
            ])>{{ $twoFactorEnabled ? 'enabled' : 'disabled' }}</span>.
        </p>
    </div>

    <div class="grid w-full grid-cols-1 gap-3 sm:w-auto sm:grid-cols-2">
        <button type="button" data-modal-open="profile-password-modal"
            class="{{ $outline }} min-h-11 rounded-md px-4 py-2.5 text-sm font-semibold">Change Password</button>
        <button type="button" data-modal-open="profile-two-factor-modal"
            class="{{ $primary }} min-h-11 rounded-md px-4 py-2.5 text-sm font-semibold">Two-Factor Authentication</button>
    </div>
</section>

<x-admin.modal id="profile-password-modal" title="Change Password"
    subtitle="Confirm your current password and choose a new password." size="max-w-2xl" :open="$passwordModalOpen">
    <form method="POST" action="{{ $passwordAction }}" class="space-y-5 p-5 sm:p-6" data-validate>
        @csrf
        @method('PUT')
        <input type="hidden" name="_form" value="password">

        <x-form.input light placeholder=" " name="current_password" label="Current Password" type="password"
            required autocomplete="current-password" />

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

        <div class="flex flex-col-reverse justify-end gap-3 border-t border-(--gray-100) pt-4 sm:flex-row dark:border-(--gray-700)">
            <button type="button" data-modal-close class="{{ $outline }} rounded-md px-5 py-2.5 text-sm font-semibold">Cancel</button>
            <button type="submit" class="{{ $primary }} rounded-md px-5 py-2.5 text-sm font-semibold">Update password</button>
        </div>
    </form>
</x-admin.modal>

<x-admin.modal id="profile-two-factor-modal" title="Two-Factor Authentication"
    subtitle="Choose whether a verified code is required every time you log in." size="max-w-2xl" :open="$twoFactorModalOpen">
    <div class="p-5 sm:p-6">
        @include('components.partials.two-factor-form', ['action' => $twoFactorAction])
    </div>
</x-admin.modal>
