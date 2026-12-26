<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @if ($pad)
            /* the margins keep the report clear of the pad's logo and footer bar (set in ReportExportController::PADS) */
            @page { margin: {{ $pad['top'] }} {{ $pad['sides'] }} {{ $pad['bottom'] }} {{ $pad['sides'] }}; }
            /* the pad picture fills the whole sheet behind the text, on every page (a fixed element repeats) */
            .pad { position: fixed; top: -{{ $pad['top'] }}; left: -{{ $pad['sides'] }}; width: {{ $pad['width'] }}; height: {{ $pad['height'] }}; z-index: -1; }
            .pad img { width: {{ $pad['width'] }}; height: {{ $pad['height'] }}; }
        @endif
        /* DejaVu Sans is built into dompdf and has the Bangla letters and the taka sign */
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2937; }
        h1 { font-size: 16px; margin: 0 0 4px; color: #111827; }
        h2 { font-size: 11px; margin: 14px 0 6px; color: #111827; }
        .sub { font-size: 10px; color: #4b5563; margin: 0 0 2px; }
        .gen { font-size: 8px; color: #6b7280; margin: 0 0 10px; }
        table.summary { border-collapse: collapse; margin-bottom: 10px; }
        table.summary td { padding: 3px 10px 3px 0; font-size: 9px; }
        table.summary td.label { color: #6b7280; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: rgba(238, 25, 61, 0.10); text-align: left; padding: 5px 4px; border-bottom: 1px solid #e5e7eb; font-size: 8px; }
        table.data td { padding: 4px; border-bottom: 1px solid #eef0f3; vertical-align: top; word-wrap: break-word; }
        table.data tr:nth-child(even) td { background: rgba(0, 0, 0, 0.03); }
        .foot { margin-top: 10px; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    @if ($pad)
        <div class="pad"><img src="{{ $pad['image'] }}" alt=""></div>
    @endif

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

    @foreach ($tables as $table)
        @if ($table['title'] !== '')
            <h2>{{ $table['title'] }}</h2>
        @endif
        <table class="data">
            <thead>
                <tr>
                    @foreach ($table['columns'] as $name)
                        <th>{{ $name }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($table['rows'] as $row)
                    <tr>
                        @foreach ($row as $value)
                            <td>{{ $value }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <p class="foot">{{ $rowCount }} {{ $rowCount === 1 ? 'row' : 'rows' }}</p>
</body>
</html>
