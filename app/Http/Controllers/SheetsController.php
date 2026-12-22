<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Services\ActivityLogger;
use App\Services\GoogleSheetsService;
use Exception;

class SheetsController extends Controller
{
    protected GoogleSheetsService $sheetsService;

    public function __construct(GoogleSheetsService $sheetsService)
    {
        $this->sheetsService = $sheetsService;
    }

    public function getStatus(): JsonResponse
    {
        try {
            $years = $this->sheetsService->listSheetYears();
            // Dropdown tahun hanya untuk tab bernama tahun (4 digit); tab lain di spreadsheet diabaikan
            $yearTitles = array_values(array_filter(
                array_column($years, 'title'),
                fn ($t) => preg_match('/^\d{4}$/', (string) $t) === 1
            ));
            sort($yearTitles);

            return response()->json([
                'success'        => true,
                'spreadsheet_id' => $this->sheetsService->getSpreadsheetId(),
                'status'         => 'Connected',
                'years'          => $yearTitles,
                'sheets'         => $years,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'status'  => 'Disconnected',
                'message' => 'Gagal terkoneksi ke Google Sheets API: ' . $e->getMessage(),
            ], 500);
        }
    }


    public function createSheet(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => 'required|string|regex:/^[0-9]{4}$/',
        ]);

        $year = (string) $request->input('year');

        try {
            $created = $this->sheetsService->createNewYearSheet($year);

            if (!$created) {
                return response()->json([
                    'success' => false,
                    'message' => "Sheet tahun '{$year}' sudah ada.",
                ], 422);
            }

            app(ActivityLogger::class)->log('year_create', "Menambah tab tahun anggaran {$year} di spreadsheet.", [
                'tahun'        => $year,
                'subject_type' => 'sheet',
                'subject_key'  => $year,
            ]);

            return response()->json([
                'success' => true,
                'message' => "Sheet tahun '{$year}' berhasil dibuat dengan 36 header kolom.",
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat sheet: ' . $e->getMessage(),
            ], 500);
        }
    }
}
