<?php

namespace App\Http\Controllers;

use App\Http\Requests\Scan\ScanPhotoRequest;
use App\Services\DocumentScanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** Photo → proposal. Nothing is stored; the browser saves what the person confirms through the normal endpoints. */
class ScanController extends Controller
{
    public function receipt(ScanPhotoRequest $request, DocumentScanner $scanner): JsonResponse
    {
        if (! $scanner->isConfigured()) {
            return response()->json(['message' => 'Scanning is not set up yet.'], 503);
        }

        $user = $request->user();
        $file = $request->file('photo');
        $categories = $user->familyOwner()->budgetCategories()->pluck('name')->all();

        try {
            return response()->json($scanner->receipt($file->getContent(), $file->getMimeType(), $categories, $user->localNow()->toDateString()));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not read that photo. Try a clearer, well-lit shot.'], 502);
        }
    }

    /** Pasted email / message text → proposed events. Nothing is stored. */
    public function text(Request $request, DocumentScanner $scanner): JsonResponse
    {
        $validated = $request->validate(['text' => ['required', 'string', 'min:10', 'max:12000']]);

        if (! $scanner->isConfigured()) {
            return response()->json(['message' => 'Scanning is not set up yet.'], 503);
        }

        try {
            return response()->json(['events' => $scanner->eventsFromText($validated['text'], $request->user()->localNow()->toDateString())]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not read that text. Try again in a moment.'], 502);
        }
    }

    public function flyer(ScanPhotoRequest $request, DocumentScanner $scanner): JsonResponse
    {
        if (! $scanner->isConfigured()) {
            return response()->json(['message' => 'Scanning is not set up yet.'], 503);
        }

        $file = $request->file('photo');

        try {
            return response()->json(['events' => $scanner->flyer($file->getContent(), $file->getMimeType(), $request->user()->localNow()->toDateString())]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not read that photo. Try a clearer, well-lit shot.'], 502);
        }
    }
}
