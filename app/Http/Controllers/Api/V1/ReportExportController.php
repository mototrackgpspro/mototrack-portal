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
            'columns'        => 'required|array|min:1|max:' . self::MAX_COLUMNS,
            'columns.*'      => 'nullable',
            'rows'           => 'required|array|max:' . self::MAX_ROWS,
            'rows.*'         => 'array|max:' . self::MAX_COLUMNS,
        ]);

        if ($validator->fails()) {
            return Response::json(['status' => 0, 'message' => 'The report could not be exported', 'errors' => $validator->errors()], 422);
        }

        $format   = $request->input('format');
        $title    = $this->cell($request->input('title'));
        $subtitle = $this->cell($request->input('subtitle', ''));
        $generated = $this->cell($request->input('generated', Carbon::now()->format('d M Y H:i')));

        $columns = array_map([$this, 'cell'], array_values($request->input('columns')));
        $count   = count($columns);

        $rows = [];
        foreach ($request->input('rows') as $row) {
            $line = array_map([$this, 'cell'], array_values((array) $row));
            // every line has as many cells as there are columns
            $rows[] = array_slice(array_pad($line, $count, ''), 0, $count);
        }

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
                $this->makePdf($path, compact('title', 'subtitle', 'generated', 'summary', 'columns', 'rows'));
            } elseif ($format === 'xlsx') {
                $this->makeXlsx($path, $title, $subtitle, $generated, $summary, $columns, $rows);
            } else {
                $this->makeCsv($path, $title, $subtitle, $summary, $columns, $rows);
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

    private function makePdf(string $path, array $data): void
    {
        $pdf = app('dompdf.wrapper')
            ->loadView('reports.export_pdf', $data)
            ->setPaper('a4', count($data['columns']) > 6 ? 'landscape' : 'portrait');

        file_put_contents($path, $pdf->output());
    }
}
