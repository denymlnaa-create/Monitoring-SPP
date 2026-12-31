<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\SppSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    /**
     * Kelompok aksi untuk filter di halaman Riwayat Aktivitas.
     */
    protected const CATEGORY_ACTIONS = [
        'spp' => ['spp_create', 'spp_update', 'spp_milestone', 'spp_delete', 'spp_catatan', 'master_create', 'sheet_create', 'sheet_update', 'sheet_delete', 'sync_initial', 'year_create', 'pdf_upload', 'pdf_replace', 'pdf_archive', 'pdf_delete'],
        'akun' => ['user_create', 'user_update', 'user_delete', 'password_change'],
        'login' => ['login', 'login_failed', 'login_locked', 'logout'],
    ];

    protected const USER_FIELD_LABELS = [
        'name' => 'NAMA',
        'username' => 'USERNAME',
        'role' => 'PERAN',
        'password' => 'PASSWORD',
    ];

    /**
     * GET /riwayat-aktivitas (khusus Admin)
     */
    public function page(): View
    {
        return view('riwayat-aktivitas');
    }

    /**
     * GET /api/activity-logs (khusus Admin)
     * Filter: year (log tanpa tahun seperti login selalu ikut), source, category, q, page.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => 'nullable|string|regex:/^[0-9]{4}$/',
            'source' => 'nullable|in:web,spreadsheet,sistem',
            'category' => 'nullable|in:spp,akun,login',
            'q' => 'nullable|string|max:100',
        ]);

        $query = ActivityLog::query()->latest('id');

        if (! empty($validated['year'])) {
            $year = $validated['year'];
            $query->where(fn ($q) => $q->where('tahun', $year)->orWhereNull('tahun'));
        }
        if (! empty($validated['source'])) {
            $query->where('source', $validated['source']);
        }
        if (! empty($validated['category'])) {
            $query->whereIn('action', self::CATEGORY_ACTIONS[$validated['category']]);
        }
        if (! empty($validated['q'])) {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($validated['q'])).'%';
            $query->where(function ($q) use ($term) {
                $q->where('description', 'like', $term)
                    ->orWhere('user_name', 'like', $term)
                    ->orWhere('subject_key', 'like', $term);
            });
        }

        $page = $query->paginate(25);

        return response()->json([
            'success' => true,
            'data' => collect($page->items())->map(fn (ActivityLog $log) => $this->present($log))->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
        ]);
    }

    protected function present(ActivityLog $log): array
    {
        $old = $log->old_values ?? [];
        $new = $log->new_values ?? [];
        $labelFor = $log->subject_type === 'user'
            ? fn (string $field) => self::USER_FIELD_LABELS[$field] ?? strtoupper($field)
            : fn (string $field) => SppSyncService::fieldLabel($field);

        $changes = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $field) {
            $changes[] = [
                'field' => $field,
                'label' => $labelFor((string) $field),
                'old' => array_key_exists($field, $old) ? (string) $old[$field] : null,
                'new' => array_key_exists($field, $new) ? (string) $new[$field] : null,
            ];
        }

        $time = $log->created_at?->copy()->timezone('Asia/Jakarta');

        return [
            'id' => $log->id,
            'action' => $log->action,
            'action_label' => $log->actionLabel(),
            'source' => $log->source,
            'tahun' => $log->tahun,
            'subject_key' => $log->subject_key,
            'user_name' => $log->user_name,
            'description' => $log->description,
            'changes' => $changes,
            'ip_address' => $log->ip_address,
            'date' => $time?->format('d/m/Y'),
            'time' => $time?->format('H:i').' WIB',
            'relative' => $log->created_at?->locale('id')->diffForHumans(),
        ];
    }
}
