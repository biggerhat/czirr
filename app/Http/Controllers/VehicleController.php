<?php

namespace App\Http\Controllers;

use App\Http\Requests\Vehicles\VehicleRecordRequest;
use App\Http\Requests\Vehicles\VehicleRequest;
use App\Models\FamilyDocument;
use App\Models\Vehicle;
use App\Models\VehicleRecord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Family vehicles and their service history. Parents only (`vehicles.*` isn't given to kids). */
class VehicleController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = $user->localNow()->startOfDay()->toDateString();

        $vehicles = Vehicle::where('user_id', $ownerId)->with(['records' => fn ($q) => $q->orderByDesc('occurred_on')->orderByDesc('id')])
            ->orderByDesc('is_active')->orderBy('name')->get();

        // Insurance cards, registration… filed under Documents and linked to a vehicle (parents with documents.view only).
        $docs = $user->can('documents.view')
            ? FamilyDocument::where('user_id', $ownerId)->whereNotNull('vehicle_id')->orderBy('title')
                ->get(['id', 'vehicle_id', 'title', 'category', 'expires_on', 'path'])->groupBy('vehicle_id')
            : collect();

        return Inertia::render('vehicles/Index', [
            'canDocuments' => ['view' => $user->can('documents.view'), 'create' => $user->can('documents.create')],
            'today' => $today,
            'vehicles' => $vehicles->map(function (Vehicle $v) use ($today, $docs) {
                // A due date is retired once a newer record with the same title exists (you did the job).
                $due = $v->records->filter(fn (VehicleRecord $r) => $r->next_due_on !== null
                    && ! $v->records->contains(fn (VehicleRecord $n) => $n->title === $r->title && $n->occurred_on->gt($r->occurred_on)))
                    ->sortBy('next_due_on')->values();

                return [
                    'id' => $v->id,
                    'name' => $v->name,
                    'make' => $v->make,
                    'model' => $v->model,
                    'year' => $v->year,
                    'plate' => $v->plate,
                    'vin' => $v->vin,
                    'odometer' => $v->odometer,
                    'notes' => $v->notes,
                    'is_active' => $v->is_active,
                    'documents' => ($docs[$v->id] ?? collect())->map(fn (FamilyDocument $d) => [
                        'id' => $d->id,
                        'title' => $d->title,
                        'expires_on' => $d->expires_on?->toDateString(),
                        'has_file' => $d->path !== null,
                    ])->values()->all(),
                    'due' => $due->map(fn (VehicleRecord $r) => [
                        'id' => $r->id,
                        'title' => $r->title,
                        'next_due_on' => $r->next_due_on?->toDateString(),
                        'overdue' => $r->next_due_on !== null && $r->next_due_on->toDateString() < $today,
                        'next_due_odometer' => $r->next_due_odometer,
                    ])->all(),
                    'records' => $v->records->map(fn (VehicleRecord $r) => [
                        'id' => $r->id,
                        'title' => $r->title,
                        'occurred_on' => $r->occurred_on->toDateString(),
                        'odometer' => $r->odometer,
                        'cost' => $r->cost_cents !== null ? $r->cost_cents / 100 : null,
                        'next_due_on' => $r->next_due_on?->toDateString(),
                        'notes' => $r->notes,
                    ])->all(),
                    'spent_year' => round($v->records->filter(fn (VehicleRecord $r) => $r->occurred_on->year === (int) substr($today, 0, 4))->sum('cost_cents') / 100, 2),
                ];
            })->values(),
            'can' => ['create' => $user->can('vehicles.create'), 'edit' => $user->can('vehicles.edit'), 'delete' => $user->can('vehicles.delete')],
        ]);
    }

    public function store(VehicleRequest $request): JsonResponse
    {
        $vehicle = $request->user()->familyOwner()->vehicles()->create($request->validated());

        return response()->json(['id' => $vehicle->id], 201);
    }

    public function update(VehicleRequest $request, Vehicle $vehicle): JsonResponse
    {
        $this->owned($request, $vehicle);
        $vehicle->update($request->validated());

        return response()->json(null, 204);
    }

    public function destroy(Request $request, Vehicle $vehicle): JsonResponse
    {
        $this->owned($request, $vehicle);
        $vehicle->delete();

        return response()->json(null, 204);
    }

    public function storeRecord(VehicleRecordRequest $request, Vehicle $vehicle): JsonResponse
    {
        $this->owned($request, $vehicle);
        $d = $request->validated();
        $d['cost_cents'] = isset($d['cost']) && $d['cost'] !== '' ? (int) round((float) $d['cost'] * 100) : null;
        unset($d['cost']);

        $record = new VehicleRecord($d);
        $record->user_id = $vehicle->user_id;
        $record->vehicle_id = $vehicle->id;
        $record->save();

        // The newest odometer reading keeps the vehicle's own up to date.
        if (($d['odometer'] ?? null) !== null && $d['odometer'] > (int) $vehicle->odometer) {
            $vehicle->update(['odometer' => $d['odometer']]);
        }

        return response()->json(['id' => $record->id], 201);
    }

    public function destroyRecord(Request $request, VehicleRecord $record): JsonResponse
    {
        abort_unless($record->user_id === $request->user()->familyOwnerId(), 403);
        $record->delete();

        return response()->json(null, 204);
    }

    private function owned(Request $request, Vehicle $vehicle): void
    {
        abort_unless($vehicle->user_id === $request->user()->familyOwnerId(), 403);
    }
}
