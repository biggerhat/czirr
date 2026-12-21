<?php

namespace App\Http\Controllers;

use App\Http\Requests\Documents\DocumentRequest;
use App\Models\FamilyDocument;
use App\Models\FamilyMember;
use App\Support\PrivatePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The household's paperwork: parents only (the child role holds no documents.* permission). */
class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $ownerId = $request->user()->familyOwnerId();

        return Inertia::render('documents/Index', [
            'documents' => FamilyDocument::where('user_id', $ownerId)
                ->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('title')->get(),
            'members' => FamilyMember::where('user_id', $ownerId)->orderBy('name')->get(['id', 'name', 'nickname', 'color', 'avatar_path', 'updated_at']),
            'categories' => FamilyDocument::CATEGORIES,
        ]);
    }

    public function store(DocumentRequest $request): JsonResponse
    {
        $owner = $request->user()->familyOwner();
        $data = $request->validated();
        unset($data['file']);

        /** @var FamilyDocument $doc */
        $doc = $owner->familyDocuments()->make($data);
        $this->attach($request, $doc, $owner->id);
        $doc->save();

        return response()->json($doc, 201);
    }

    public function update(DocumentRequest $request, FamilyDocument $document): JsonResponse
    {
        $this->owns($request, $document);
        $data = $request->validated();
        unset($data['file']);

        $document->fill($data);
        if ($request->hasFile('file')) {
            PrivatePhoto::delete($document->path);
            $this->attach($request, $document, $document->user_id);
        }
        $document->save();

        return response()->json($document);
    }

    public function destroy(Request $request, FamilyDocument $document): JsonResponse
    {
        $this->owns($request, $document);
        $document->delete();

        return response()->json(null, 204);
    }

    public function file(Request $request, FamilyDocument $document): StreamedResponse
    {
        $this->owns($request, $document);

        return PrivatePhoto::response($document->path);
    }

    private function attach(DocumentRequest $request, FamilyDocument $doc, int $ownerId): void
    {
        $file = $request->file('file');
        if (! $file) {
            return;
        }
        $doc->path = PrivatePhoto::store($file, 'documents/'.$ownerId);
        $doc->original_name = mb_substr($file->getClientOriginalName(), 0, 200);
        $doc->mime = $file->getMimeType();
        $doc->size = $file->getSize();
    }

    private function owns(Request $request, FamilyDocument $document): void
    {
        abort_unless($document->user_id === $request->user()->familyOwnerId(), 403);
    }
}
