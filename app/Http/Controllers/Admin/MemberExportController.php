<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Helpers\SpreadsheetExportHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MemberExportService;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberExportController extends Controller
{
    public function __construct(protected MemberExportService $exportService) {}

    public function index(): View
    {
        return view('admin.members.export', [
            'memberCount' => User::count(),
        ]);
    }

    public function download(): StreamedResponse
    {
        $data = $this->exportService->build();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Members');

        $sheet->fromArray($data['headers'], null, 'A1');
        $sheet->fromArray($data['rows'], null, 'A2', true);

        SpreadsheetExportHelper::styleHeader($sheet, $data['headers'], autoFilter: true);

        return SpreadsheetExportHelper::download($spreadsheet, 'members-export-'.now()->format('Y-m-d').'.xlsx');
    }
}
