<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackup;
use App\Services\SystemHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** "Is the app quietly broken?" — scheduler, queue, backups, storage and a few config smells. Admins only (roles.manage). */
class AdminHealthController extends Controller
{
    public function __construct(private DatabaseBackup $backups, private SystemHealth $health) {}

    public function index(): Response
    {
        ['checks' => $checks, 'backups' => $backups] = $this->health->snapshot();

        return Inertia::render('admin/Health', [
            'checks' => $checks,
            'backups' => collect($backups)->take(10)->map(fn ($b) => [
                'name' => $b['name'], 'kb' => round($b['bytes'] / 1024, 1), 'at' => date('c', $b['at']),
            ])->values(),
            'reports' => \App\Models\ProblemReport::with('reporter:id,name')->where('user_id', request()->user()->familyOwnerId())
                ->orderByRaw('resolved_at is null desc')->latest()->limit(50)->get()
                ->map(fn ($r) => ['id' => $r->id, 'path' => $r->path, 'note' => $r->note, 'device' => $r->device, 'who' => $r->reporter?->name, 'at' => $r->created_at?->toIso8601String(), 'resolved' => $r->resolved_at !== null])->values(),
            'now' => now()->toIso8601String(),
        ]);
    }

    /** Run a backup right now (can take a moment on a big database). */
    public function backup(Request $request): JsonResponse
    {
        $code = Artisan::call('db:backup');

        return response()->json(['ok' => $code === 0, 'output' => trim(Artisan::output())], $code === 0 ? 200 : 500);
    }

    /** Read a backup back and compare it with the live data; nothing is changed. Defaults to the newest. */
    public function verify(Request $request): JsonResponse
    {
        $name = $request->validate(['name' => ['nullable', 'string', 'max:120', 'regex:/^backup-[0-9-]+\.jsonl\.gz$/']])['name'] ?? null;
        try {
            $list = $this->backups->list();
        } catch (Throwable) {
            return response()->json(['message' => 'Could not reach the backup storage.'], 503);
        }
        $pick = $name ? collect($list)->firstWhere('name', $name) : ($list[0] ?? null);
        if (! $pick) {
            return response()->json(['message' => 'No backup to check yet.'], 404);
        }

        return response()->json($this->backups->verify($pick['path']));
    }
}
