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
                z-index: -1;
            }
            .pad img {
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
            line-height: 1.4;
            color: #1f2937;
            margin: 0;
            padding: 0;
        }

        /* Dompdf 0.8 safe layout: top-level tables advance the Y cursor reliably with zero overlap */
        table.header-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.header-tbl td.h-title {
            font-size: 14px;
            font-weight: bold;
            color: #111827;
            padding: 0 0 3px 0;
            line-height: 1.3;
        }
        table.header-tbl td.h-sub {
            font-size: 9.5px;
            color: #374151;
            padding: 0 0 2px 0;
            line-height: 1.35;
        }
        table.header-tbl td.h-gen {
            font-size: 8px;
            color: #6b7280;
            padding: 0 0 7px 0;
            border-bottom: 1.5px solid #e11d2e;
            line-height: 1.3;
        }

        table.summary-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            background-color: #f9fafb;
            border: 1px solid #e5e7eb;
            border-left: 3px solid #e11d2e;
        }
        table.summary-tbl td {
            padding: 4px 8px;
            font-size: 8.5px;
            line-height: 1.35;
            vertical-align: top;
            border-bottom: 1px solid #f1f5f9;
        }
        table.summary-tbl td.s-label {
            color: #6b7280;
            width: 24%;
        }
        table.summary-tbl td.s-val {
            color: #111827;
            font-weight: bold;
            width: 26%;
        }

        table.sec-title-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            margin-bottom: 4px;
            page-break-after: avoid;
        }
        table.sec-title-tbl td {
            font-size: 10px;
            font-weight: bold;
            color: #111827;
            padding: 2px 0 2px 7px;
            border-left: 3px solid #e11d2e;
            line-height: 1.35;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        table.data thead {
            display: table-header-group;
        }
        table.data tr {
            page-break-inside: avoid;
        }
        table.data th {
            background-color: #fce8eb;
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
            line-height: 1.35;
            color: #1f2937;
            vertical-align: top;
            word-wrap: break-word;
        }
        table.data tbody tr.is-even td {
            background-color: #f9fafb;
        }
        table.data tbody tr.is-total td {
            background-color: #fef2f2;
            font-weight: bold;
            color: #111827;
            border-top: 1px solid #d1d5db;
            border-bottom: 1.5px solid #e11d2e;
        }

        table.foot-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }
        table.foot-tbl td {
            font-size: 8px;
            color: #6b7280;
            text-align: right;
            padding: 2px 0;
        }
    </style>
</head>
<body>
    @if ($pad)
        <div class="pad"><img src="{{ $pad['image'] }}" alt=""></div>
    @endif

    <table class="header-tbl">
        <tr><td class="h-title">{{ $title }}</td></tr>
        @if ($subtitle !== '')
            <tr><td class="h-sub">{{ $subtitle }}</td></tr>
        @endif
        <tr><td class="h-gen">Generated on: {{ $generated }}</td></tr>
    </table>

    @if (count($summary))
        <table class="summary-tbl">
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
    @endif

    @foreach ($tables as $table)
        @if ($table['title'] !== '')
            <table class="sec-title-tbl">
                <tr><td>{{ $table['title'] }}</td></tr>
            </table>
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
                @foreach ($table['rows'] as $rowIndex => $row)
                    @php
                        $firstCell = strtolower(trim((string) ($row[0] ?? '')));
                        $secondCell = strtolower(trim((string) ($row[1] ?? '')));
                        $isTotalRow = ($firstCell === 'total' || $secondCell === 'total');
                        $rowClass = $isTotalRow ? 'is-total' : ($rowIndex % 2 === 1 ? 'is-even' : '');
                    @endphp
                    <tr class="{{ $rowClass }}">
                        @foreach ($row as $value)
                            <td>{{ $value }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <table class="foot-tbl">
        <tr><td>Total records: {{ $rowCount }}</td></tr>
    </table>
</body>
</html>
