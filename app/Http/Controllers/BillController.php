<?php

namespace App\Http\Controllers;

use App\Http\Requests\Budgeting\BillRequest;
use App\Models\Bill;
use App\Services\BudgetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillController extends Controller
{
    public function __construct(
        private BudgetService $budgetService
    ) {}

    public function store(BillRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $owner = $request->user()->familyOwner();
        $bill = $this->budgetService->createBillWithEvent($owner, $validated);

        return response()->json($bill, 201);
    }

    public function update(BillRequest $request, Bill $bill): JsonResponse
    {
        if ($bill->user_id !== $request->user()->familyOwnerId()) {
            abort(403);
        }
        $validated = $request->validated();

        $bill = $this->budgetService->updateBillEvent($bill, $validated);

        return response()->json($bill);
    }

    public function destroy(Request $request, Bill $bill): JsonResponse
    {
        if ($bill->user_id !== $request->user()->familyOwnerId()) {
            abort(403);
        }

        $this->budgetService->deleteBillEvent($bill);
        $bill->delete();

        return response()->json(null, 204);
    }
}
