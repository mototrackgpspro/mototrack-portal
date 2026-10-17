<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        /* DejaVu Sans is built into dompdf and has the Bangla letters and the taka sign */
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2937; }
        h1 { font-size: 16px; margin: 0 0 4px; color: #111827; }
        .sub { font-size: 10px; color: #4b5563; margin: 0 0 2px; }
        .gen { font-size: 8px; color: #6b7280; margin: 0 0 10px; }
        table.summary { border-collapse: collapse; margin-bottom: 10px; }
        table.summary td { padding: 3px 10px 3px 0; font-size: 9px; }
        table.summary td.label { color: #6b7280; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #fdecee; text-align: left; padding: 5px 4px; border-bottom: 1px solid #e5e7eb; font-size: 8px; }
        table.data td { padding: 4px; border-bottom: 1px solid #eef0f3; vertical-align: top; word-wrap: break-word; }
        table.data tr:nth-child(even) td { background: #fafafa; }
        .foot { margin-top: 10px; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    @if ($subtitle !== '')
        <p class="sub">{{ $subtitle }}</p>
    @endif
    <p class="gen">Generated on: {{ $generated }}</p>

    @if (count($summary))
        <table class="summary">
            @foreach ($summary as $item)
                <tr><td class="label">{{ $item['label'] }}</td><td><strong>{{ $item['value'] }}</strong></td></tr>
            @endforeach
        </table>
    @endif

    <table class="data">
        <thead>
            <tr>
                @foreach ($columns as $name)
                    <th>{{ $name }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($row as $value)
                        <td>{{ $value }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="foot">{{ count($rows) }} {{ count($rows) === 1 ? 'row' : 'rows' }}</p>
</body>
</html>
