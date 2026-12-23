<?php

namespace App\Http\Controllers;

use App\Http\Requests\Documents\DocumentRequest;
use App\Models\DocumentAccessLog;
use App\Models\FamilyDocument;
use App\Models\FamilyMember;
use App\Models\Vehicle;
use App\Support\DocumentVault;
use App\Support\PrivatePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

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
            'vehicles' => Vehicle::where('user_id', $ownerId)->orderBy('name')->get(['id', 'name']),
            'categories' => FamilyDocument::CATEGORIES,
            // Nudge: these files are the most sensitive thing in the app, so a second factor is worth having.
            'twoFactorEnabled' => $request->user()->two_factor_confirmed_at !== null,
        ]);
    }

    /** The trail of who opened or changed what (newest first). */
    public function activity(Request $request): JsonResponse
    {
        $rows = DocumentAccessLog::where('user_id', $request->user()->familyOwnerId())->with('actor:id,name')
            ->latest('id')->limit(100)->get();

        return response()->json($rows->map(fn (DocumentAccessLog $l) => [
            'id' => $l->id,
            'who' => $l->actor->name ?? 'Someone who has since left',
            'action' => $l->action,
            'title' => $l->title,
            'at' => $l->created_at->toIso8601String(),
        ])->all());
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
        DocumentAccessLog::record($request->user(), $doc, 'added');

        return response()->json($doc, 201);
    }

    public function update(DocumentRequest $request, FamilyDocument $document): JsonResponse
    {
        $this->owns($request, $document);
        $data = $request->validated();
        unset($data['file']);

        $document->fill($data);
        $replaced = $request->hasFile('file');
        if ($replaced) {
            PrivatePhoto::delete($document->path);
            $this->attach($request, $document, $document->user_id);
        }
        $document->save();
        DocumentAccessLog::record($request->user(), $document, $replaced ? 'replaced' : 'edited');

        return response()->json($document);
    }

    public function destroy(Request $request, FamilyDocument $document): JsonResponse
    {
        $this->owns($request, $document);
        DocumentAccessLog::record($request->user(), $document, 'deleted');
        $document->delete();

        return response()->json(null, 204);
    }

    public function file(Request $request, FamilyDocument $document): HttpResponse
    {
        $this->owns($request, $document);
        abort_if($document->path === null, 404);
        DocumentAccessLog::record($request->user(), $document, 'opened');

        return DocumentVault::response($document);
    }

    private function attach(DocumentRequest $request, FamilyDocument $doc, int $ownerId): void
    {
        $file = $request->file('file');
        if (! $file) {
            return;
        }
        $doc->path = DocumentVault::store($file, 'documents/'.$ownerId);
        $doc->encrypted = true;
        $doc->original_name = mb_substr($file->getClientOriginalName(), 0, 200);
        $doc->mime = $file->getMimeType();
        $doc->size = $file->getSize();
    }

    private function owns(Request $request, FamilyDocument $document): void
    {
        abort_unless($document->user_id === $request->user()->familyOwnerId(), 403);
    }
}
