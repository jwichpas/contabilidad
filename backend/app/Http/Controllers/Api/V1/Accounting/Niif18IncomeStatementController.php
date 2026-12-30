<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Services\Accounting\Niif18IncomeStatementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class Niif18IncomeStatementController
{
    public function __construct(private Niif18IncomeStatementService $service) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'as_of' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'main_activity' => ['sometimes', 'in:STANDARD,INVESTING,FINANCING'],
        ]);

        $asOf = $data['as_of'] ?? CarbonImmutable::today('America/Lima')->toDateString();
        $mainActivity = $data['main_activity'] ?? 'STANDARD';

        return response()->json([
            'data' => $this->service->build($asOf, $mainActivity),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
