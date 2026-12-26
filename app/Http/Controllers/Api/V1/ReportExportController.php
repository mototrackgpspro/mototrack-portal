<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Report export for the mobile app: the app sends the table it is showing, the server makes a PDF, Excel (.xlsx)
 * or CSV file out of it and gives back a short-lived link the phone opens (the browser downloads the file).
 *
 *   POST /api/report-export            (login needed)
 *     format      pdf | xlsx | csv
 *     title       report title                           e.g. "Daily Activity"
 *     subtitle    vehicle / period line (optional)
 *     generated   "12 Oct 2026 20:40" (optional)
 *     summary     [{ label, value }]  boxes above the table (optional)
 *     columns     ["SL", "Date", ...]
 *     rows        [["1", "06 Oct", ...], ...]            every cell is text
 *     tables      [{ title, columns, rows }, ...]        optional, in place of columns / rows: several tables, one after
 *                                                        the other (PDF; Excel and CSV get the first table)
 *     pad         0                                      optional: every PDF is printed on the company pad (the
 *                                                        pictures in public/images, see PADS); 0 makes a plain one
 *   -> { status: 1, url, filename, expires_in }
 *
 *   GET /report-export/{token}         (public: the 40 character token is the secret, valid for 15 minutes)
 *   -> the file
 */
class ReportExportController extends Controller
{
    const MAX_ROWS    = 5000;
    const MAX_COLUMNS = 40;
    const MAX_CELL    = 500;
    const TTL_MINUTES = 15;
    const MAX_TABLES  = 3;

    // The company pad: a full A4 page picture (logo, watermark, footer bar) drawn behind every page of a PDF, one for
    // each page direction. The margins keep the report clear of the logo and the footer bar (measured on the pad).
    const PADS = [
        'portrait'  => ['file' => 'images/report-pad.png', 'width' => '210mm', 'height' => '297mm', 'top' => '40mm', 'bottom' => '20mm', 'sides' => '15mm'],
        'landscape' => ['file' => 'images/report-pad-landscape.png', 'width' => '297mm', 'height' => '210mm', 'top' => '40mm', 'bottom' => '22mm', 'sides' => '15mm'],
    ];

    const TYPES = [
        'pdf'  => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv'  => 'text/csv; charset=UTF-8',
    ];

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'format'         => 'required|in:pdf,xlsx,csv',
            'title'          => 'required|string|max:120',
            'subtitle'       => 'nullable|string|max:300',
            'generated'      => 'nullable|string|max:60',
            'summary'        => 'nullable|array|max:20',
            'summary.*.label' => 'nullable|string|max:120',
            'summary.*.value' => 'nullable',
            'columns'        => 'required_without:tables|array|min:1|max:' . self::MAX_COLUMNS,
            'columns.*'      => 'nullable',
            'rows'           => 'required_without:tables|array|max:' . self::MAX_ROWS,
            'rows.*'         => 'array|max:' . self::MAX_COLUMNS,
            'tables'         => 'nullable|array|min:1|max:' . self::MAX_TABLES,
            'tables.*.title'   => 'nullable|string|max:120',
            'tables.*.columns' => 'required_with:tables|array|min:1|max:' . self::MAX_COLUMNS,
            'tables.*.rows'    => 'present|array|max:' . self::MAX_ROWS,
            'tables.*.rows.*'  => 'array|max:' . self::MAX_COLUMNS,
            'pad'            => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return Response::json(['status' => 0, 'message' => 'The report could not be exported', 'errors' => $validator->errors()], 422);
        }

        $format   = $request->input('format');
        $title    = $this->cell($request->input('title'));
        $subtitle = $this->cell($request->input('subtitle', ''));
        $generated = $this->cell($request->input('generated', Carbon::now()->format('d M Y H:i')));

        // One table (columns / rows) or several (tables), always handled as a list of tables
        $tables = [];
        if (is_array($request->input('tables'))) {
            foreach ($request->input('tables') as $table) {
                $tables[] = $this->table($table['title'] ?? '', (array) ($table['columns'] ?? []), (array) ($table['rows'] ?? []));
            }
        } else {
            $tables[] = $this->table('', (array) $request->input('columns'), (array) $request->input('rows'));
        }

        $rowCount = array_sum(array_map(function ($table) { return count($table['rows']); }, $tables));
        if ($rowCount > self::MAX_ROWS) {
            return Response::json(['status' => 0, 'message' => 'The report has too many rows, pick fewer days'], 422);
        }

        // Excel and CSV hold one table: the first
        $columns = $tables[0]['columns'];
        $rows    = $tables[0]['rows'];
        $usePad  = $format === 'pdf' && $request->input('pad', 1) !== null && (string) $request->input('pad', 1) !== '0';

        $summary = [];
        foreach ((array) $request->input('summary', []) as $item) {
            $summary[] = ['label' => $this->cell($item['label'] ?? ''), 'value' => $this->cell($item['value'] ?? '')];
        }

        $directory = storage_path('app/report-exports');
        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0775, true);
        }
        $this->cleanOld($directory);

        $token    = Str::random(40);
        $slug     = Str::slug($title) ?: 'report';
        $filename = $slug . '-' . Carbon::now()->format('Y-m-d-His') . '.' . $format;
        $path     = $directory . DIRECTORY_SEPARATOR . $token . '__' . $filename;

        try {
            if ($format === 'pdf') {
                $this->makePdf($path, compact('title', 'subtitle', 'generated', 'summary', 'tables', 'rowCount'), $usePad);
            } elseif ($format === 'xlsx') {
                $this->makeXlsx($path, $title, $subtitle, $generated, $summary, $columns, $rows);
            } else {
                $this->makeCsv($path, $title, $subtitle, $summary, $columns, $rows);
            }

            // MotoTrack: also store in shared Redis cache (15 min) so GET /report-export/{token} works
            // even if the load balancer routes the download to the other web server.
            if (is_file($path) && filesize($path) <= 15 * 1024 * 1024) {
                try {
                    \Cache::put('report_export_file:' . $token, [
                        'filename'  => $filename,
                        'extension' => $format,
                        'content'   => base64_encode((string) file_get_contents($path)),
                    ], now()->addMinutes(self::TTL_MINUTES));
                } catch (\Throwable $e) {
                    // non-blocking: local file still exists
                }
            }
        } catch (\Throwable $e) {
            \Log::error('Report export failed: ' . $e->getMessage());

            return Response::json(['status' => 0, 'message' => 'The file could not be made'], 500);
        }

        return Response::json([
            'status'     => 1,
            'url'        => url('report-export/' . $token),
            'filename'   => $filename,
            'expires_in' => self::TTL_MINUTES * 60,
        ], 200);
    }

    /** The file itself. Public: the token (40 random characters) is the secret and works for 15 minutes. */
    public function download($token)
    {
        if (!preg_match('/^[A-Za-z0-9]{40}$/', (string) $token)) {
            abort(404);
        }

        $found = glob(storage_path('app/report-exports') . DIRECTORY_SEPARATOR . $token . '__*');

        if (!$found || !is_file($found[0])) {
            // MotoTrack: fallback to shared Redis cache when the export was generated on the other web node
            try {
                $cached = \Cache::get('report_export_file:' . $token);
                if (is_array($cached) && !empty($cached['content']) && !empty($cached['filename'])) {
                    $bytes = base64_decode((string) $cached['content'], true);
                    if ($bytes !== false) {
                        $ext = (string) ($cached['extension'] ?? pathinfo($cached['filename'], PATHINFO_EXTENSION));
                        return response($bytes, 200, [
                            'Content-Type'        => self::TYPES[$ext] ?? 'application/octet-stream',
                            'Content-Disposition' => 'attachment; filename="' . addslashes($cached['filename']) . '"',
                            'Cache-Control'       => 'no-store',
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                // fall through to 404
            }
            abort(404);
        }

        $path = $found[0];

        if (filemtime($path) < time() - self::TTL_MINUTES * 60) {
            @unlink($path);
            abort(404);
        }

        $filename  = substr(basename($path), strlen($token) + 2);
        $extension = pathinfo($filename, PATHINFO_EXTENSION);

        return response()->download($path, $filename, [
            'Content-Type'  => self::TYPES[$extension] ?? 'application/octet-stream',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** A table with safe cells, every line as long as the header. */
    private function table($title, array $columns, array $rows): array
    {
        $columns = array_map([$this, 'cell'], array_values($columns));
        $count   = count($columns);

        $lines = [];
        foreach ($rows as $row) {
            $line = array_map([$this, 'cell'], array_values((array) $row));
            $lines[] = array_slice(array_pad($line, $count, ''), 0, $count);
        }

        return ['title' => $this->cell($title), 'columns' => $columns, 'rows' => $lines];
    }

    /**
     * The company pad of one page direction with its picture as a data: URI (dompdf reads it without file access
     * rules), or null when the picture is missing (the PDF is then made without the pad).
     */
    private function pad(string $orientation): ?array
    {
        $pad  = self::PADS[$orientation];
        $path = public_path($pad['file']);
        if (!is_file($path)) {
            return null;
        }
        $pad['image'] = 'data:image/png;base64,' . base64_encode(file_get_contents($path));

        return $pad;
    }

    /** One cell as safe text: no markup, a limited length and no spreadsheet formulas. */
    private function cell($value): string
    {
        if (is_array($value) || is_object($value)) {
            return '';
        }

        $text = trim(strip_tags((string) $value));
        $text = mb_substr($text, 0, self::MAX_CELL);

        // a cell that starts with = + @ would be run as a formula by Excel
        if ($text !== '' && in_array($text[0], ['=', '+', '@'], true)) {
            $text = "'" . $text;
        }

        return $text;
    }

    private function cleanOld(string $directory): void
    {
        $limit = time() - 3600;

        foreach (glob($directory . DIRECTORY_SEPARATOR . '*__*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $limit) {
                @unlink($file);
            }
        }
    }

    private function makeCsv(string $path, string $title, string $subtitle, array $summary, array $columns, array $rows): void
    {
        $handle = fopen($path, 'w');
        fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 mark, so Excel reads Bangla and the taka sign correctly

        fputcsv($handle, [$title]);
        if ($subtitle !== '') {
            fputcsv($handle, [$subtitle]);
        }
        foreach ($summary as $item) {
            fputcsv($handle, [$item['label'], $item['value']]);
        }
        fputcsv($handle, []);
        fputcsv($handle, $columns);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        fclose($handle);
    }

    private function makeXlsx(string $path, string $title, string $subtitle, string $generated, array $summary, array $columns, array $rows): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $title), 0, 31) ?: 'Report');

        $line = 1;
        $sheet->setCellValueByColumnAndRow(1, $line, $title);
        $sheet->getStyleByColumnAndRow(1, $line)->getFont()->setBold(true)->setSize(14);
        $line++;

        if ($subtitle !== '') {
            $sheet->setCellValueByColumnAndRow(1, $line++, $subtitle);
        }
        $sheet->setCellValueByColumnAndRow(1, $line++, 'Generated on: ' . $generated);

        foreach ($summary as $item) {
            $sheet->setCellValueByColumnAndRow(1, $line, $item['label']);
            $sheet->getStyleByColumnAndRow(1, $line)->getFont()->setBold(true);
            $sheet->setCellValueByColumnAndRow(2, $line, $item['value']);
            $line++;
        }

        $line++;
        $headerLine = $line;
        foreach ($columns as $index => $name) {
            $sheet->setCellValueByColumnAndRow($index + 1, $line, $name);
        }
        $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(max(1, count($columns)));
        $sheet->getStyle('A' . $headerLine . ':' . $lastColumn . $headerLine)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FDECEE']],
        ]);
        $line++;

        foreach ($rows as $row) {
            foreach ($row as $index => $value) {
                // cells are text, so a vehicle number such as 0123 keeps its zero
                $sheet->setCellValueExplicitByColumnAndRow($index + 1, $line, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $line++;
        }

        foreach (range(1, max(1, count($columns))) as $index) {
            $sheet->getColumnDimensionByColumn($index)->setAutoSize(true);
        }

        (new Xlsx($spreadsheet))->save($path);
    }

    private function makePdf(string $path, array $data, bool $usePad): void
    {
        // A wide table turns the page; the pad of that direction goes behind it
        $widest      = max(array_map(function ($table) { return count($table['columns']); }, $data['tables']));
        $orientation = $widest > 6 ? 'landscape' : 'portrait';
        $data['pad'] = $usePad ? $this->pad($orientation) : null;

        // The dompdf on this server is older than PHP 8.1 and calls file_get_contents() with null where PHP now wants a
        // bool. Install a temporary error handler that swallows E_DEPRECATED / E_USER_DEPRECATED (even if dompdf or
        // Laravel's error handler ignores error_reporting()), then restore it in finally.
        $reporting = error_reporting();
        error_reporting($reporting & ~E_DEPRECATED & ~E_USER_DEPRECATED);
        $prevHandler = null;
        $prevHandler = set_error_handler(function ($severity, $message, $file, $line) use (&$prevHandler) {
            if ($severity & (E_DEPRECATED | E_USER_DEPRECATED)) {
                return true;
            }
            return $prevHandler ? $prevHandler($severity, $message, $file, $line) : false;
        });
        try {
            $pdf = app('dompdf.wrapper')
                ->loadView('reports.export_pdf', $data)
                ->setPaper('a4', $orientation);

            file_put_contents($path, $pdf->output());
        } finally {
            restore_error_handler();
            error_reporting($reporting);
        }
    }
}
