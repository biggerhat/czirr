<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\MerchantRule;
use App\Services\ExpenseCsvImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class ExpenseImportController extends Controller
{
    public function __invoke(Request $request, ExpenseCsvImporter $importer): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:1024', 'mimes:csv,txt'],
            'suggest' => ['sometimes', 'boolean'],
        ]);

        try {
            $result = $importer->import(
                $request->user()->familyOwner(),
                (string) file_get_contents($request->file('file')->getRealPath()),
                $request->boolean('suggest'),
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    /**
     * The person's answer to "did we get these right?": move the imported expenses to the chosen category and
     * remember it for that merchant, so the next import files it by itself.
     */
    public function review(Request $request): JsonResponse
    {
        $ownerId = $request->user()->familyOwnerId();
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.key' => ['required', 'string', 'max:120'],
            'items.*.category_id' => ['required', 'integer', Rule::exists('budget_categories', 'id')->where('user_id', $ownerId)],
            'items.*.expense_ids' => ['required', 'array', 'min:1', 'max:2000'],
            'items.*.expense_ids.*' => ['integer'],
        ]);

        $moved = 0;
        foreach ($data['items'] as $item) {
            $moved += Expense::where('user_id', $ownerId)->whereIn('id', $item['expense_ids'])
                ->update(['budget_category_id' => $item['category_id']]);

            $rule = MerchantRule::firstOrNew(['user_id' => $ownerId, 'merchant_key' => $item['key']]);
            $rule->user_id = $ownerId;
            $rule->budget_category_id = $item['category_id'];
            $rule->save();
        }

        return response()->json(['moved' => $moved, 'remembered' => count($data['items'])]);
    }
}
