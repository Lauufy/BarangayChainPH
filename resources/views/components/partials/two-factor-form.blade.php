@props(['action'])
@php($authUser = auth()->user())

<form method="POST" action="{{ $action }}" class="space-y-5" data-validate>
    @csrf
    @method('PUT')
    <input type="hidden" name="_form" value="two_factor">

    {{-- The hidden 0 makes an unchecked switch still submit a value --}}
    <input type="hidden" name="two_factor_enabled" value="0">

    <p class="text-sm text-(--gray-600) dark:text-(--gray-300)">
        Protect <strong class="text-(--gray-900) dark:text-(--gray-50)">{{ $authUser->name }}</strong>
        with a 6-digit verification code sent to your verified email each time you sign in.
    </p>

    <label class="flex cursor-pointer items-center justify-between gap-4 rounded-xl border border-(--gray-200) bg-(--gray-50) p-4 dark:border-(--gray-700) dark:bg-(--gray-900)">
        <span class="min-w-0">
            <span class="block text-sm font-semibold text-(--gray-900) dark:text-(--gray-50)">Enable Two-Factor Authentication</span>
            <span class="block break-all text-xs text-(--gray-500) dark:text-(--gray-400)">Sends OTP to {{ $authUser->email }}</span>
        </span>
        <span class="relative shrink-0">
            <input type="checkbox" role="switch" name="two_factor_enabled" value="1" class="peer sr-only"
                @checked(old('two_factor_enabled', $authUser->two_factor_enabled))>
            <span class="block h-6 w-11 rounded-full bg-slate-300 transition after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:bg-[#17325c] peer-checked:after:translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 peer-focus-visible:ring-offset-2 dark:bg-slate-600 dark:peer-checked:bg-blue-600"></span>
        </span>
    </label>
    @error('two_factor_enabled')
        <p class="text-sm text-red-600" role="alert">{{ $message }}</p>
    @enderror

    <x-form.input light name="current_password" id="two-factor-password" label="Current Password"
        type="password" required autocomplete="current-password"
        placeholder="Enter current password to confirm" />

    <div class="flex flex-col-reverse justify-end gap-3 border-t border-(--gray-100) pt-4 sm:flex-row dark:border-(--gray-700)">
        <button type="button" data-modal-close
            class="rounded-lg border border-(--gray-300) px-5 py-2.5 text-sm font-semibold text-(--gray-700) hover:bg-(--gray-50) dark:border-(--gray-600) dark:text-(--gray-200) dark:hover:bg-(--gray-700)">
            Cancel
        </button>
        <button type="submit"
            class="rounded-lg bg-[#17325c] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#10244a] dark:bg-blue-600 dark:hover:bg-blue-700">
            Save 2FA Settings
        </button>
    </div>
</form>