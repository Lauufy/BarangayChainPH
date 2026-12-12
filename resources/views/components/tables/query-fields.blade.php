@props(['params' => [], 'except' => []])

@foreach (\Illuminate\Support\Arr::except($params, $except) as $name => $value)
    @if (is_scalar($value) && $value !== '')
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endif
@endforeach
