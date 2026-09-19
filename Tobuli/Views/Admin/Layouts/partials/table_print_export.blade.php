{{--
    Reusable Print / Export toolbar for report tables.

    Usage:
        @include('admin::Layouts.partials.table_print_export', [
            'tableSelector' => '#monthly_report_table',
            'filename'      => 'monthly_report_2026-09',   // optional file name (no extension)
            'title'         => 'Monthly Report - September 2026', // optional print heading
        ])

    Give the report <table> the same id you pass as $tableSelector.

    Both actions operate on the rendered table only (no filters / surrounding page).
    The toolbar markup is rendered where you include this partial; the JS helper is
    pushed to the layout's 'javascript' stack (footer, after jQuery is loaded) and is
    defined exactly once per page, so it works for as many report tables as you like.
--}}
@php($filename = isset($filename) ? $filename : 'report')
@php($title = isset($title) ? $title : '')

<div class="report-actions">
    @if($title)
        <button type="button" class="btn btn-sm btn-default"
                data-print-table="{{ $tableSelector }}"
                data-print-title="{{ $title }}"
                title="{{ $title }}">
            <i class="fa fa-print"></i> {{ trans('Print') }}
        </button>
    @else
        <button type="button" class="btn btn-sm btn-default"
                data-print-table="{{ $tableSelector }}"
                title="{{ trans('Print') }}">
            <i class="fa fa-print"></i> {{ trans('Print') }}
        </button>
    @endif
    <button type="button" class="btn btn-sm btn-default"
            data-export-table="{{ $tableSelector }}"
            data-export-filename="{{ $filename }}"
            title="{{ trans('Export CSV') }}">
        <i class="fa fa-file-excel-o"></i> {{ trans('Export CSV') }}
    </button>
</div>

@if (!isset($__reportTableToolsDefined))
    @php($__reportTableToolsDefined = true)

    @push('javascript')
    <script>
        if (typeof window.reportTableTools === 'undefined') {

            window.reportTableTools = {
                cellText: function ($cell) {
                    return $cell.text().replace(/\s+/g, ' ').trim();
                },

                buildTableHTML: function (selector, title) {
                    var $table = $(selector);
                    if (!$table.length) return '';

                    var css = 'body{font-family:Arial,Helvetica,sans-serif;font-size:12px;margin:24px;}'
                        + 'h2{font-size:16px;margin:0 0 12px;}'
                        + 'table{border-collapse:collapse;width:100%;}'
                        + 'th,td{border:1px solid #999;padding:5px 8px;text-align:center;font-size:11px;}'
                        + 'th{background:#eee;font-weight:bold;}'
                        + 'th.first-col,td.first-col{text-align:left;}';

                    var heading = title ? '<h2>' + $('<div>').text(title).html() + '</h2>' : '';
                    var table   = $('<div>').append($table.clone()).html();

                    return '<head><style>' + css + '</style></head>'
                        + '<body>' + heading + table + '</body>';
                },

                printTable: function (selector, title) {
                    var $table = $(selector);
                    if (!$table.length) return;

                    var win = window.open('', '_blank', 'width=1100,height=700');
                    if (!win) return;

                    win.document.open();
                    win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8">'
                        + '<title>' + $('<div>').text(title || 'Report').html() + '</title>'
                        + this.buildTableHTML(selector, title)
                        + '</html>');
                    win.document.close();
                    win.focus();
                    win.print();
                },

                exportCSV: function (selector, filename) {
                    var self = this;
                    var rows = [];

                    $(selector + ' tr').each(function () {
                        var row = [];

                        $(this).find('th,td').each(function () {
                            row.push('"' + self.cellText($(this)).replace(/"/g, '""') + '"');
                        });

                        if (row.length) rows.push(row.join(','));
                    });

                    if (!rows.length) return;

                    var blob = new Blob(['\uFEFF' + rows.join('\r\n')], {type: 'text/csv;charset=utf-8;'});
                    var url  = URL.createObjectURL(blob);
                    var link = document.createElement('a');

                    link.href = url;
                    link.download = (filename || 'report') + '.csv';
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    URL.revokeObjectURL(url);
                },

                init: function () {
                    var self = this;

                    $(document).on('click', '[data-print-table]', function () {
                        self.printTable($(this).data('printTable'), $(this).data('printTitle') || '');
                    });

                    $(document).on('click', '[data-export-table]', function () {
                        self.exportCSV($(this).data('exportTable'), $(this).data('exportFilename'));
                    });
                }
            };
        }

        $(function () {
            if (!window.__reportTableToolsBound) {
                window.__reportTableToolsBound = true;
                window.reportTableTools.init();
            }
        });
    </script>
    @endpush
@endif
