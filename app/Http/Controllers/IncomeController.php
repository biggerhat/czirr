<?php

namespace App\Http\Controllers;

use App\Http\Requests\Budgeting\IncomeRequest;
use App\Models\Income;
use App\Services\BudgetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IncomeController extends Controller
{
    public function __construct(
        private BudgetService $budgetService
    ) {}

    public function store(IncomeRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $owner = $request->user()->familyOwner();
        $income = $this->budgetService->createIncomeWithEvent($owner, $validated);

        return response()->json($income, 201);
    }

    public function update(IncomeRequest $request, Income $income): JsonResponse
    {
        if ($income->user_id !== $request->user()->familyOwnerId()) {
            abort(403);
        }

        $validated = $request->validated();

        $income = $this->budgetService->updateIncomeEvent($income, $validated);

        return response()->json($income);
    }

    public function destroy(Request $request, Income $income): JsonResponse
    {
        if ($income->user_id !== $request->user()->familyOwnerId()) {
            abort(403);
        }

        $this->budgetService->deleteIncomeEvent($income);
        $income->delete();

        return response()->json(null, 204);
    }
}
