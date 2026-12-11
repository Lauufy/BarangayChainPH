<section class="{{ $card }}">
    <h3 class="{{ $h3 }}">Application Details</h3>

    <div class="mt-4 flex flex-wrap gap-4">
        @foreach ($fields as $f)
            @php
                $label = $f['label'] . ($f['required'] ? ' (required)' : ' (optional)');
                $isResidencyYear = $f['key'] === 'resident_since';
                $type = $isResidencyYear ? 'select' : $f['type'];
                $years = $isResidencyYear ? range((int) date('Y'), 1000) : [];
                $options = $isResidencyYear ? array_combine($years, $years) : $f['options'];
            @endphp

            <div
                @if (!empty($f['when'])) data-depends-on="{{ $f['when'][0] }}"
                    data-when="{{ $f['when'][1] }}" @endif
                @class([
                    'min-w-0 grow basis-full',
                    'sm:basis-[calc(50%-0.5rem)]' => empty($f['wide']),
                ])>
                <x-form.input :id="'f-' . $f['key']" :name="$f['key']" :label="$label" :type="$type" :value="$f['value']"
                    :error-message="match (true) {
                        $isResidencyYear => 'Select the year you started living in the barangay.',
                        $type === 'tel' => 'Enter 10 digits starting with 9, for example 9171234567.',
                        $type === 'email' => 'Enter a valid email address.',
                        $type === 'select' => 'Choose an option for ' . strtolower($f['label']) . '.',
                        $type === 'number' => 'Enter a nonnegative amount with up to two decimal places.',
                        $type === 'textarea' => 'Use up to 1,000 characters.',
                        default => 'Enter ' . strtolower($f['label']) . ' using up to 255 characters.',
                    }" :min="$type === 'number' ? 0 : null" :step="$f['step']"
                    :prefix="$type === 'tel' ? '+63' : null" :placeholder="match (true) {
                        $isResidencyYear => 'Select a year',
                        $type === 'tel' => '9171234567',
                        $type === 'select' => 'Select an option',
                        default => ' ',
                    }" :hint="$type === 'tel' ? '' : null" :maxlength="match ($type) {
                        'text', 'email' => 255,
                        'textarea' => 1000,
                        default => null,
                    }"
                    :required="$f['required']" :options="$options" :data-other="!empty($f['other']) ? $f['key'] : null" light />

                @if (!empty($f['other']))
                    <div id="other-{{ $f['key'] }}" @class(['mt-3', 'hidden' => ($f['value'] ?? null) !== 'Others'])>
                        <x-form.input :id="'f-' . $f['key'] . '_other'" :name="$f['key'] . '_other'"
                            :label="($f['otherInput']['label'] ?? 'Please describe') . ' (required)'"
                            :type="$f['otherInput']['type'] ?? 'text'" :value="$f['otherValue'] ?? null"
                            :error-message="$f['otherInput']['error'] ?? 'Describe your answer in 3 to 200 characters.'"
                            :min="$f['otherInput']['min'] ?? null" :step="$f['otherInput']['step'] ?? null"
                            :minlength="empty($f['otherInput']) ? 3 : null" :maxlength="empty($f['otherInput']) ? 200 : null"
                            light raised />
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</section>
