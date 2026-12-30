<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Services\Accounting\SireReconciliationService;
use App\Services\Accounting\SunatPleExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class SunatPleController
{
    public function __construct(
        private SunatPleExportService $ple,
        private SireReconciliationService $sire,
    ) {}

    public function exportPle(string $book, string $month): Response
    {
        $result = $this->ple->generate($book, $month);

        return response($result['content'], 200, [
            'Cache-Control' => 'no-store',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$result['filename'].'"',
            'X-PLE-Row-Count' => (string) $result['row_count'],
        ]);
    }

    public function reconcileSire(Request $request): JsonResponse
    {
        $data = $request->validate([
            'module' => ['required', 'in:purchases,sales'],
            'period' => ['required', 'string', 'regex:/^20[0-9]{2}(0[1-9]|1[0-2])$/D'],
            'proposal_text' => ['required', 'string', 'max:2000000'],
        ]);

        return response()->json([
            'data' => $this->sire->reconcile($data['module'], $data['period'], $data['proposal_text']),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
