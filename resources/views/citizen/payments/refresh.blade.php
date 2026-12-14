<form method="post" action="{{ route('citizen.payments.refresh', $payment) }}">
    @csrf
    <x-form.button type="submit" color="blue" loading-text="Verifying payment…">Refresh status</x-form.button>
</form>
