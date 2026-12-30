<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Services\Accounting\ReceivablesPayablesService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class ReceivablesPayablesController
{
    public function __construct(private ReceivablesPayablesService $service) {}

    public function index(Request $request, string $kind): JsonResponse
    {
        $data = $request->validate([
            'as_of' => ['sometimes', 'date_format:Y-m-d'],
            'entity_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'only_open' => ['sometimes', 'boolean'],
        ]);

        $asOf = $data['as_of'] ?? CarbonImmutable::today('America/Lima')->toDateString();
        $entityId = isset($data['entity_id']) ? (int) $data['entity_id'] : null;
        $onlyOpen = array_key_exists('only_open', $data) ? (bool) $data['only_open'] : true;

        return response()->json([
            'data' => $this->service->report($kind, $asOf, $entityId, $onlyOpen),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function csv(Request $request, string $kind): Response
    {
        $data = $request->validate([
            'as_of' => ['sometimes', 'date_format:Y-m-d'],
            'only_open' => ['sometimes', 'boolean'],
        ]);
        $asOf = $data['as_of'] ?? CarbonImmutable::today('America/Lima')->toDateString();
        $onlyOpen = array_key_exists('only_open', $data) ? (bool) $data['only_open'] : true;
        $report = $this->service->report($kind, $asOf, null, $onlyOpen);
        $prefix = $kind === 'receivables' ? 'CxC' : 'CxP';

        return response($this->service->toCsv($report), 200, [
            'Cache-Control' => 'no-store',
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$prefix.'-antiguedad-'.$asOf.'.csv"',
        ]);
    }
}
