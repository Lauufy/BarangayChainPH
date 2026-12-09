<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 18px; margin-bottom: 4px; }
        p { color: #6b7280; margin-top: 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #d1d5db; padding: 6px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p>Generated {{ $generatedAt->timezone('Asia/Manila')->format('F j, Y, g:i:s A') }} (PHT) by {{ $generatedBy ?? 'Unknown actor' }}</p>
    @if (isset($selection))
        <p>{{ $selection }}</p>
    @endif
    @if (!empty($filters))
        <p>Filters: {{ collect($filters)->map(fn ($value, $key) => $key.': '.(is_scalar($value) ? ($value === '' ? 'all' : $value) : json_encode($value)))->implode(' | ') }}</p>
    @endif
    <table>
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                @if (isset($emptyMessage))
                    <tr><td colspan="{{ count($headings) }}">{{ $emptyMessage }}</td></tr>
                @endif
            @endforelse
        </tbody>
    </table>
</body>
</html>
