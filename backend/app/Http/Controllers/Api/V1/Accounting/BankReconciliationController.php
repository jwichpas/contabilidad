<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Services\Accounting\BankReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class BankReconciliationController
{
    public function __construct(private BankReconciliationService $service) {}

    public function accounts(): JsonResponse
    {
        return response()->json(['data' => $this->service->bankAccounts()], 200, ['Cache-Control' => 'no-store']);
    }

    public function show(int $accountId, string $month): JsonResponse
    {
        return response()->json(['data' => $this->service->show($accountId, $month)], 200, ['Cache-Control' => 'no-store']);
    }

    public function save(Request $request, int $accountId, string $month): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => ['required', 'integer', 'min:0'],
            'status' => ['required', 'in:DRAFT,RECONCILED'],
            'statement_balance' => ['required', 'string', 'regex:/^-?\d{1,12}(\.\d{1,2})?$/D'],
            'statement_reference' => ['nullable', 'string', 'max:250'],
            'cleared_line_ids' => ['present', 'array', 'list', 'max:5000'],
            'cleared_line_ids.*' => ['integer', 'min:1'],
            'bank_items' => ['present', 'array', 'list', 'max:200'],
            'bank_items.*' => ['array:date,kind,description,amount,reference'],
            'bank_items.*.date' => ['required', 'date_format:Y-m-d'],
            'bank_items.*.kind' => ['required', 'in:DEPOSIT_IN_TRANSIT,OUTSTANDING_CHECK,BANK_CHARGE,BANK_CREDIT'],
            'bank_items.*.description' => ['required', 'string', 'max:160'],
            'bank_items.*.amount' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/D', 'numeric', 'gt:0'],
            'bank_items.*.reference' => ['nullable', 'string', 'max:160'],
        ]);

        return response()->json([
            'data' => $this->service->save($accountId, $month, (int) $request->user()->id, $data),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
