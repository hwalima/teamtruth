<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Services\FinancialStatementService;
use App\Modules\Core\Services\CompanyContext;
use App\Modules\Core\Services\DocumentRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Balance sheet, cash flow, aged receivables and aged payables: on screen, as CSV and as a branded PDF.
 */
class FinancialReportController extends Controller
{
    public const REPORTS = [
        'balance-sheet' => 'Balance sheet',
        'cash-flow' => 'Cash flow statement',
        'aged-receivables' => 'Aged receivables',
        'aged-payables' => 'Aged payables',
    ];

    public function index(Request $request, FinancialStatementService $statements): Response
    {
        $this->authorizeErpPermission('erp.accounting.view');
        $company = app(CompanyContext::class)->requireActiveCompany();
        [$report, $asOf] = $this->filters($request);
        $from = $this->from($request, $statements, $company, $asOf);

        return Inertia::render('Erp/Accounting/Reports', [
            'company' => $company->only(['id', 'code', 'name', 'default_currency']),
            'report' => $report,
            'asOf' => $asOf,
            'from' => $from,
            'data' => $this->data($statements, $company, $report, $asOf, $from),
        ]);
    }

    public function export(Request $request, string $report, string $format, FinancialStatementService $statements, DocumentRenderer $renderer): StreamedResponse|HttpResponse
    {
        $this->authorizeErpPermission('erp.accounting.view');
        abort_unless(isset(self::REPORTS[$report]) && in_array($format, ['csv', 'pdf'], true), 404);
        $company = app(CompanyContext::class)->requireActiveCompany();
        $request->merge(['report' => $report]);
        [, $asOf] = $this->filters($request);
        $from = $this->from($request, $statements, $company, $asOf);
        $data = $this->data($statements, $company, $report, $asOf, $from);
        $filename = Str::slug($report.'-'.$company->code.'-'.($report === 'cash-flow' ? $from.'-to-' : '').$asOf).'.'.$format;

        if ($format === 'csv') {
            $rows = match ($report) {
                'balance-sheet' => $this->balanceSheetRows($data),
                'cash-flow' => $this->cashFlowRows($data),
                default => $this->agedRows($data),
            };

            return response()->streamDownload(function () use ($rows): void {
                $stream = fopen('php://output', 'w');
                fwrite($stream, "\xEF\xBB\xBF");
                foreach ($rows as $row) {
                    fputcsv($stream, $row, ',', '"', '');
                }
                fclose($stream);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $view = match ($report) {
            'balance-sheet' => 'pdf.documents.balance-sheet',
            'cash-flow' => 'pdf.documents.cash-flow',
            default => 'pdf.documents.aged-balances',
        };
        $pdf = $renderer->renderForCompany($company, $view, [
            'data' => $data,
            'reportTitle' => self::REPORTS[$report],
            'partnerLabel' => $report === 'aged-payables' ? 'Vendor' : 'Customer',
            'currency' => $company->default_currency,
            'asOfText' => $report === 'cash-flow'
                ? CarbonImmutable::parse($from)->format('j F Y').' to '.CarbonImmutable::parse($asOf)->format('j F Y')
                : 'As at '.CarbonImmutable::parse($asOf)->format('j F Y'),
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /** @return array{0: string, 1: string} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'report' => ['nullable', Rule::in(array_keys(self::REPORTS))],
            'as_of' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return [$validated['report'] ?? 'balance-sheet', $validated['as_of'] ?? today()->toDateString()];
    }

    /** Start of the cash flow period: as given, else the start of the financial year (never after the end date). */
    private function from(Request $request, FinancialStatementService $statements, $company, string $asOf): string
    {
        $from = $request->query('from') ?: $statements->financialYearStart($company, $asOf);

        return $from > $asOf ? $asOf : $from;
    }

    private function data(FinancialStatementService $statements, $company, string $report, string $asOf, string $from): array
    {
        return match ($report) {
            'balance-sheet' => $statements->balanceSheet($company, $asOf),
            'cash-flow' => $statements->cashFlow($company, $from, $asOf),
            'aged-receivables' => $statements->agedReceivables($company, $asOf),
            'aged-payables' => $statements->agedPayables($company, $asOf),
        };
    }

    /** @return list<list<string>> */
    private function balanceSheetRows(array $data): array
    {
        $rows = [['Section', 'Account code', 'Account name', 'Amount']];
        foreach (['assets' => ['Assets', 'totalAssets'], 'liabilities' => ['Liabilities', 'totalLiabilities'], 'equity' => ['Equity', 'totalEquity']] as $key => [$label, $total]) {
            foreach ($data[$key] as $line) {
                $rows[] = [$label, $line['code'], $line['name'], $line['amount']];
            }
            $rows[] = [$label, '', 'Total '.strtolower($label), $data[$total]];
        }
        $rows[] = ['', '', 'Total liabilities and equity', $data['totalLiabilitiesAndEquity']];

        return $rows;
    }

    /** @return list<list<string>> */
    private function cashFlowRows(array $data): array
    {
        $rows = [['Section', 'Account code', 'Account name', 'Amount']];
        foreach ($data['sections'] as $section) {
            foreach ($section['lines'] as $line) {
                $rows[] = [$section['label'], $line['code'], $line['name'], $line['amount']];
            }
            $rows[] = [$section['label'], '', 'Net cash from '.strtolower($section['label']), $section['total']];
        }
        $rows[] = ['', '', 'Net change in cash', $data['netChange']];
        $rows[] = ['', '', 'Cash at the start', $data['openingCash']];
        $rows[] = ['', '', 'Cash at the end', $data['closingCash']];

        return $rows;
    }

    /** @return list<list<string>> */
    private function agedRows(array $data): array
    {
        $rows = [['Name', 'Currency', ...array_values($data['buckets']), 'Unused credits', 'Total']];
        foreach ($data['partners'] as $partner) {
            $rows[] = [$partner['partner'], $partner['currency'], ...array_map(fn ($key) => $partner[$key], array_keys($data['buckets'])), $partner['credits'], $partner['total']];
        }
        foreach ($data['totals'] as $total) {
            $rows[] = ['Total', $total['currency'], ...array_map(fn ($key) => $total[$key], array_keys($data['buckets'])), $total['credits'], $total['total']];
        }

        return $rows;
    }
}
