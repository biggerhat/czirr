<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Support\PrivatePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A photo of the receipt for an expense (budgeting.view to look, .create to attach, .delete to remove). */
class ExpenseReceiptController extends Controller
{
    public function store(Request $request, Expense $expense): JsonResponse
    {
        $this->authorizeExpense($request, $expense);
        $request->validate(['photo' => PrivatePhoto::RULES]);

        $old = $expense->receipt_path;
        $expense->receipt_path = PrivatePhoto::store($request->file('photo'), 'receipts/'.$expense->user_id);
        $expense->save();
        PrivatePhoto::delete($old);

        return response()->json(['has_receipt' => true], 201);
    }

    public function show(Request $request, Expense $expense): StreamedResponse
    {
        $this->authorizeExpense($request, $expense);

        return PrivatePhoto::response($expense->receipt_path);
    }

    public function destroy(Request $request, Expense $expense): JsonResponse
    {
        $this->authorizeExpense($request, $expense);
        PrivatePhoto::delete($expense->receipt_path);
        $expense->receipt_path = null;
        $expense->save();

        return response()->json(null, 204);
    }

    private function authorizeExpense(Request $request, Expense $expense): void
    {
        abort_unless($expense->user_id === $request->user()->familyOwnerId(), 403);
    }
}
