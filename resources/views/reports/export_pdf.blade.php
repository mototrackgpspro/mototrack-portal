<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @if ($pad)
            /* Margins keep all content clear of the company pad logo (top) and red footer bar (bottom) */
            @page { margin: {{ $pad['top'] }} {{ $pad['sides'] }} {{ $pad['bottom'] }} {{ $pad['sides'] }}; }
            /* Full-page company pad repeated behind every page */
            .pad {
                position: fixed;
                top: -{{ $pad['top'] }};
                left: -{{ $pad['sides'] }};
                width: {{ $pad['width'] }};
                height: {{ $pad['height'] }};
                z-index: -1000;
            }
            .pad img {
                display: block;
                width: {{ $pad['width'] }};
                height: {{ $pad['height'] }};
            }
        @else
            @page { margin: 16mm 14mm 16mm 14mm; }
        @endif

        /* DejaVu Sans is built into dompdf and supports Bangla + Taka symbol */
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 8.5px;
            line-height: 1.45;
            color: #1f2937;
            margin: 0;
            padding: 0;
        }

        .report-header {
            display: block;
            padding-bottom: 8px;
            margin-bottom: 12px;
            border-bottom: 1.5px solid #e11d2e;
        }
        .report-title {
            display: block;
            font-size: 14px;
            font-weight: bold;
            line-height: 1.35;
            color: #111827;
            margin: 0 0 4px 0;
            padding: 0;
        }
        .report-sub {
            display: block;
            font-size: 9.5px;
            line-height: 1.4;
            color: #374151;
            margin: 0 0 3px 0;
            padding: 0;
        }
        .report-gen {
            display: block;
            font-size: 8px;
            line-height: 1.35;
            color: #6b7280;
            margin: 0;
            padding: 0;
        }

        .summary-wrap {
            display: block;
            background: rgba(249, 250, 251, 0.88);
            border: 1px solid #e5e7eb;
            border-left: 3px solid #e11d2e;
            padding: 7px 10px;
            margin: 0 0 14px 0;
        }
        table.summary {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
        }
        table.summary td {
            padding: 2.5px 8px 2.5px 0;
            font-size: 8.5px;
            line-height: 1.4;
            vertical-align: top;
        }
        table.summary td.s-label {
            color: #6b7280;
            width: 22%;
            white-space: nowrap;
        }
        table.summary td.s-val {
            color: #111827;
            font-weight: bold;
            width: 28%;
        }

        .section {
            display: block;
            margin: 0 0 14px 0;
        }
        .section-title {
            display: block;
            font-size: 10px;
            font-weight: bold;
            line-height: 1.4;
            color: #111827;
            padding: 0 0 5px 0;
            margin: 0;
            page-break-after: avoid;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
        }
        table.data thead {
            display: table-header-group;
        }
        table.data tr {
            page-break-inside: avoid;
        }
        table.data th {
            background: #fce8eb;
            color: #881337;
            font-weight: bold;
            text-align: left;
            padding: 6px 6px;
            border-top: 1.5px solid #e11d2e;
            border-bottom: 1.5px solid #e11d2e;
            font-size: 8px;
            line-height: 1.35;
            vertical-align: middle;
        }
        table.data td {
            padding: 5px 6px;
            border-bottom: 1px solid #e5e7eb;
            font-size: 8px;
            line-height: 1.4;
            color: #1f2937;
            vertical-align: top;
            word-wrap: break-word;
        }
        table.data tbody tr:nth-child(even) td {
            background: rgba(249, 250, 251, 0.72);
        }
        table.data tbody tr.is-total td {
            background: rgba(252, 232, 235, 0.45);
            font-weight: bold;
            color: #111827;
            border-top: 1px solid #d1d5db;
            border-bottom: 1.5px solid #e11d2e;
        }

        .foot {
            display: block;
            margin-top: 8px;
            font-size: 8px;
            line-height: 1.4;
            color: #6b7280;
            text-align: right;
        }
    </style>
</head>
<body>
    @if ($pad)
        <div class="pad"><img src="{{ $pad['image'] }}" alt=""></div>
    @endif

    <div class="report-header">
        <div class="report-title">{{ $title }}</div>
        @if ($subtitle !== '')
            <div class="report-sub">{{ $subtitle }}</div>
        @endif
        <div class="report-gen">Generated on: {{ $generated }}</div>
    </div>

    @if (count($summary))
        <div class="summary-wrap">
            <table class="summary">
                @foreach (array_chunk($summary, 2) as $pair)
                    <tr>
                        <td class="s-label">{{ $pair[0]['label'] }}</td>
                        <td class="s-val">{{ $pair[0]['value'] }}</td>
                        @if (isset($pair[1]))
                            <td class="s-label">{{ $pair[1]['label'] }}</td>
                            <td class="s-val">{{ $pair[1]['value'] }}</td>
                        @else
                            <td class="s-label"></td>
                            <td class="s-val"></td>
                        @endif
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    @foreach ($tables as $table)
        <div class="section">
            @if ($table['title'] !== '')
                <div class="section-title">{{ $table['title'] }}</div>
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
                        @php
                            $firstCell = strtolower(trim((string) ($row[0] ?? '')));
                            $secondCell = strtolower(trim((string) ($row[1] ?? '')));
                            $isTotalRow = ($firstCell === 'total' || $secondCell === 'total');
                        @endphp
                        <tr class="{{ $isTotalRow ? 'is-total' : '' }}">
                            @foreach ($row as $value)
                                <td>{{ $value }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach

    <div class="foot">Total records: {{ $rowCount }}</div>
</body>
</html>
