<?php

namespace App\Http\Controllers;

use App\Services\ProductLookup;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class ProductController extends Controller
{
    public function barcode(string $code, ProductLookup $lookup): JsonResponse
    {
        abort_unless(ProductLookup::validCode($code), 422, 'A barcode is 8 to 14 digits.');

        try {
            $product = $lookup->find($code);
        } catch (RuntimeException) {
            return response()->json(['message' => 'Product lookup is busy right now. Try again in a moment, or type the item in.'], 503);
        }

        return $product
            ? response()->json($product)
            : response()->json(['message' => "We don't have that product. Type it in instead."], 404);
    }
}
