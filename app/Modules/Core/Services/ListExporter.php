<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Company;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads a list page as a PDF or an Excel workbook, so every list exports the
 * same way: the company's letterhead on the PDF, a coloured header row on the sheet.
 */
class ListExporter
{
    public function __construct(private readonly DocumentRenderer $renderer) {}

    /**
     * @param  list<string>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<int>  $numericColumns  Column positions shown right-aligned in the PDF
     * @param  array<string, string|int>  $stats  Summary tiles at the top of the PDF
     * @param  list<array{role: string, name: ?string, title?: ?string, signature?: ?string, date?: ?string}>  $signOff  Signature boxes under the PDF table
     */
    public function download(
        Company $company,
        string $format,
        string $title,
        array $columns,
        array $rows,
        ?string $subtitle = null,
        array $numericColumns = [],
        array $stats = [],
        bool $landscape = false,
        string $emptyMessage = 'Nothing matches these filters.',
        array $signOff = [],
    ): Response|StreamedResponse {
        $rows = array_map(fn (array $row) => array_map(fn ($cell) => (string) ($cell ?? ''), array_values($row)), $rows);
        $filename = Str::slug($title.'-'.$company->code.'-'.now()->format('Y-m-d'));

        if ($format === 'xlsx') {
            return $this->xlsx($company, $title, $columns, $rows, $filename.'.xlsx');
        }

        $pdf = $this->renderer->renderForCompany($company, 'pdf.documents.inventory-report', [
            'documentTitle' => $title,
            'reportTitle' => $title,
            'reportSubtitle' => $subtitle,
            'columns' => $columns,
            'numericColumns' => $numericColumns,
            'rows' => $rows,
            'stats' => $stats,
            'landscape' => $landscape,
            'emptyMessage' => $emptyMessage,
            'signOff' => $signOff,
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
        ]);
    }

    /** "2026-12-14" as "14 Dec 2026", the date style used on every list. */
    public static function date(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return Carbon::parse($value)->format('j M Y');
    }

    private function xlsx(Company $company, string $title, array $columns, array $rows, string $filename): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheetTitle = Str::limit(preg_replace('/[\\\\\/?*\[\]:]/', '', $title) ?: 'List', 31, '');
        $spreadsheet->getProperties()->setCreator($company->name)->setTitle($title);
        $sheet = $spreadsheet->getActiveSheet()->setTitle($sheetTitle);

        foreach ([$columns, ...$rows] as $r => $row) {
            foreach (array_values($row) as $c => $value) {
                $cell = $sheet->getCell([$c + 1, $r + 1]);
                if ($r > 0 && preg_match('/^-?\d+(?:\.\d+)?$/', $value) === 1 && strlen(ltrim($value, '-')) < 15 && ! preg_match('/^-?0\d/', $value)) {
                    $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);
                } else {
                    // Text stays text: codes and phone numbers keep their leading zeros.
                    $cell->setValueExplicit(self::safe($value), DataType::TYPE_STRING);
                }
            }
        }

        $last = $sheet->getHighestColumn();
        $color = ltrim($this->primaryColor($company), '#');
        $header = $sheet->getStyle("A1:{$last}1");
        $header->getFont()->setBold(true)->getColor()->setRGB($this->readableOn($color));
        $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$last}".max(1, count($rows) + 1));
        foreach (range(1, max(1, count($columns))) as $c) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function primaryColor(Company $company): string
    {
        $color = (string) ($company->branding?->primary_color ?? '');

        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#1e293b';
    }

    /** White or black text, whichever reads better on the colour. */
    private function readableOn(string $hex): string
    {
        [$r, $g, $b] = array_map('hexdec', str_split($hex, 2));

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '000000' : 'FFFFFF';
    }

    /** Cells starting with = + - @ would run as formulas in Excel. */
    private static function safe(string $value): string
    {
        return preg_match('/^\s*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
