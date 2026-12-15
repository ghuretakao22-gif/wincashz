<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MyId;
use App\Models\MyIdPayout;
use App\Models\Setting;
use App\Services\MonthlyPayoutLedgerService;
use App\Services\MyIdEarningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminMyIdPayoutController extends Controller
{
    public const SETTING_PAYOUT_ENABLED = 'my_id_payout_enabled';

    /**
     * Get paginated monthly Net-30/60 payout cycles with search, month filter, and status filter.
     */
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $status = strtolower(trim((string) $request->query('status', 'all')));
        $month = trim((string) ($request->query('payout_month', $request->query('month', 'all'))));
        $perPage = (int) $request->query('per_page', 25);
        if ($perPage < 5 || $perPage > 100) {
            $perPage = 25;
        }

        $payoutEnabled = Setting::boolean(self::SETTING_PAYOUT_ENABLED, false);

        if (!Schema::hasTable('my_id_payouts')) {
            return response()->json([
                'success' => true,
                'payout_enabled' => $payoutEnabled,
                'summary' => [
                    'total_requests' => 0,
                    'waiting' => 0,
                    'processing' => 0,
                    'completed' => 0,
                    'total_offers_usd' => 0.0,
                    'total_extra_usd' => 0.0,
                    'total_held_usd' => 0.0,
                    'total_payable_usd' => 0.0,
                    'total_payable_bdt' => 0.0,
                    'total_paid_usd' => 0.0,
                    'total_paid_bdt' => 0.0,
                ],
                'months' => [],
                'data' => [],
                'pagination' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $perPage,
                    'total' => 0,
                ],
            ]);
        }

        // Ensure monthly cycles are up to date
        MonthlyPayoutLedgerService::syncMonthlyCycles();

        $hasExpanded = Schema::hasColumn('my_id_payouts', 'offers_usd');

        // Summary metrics (filtered by month if selected, otherwise across all cycles)
        $summaryQuery = DB::table('my_id_payouts');
        if ($month !== 'all' && $month !== '') {
            $summaryQuery->where('payout_month', $month);
        }

        if ($hasExpanded) {
            $summary = $summaryQuery->selectRaw("
                COUNT(*) as total_requests,
                COALESCE(SUM(CASE WHEN status IN ('waiting', 'pending') THEN 1 ELSE 0 END), 0) as waiting,
                COALESCE(SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END), 0) as processing_count,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) as completed,
                COALESCE(SUM(offers_usd), 0) as total_offers_usd,
                COALESCE(SUM(extra_usd), 0) as total_extra_usd,
                COALESCE(SUM(held_usd), 0) as total_held_usd,
                COALESCE(SUM(CASE WHEN status IN ('processing', 'accepted', 'waiting', 'review', 'partially_paid') THEN CASE WHEN payable_usd > paid_usd THEN payable_usd - paid_usd ELSE 0 END ELSE 0 END), 0) as total_payable_usd,
                COALESCE(SUM(CASE WHEN status IN ('processing', 'accepted', 'waiting', 'review', 'partially_paid') THEN CASE WHEN payable_bdt > paid_bdt THEN payable_bdt - paid_bdt ELSE 0 END ELSE 0 END), 0) as total_payable_bdt,
                COALESCE(SUM(paid_usd), 0) as total_paid_usd,
                COALESCE(SUM(paid_bdt), 0) as total_paid_bdt
            ")->first();
        } else {
            $summary = $summaryQuery->selectRaw("
                COUNT(*) as total_requests,
                COALESCE(SUM(CASE WHEN status = 'waiting' THEN 1 ELSE 0 END), 0) as waiting,
                0 as processing_count,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END), 0) as completed,
                COALESCE(SUM(total_usd), 0) as total_offers_usd,
                0 as total_extra_usd,
                0 as total_held_usd,
                COALESCE(SUM(CASE WHEN status IN ('waiting', 'review', 'accepted') THEN total_usd ELSE 0 END), 0) as total_payable_usd,
                COALESCE(SUM(CASE WHEN status IN ('waiting', 'review', 'accepted') THEN total_bdt ELSE 0 END), 0) as total_payable_bdt,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN total_usd ELSE 0 END), 0) as total_paid_usd,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN total_bdt ELSE 0 END), 0) as total_paid_bdt
            ")->first();
        }

        // Distinct available months
        $months = DB::table('my_id_payouts')
            ->selectRaw('DISTINCT payout_month')
            ->orderByDesc('payout_month')
            ->pluck('payout_month')
            ->filter()
            ->values()
            ->all();

        $query = MyIdPayout::query()->orderByDesc('payout_month')->orderBy('my_id_code');

        if ($status !== 'all' && $status !== '') {
            if ($status === 'paid') {
                $query->where('status', 'completed');
            } else {
                $query->where('status', $status);
            }
        }

        if ($month !== 'all' && $month !== '') {
            $query->where('payout_month', $month);
        }

        if ($search !== '') {
            $matchingCodes = [];
            if (Schema::hasTable('my_ids')) {
                $hasFriendly = Schema::hasColumn('my_ids', 'friendly_name');
                $myIdQuery = MyId::query()->where('my_id_code', 'like', "%{$search}%");
                if ($hasFriendly) {
                    $myIdQuery->orWhere('friendly_name', 'like', "%{$search}%");
                }
                $matchingCodes = $myIdQuery->pluck('my_id_code')->all();
            }

            $query->where(function ($q) use ($search, $matchingCodes): void {
                $q->where('my_id_code', 'like', "%{$search}%");
                if (!empty($matchingCodes)) {
                    $q->orWhereIn('my_id_code', $matchingCodes);
                }
                $q->orWhere('payment_method', 'like', "%{$search}%");
            });
        }

        $paginator = $query->paginate($perPage);

        // Map MyId metadata including saved payment method
        $myIdsByCode = Schema::hasTable('my_ids')
            ? MyId::query()->get()->keyBy('my_id_code')
            : collect();

        $items = collect($paginator->items())->map(function (MyIdPayout $p) use ($myIdsByCode, $hasExpanded): array {
            /** @var MyId|null $myIdRec */
            $myIdRec = $myIdsByCode->get($p->my_id_code);

            $offersUsd = $hasExpanded ? round((float) ($p->offers_usd ?? 0), 2) : round((float) $p->total_usd, 2);
            $offersBdt = $hasExpanded ? round((float) ($p->offers_bdt ?? 0), 2) : round((float) $p->total_bdt, 2);
            $extraUsd = $hasExpanded ? round((float) ($p->extra_usd ?? 0), 2) : 0.0;
            $extraBdt = $hasExpanded ? round((float) ($p->extra_bdt ?? 0), 2) : 0.0;
            $heldUsd = $hasExpanded ? round((float) ($p->held_usd ?? 0), 2) : 0.0;
            $heldBdt = $hasExpanded ? round((float) ($p->held_bdt ?? 0), 2) : 0.0;
            $net60PendingUsd = $hasExpanded ? round((float) ($p->net60_pending_usd ?? 0), 2) : 0.0;
            $net60PendingBdt = $hasExpanded ? round((float) ($p->net60_pending_bdt ?? 0), 2) : 0.0;
            $payableUsd = $hasExpanded ? round((float) ($p->payable_usd ?? 0), 2) : round((float) $p->total_usd, 2);
            $payableBdt = $hasExpanded ? round((float) ($p->payable_bdt ?? 0), 2) : round((float) $p->total_bdt, 2);
            $paidUsd = $hasExpanded ? round((float) ($p->paid_usd ?? 0), 2) : ($p->status === 'completed' ? round((float) $p->total_usd, 2) : 0.0);
            $paidBdt = $hasExpanded ? round((float) ($p->paid_bdt ?? 0), 2) : ($p->status === 'completed' ? round((float) $p->total_bdt, 2) : 0.0);
            $dueUsd = round(max(0, $payableUsd - $paidUsd), 2);
            $dueBdt = round(max(0, $payableBdt - $paidBdt), 2);

            $savedMethod = $myIdRec?->saved_payment_method ?: $p->payment_method;
            $savedDetails = $myIdRec?->saved_payment_details ?: $p->payment_details;

            return [
                'id' => $p->id,
                'my_id_code' => $p->my_id_code,
                'friendly_name' => $myIdRec?->friendly_name,
                'is_raw_revenue' => MyIdEarningService::isRawRevenueMyId($p->my_id_code),
                'payout_month' => $p->payout_month,
                'total_offers' => $p->total_offers,
                'offers_usd' => $offersUsd,
                'offers_bdt' => $offersBdt,
                'extra_usd' => $extraUsd,
                'extra_bdt' => $extraBdt,
                'held_usd' => $heldUsd,
                'held_bdt' => $heldBdt,
                'net60_pending_usd' => $net60PendingUsd,
                'net60_pending_bdt' => $net60PendingBdt,
                'payable_usd' => $payableUsd,
                'payable_bdt' => $payableBdt,
                'paid_usd' => $paidUsd,
                'paid_bdt' => $paidBdt,
                'due_usd' => $dueUsd,
                'due_bdt' => $dueBdt,
                'total_usd' => round((float) $p->total_usd, 2),
                'total_bdt' => round((float) $p->total_bdt, 2),
                'hold_breakdown' => $hasExpanded ? ($p->hold_breakdown ?? []) : [],
                'net30_release_date' => $hasExpanded && $p->net30_release_date ? $p->net30_release_date->toDateString() : null,
                'net60_release_date' => $hasExpanded && $p->net60_release_date ? $p->net60_release_date->toDateString() : null,
                'payment_method' => $p->payment_method,
                'payment_details' => $p->payment_details,
                'saved_payment_method' => $savedMethod,
                'saved_payment_details' => $savedDetails,
                'has_payment_method' => !empty($savedMethod),
                'status' => $p->status,
                'admin_notes' => $p->admin_notes,
                'payment_reference' => $hasExpanded ? $p->payment_reference : null,
                'requested_at' => $p->created_at ? $p->created_at->toIso8601String() : null,
                'completed_at' => $p->completed_at ? $p->completed_at->toIso8601String() : null,
                'completed_by' => $p->completed_by,
            ];
        })->all();

        return response()->json([
            'success' => true,
            'payout_enabled' => $payoutEnabled,
            'summary' => [
                'total_requests' => (int) ($summary->total_requests ?? 0),
                'waiting' => (int) ($summary->waiting ?? 0),
                'processing' => (int) ($summary->processing_count ?? 0),
                'completed' => (int) ($summary->completed ?? 0),
                'total_offers_usd' => round((float) ($summary->total_offers_usd ?? 0), 2),
                'total_extra_usd' => round((float) ($summary->total_extra_usd ?? 0), 2),
                'total_held_usd' => round((float) ($summary->total_held_usd ?? 0), 2),
                'total_payable_usd' => round((float) ($summary->total_payable_usd ?? 0), 2),
                'total_payable_bdt' => round((float) ($summary->total_payable_bdt ?? 0), 2),
                'total_paid_usd' => round((float) ($summary->total_paid_usd ?? 0), 2),
                'total_paid_bdt' => round((float) ($summary->total_paid_bdt ?? 0), 2),
            ],
            'months' => $months,
            'data' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * One-click Mark Payable as Paid for a monthly cycle.
     */
    public function markPaid(Request $request, int|string $id): JsonResponse
    {
        $validated = $request->validate([
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $admin = $request->user('api') ?? $request->user();

        $payout = DB::transaction(function () use ($id, $validated, $request, $admin): MyIdPayout {
            /** @var MyIdPayout $row */
            $row = MyIdPayout::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            $payableUsd = Schema::hasColumn('my_id_payouts', 'payable_usd')
                ? (float) ($row->payable_usd ?? 0)
                : (float) $row->total_usd;
            $payableBdt = Schema::hasColumn('my_id_payouts', 'payable_bdt')
                ? (float) ($row->payable_bdt ?? 0)
                : (float) $row->total_bdt;

            $paidUsd = Schema::hasColumn('my_id_payouts', 'paid_usd')
                ? (float) ($row->paid_usd ?? 0)
                : 0.0;
            $paidBdt = Schema::hasColumn('my_id_payouts', 'paid_bdt')
                ? (float) ($row->paid_bdt ?? 0)
                : 0.0;

            $heldUsd = Schema::hasColumn('my_id_payouts', 'held_usd')
                ? (float) ($row->held_usd ?? 0)
                : 0.0;

            $dueUsd = max(0, round($payableUsd - $paidUsd, 4));
            $dueBdt = max(0, round($payableBdt - $paidBdt, 2));

            if (Schema::hasColumn('my_id_payouts', 'paid_usd')) {
                $row->paid_usd = round($paidUsd + $dueUsd, 4);
                $row->paid_bdt = round($paidBdt + $dueBdt, 2);
            }

            if ($heldUsd > 0.0001) {
                $row->status = 'partially_paid';
            } else {
                $row->status = 'completed';
                $row->completed_at = Carbon::now('UTC');
                $row->completed_by = $admin?->id;
            }

            if ($request->has('payment_reference') && Schema::hasColumn('my_id_payouts', 'payment_reference')) {
                $ref = trim((string) ($validated['payment_reference'] ?? ''));
                $row->payment_reference = $ref !== '' ? $ref : null;
            }

            if ($request->has('admin_notes')) {
                $notes = trim((string) ($validated['admin_notes'] ?? ''));
                $row->admin_notes = $notes !== '' ? $notes : null;
            }

            // Attach saved payment method if missing
            if (empty($row->payment_method) && Schema::hasTable('my_ids')) {
                $myIdRec = MyId::query()->where('my_id_code', $row->my_id_code)->first();
                if ($myIdRec && !empty($myIdRec->saved_payment_method)) {
                    $row->payment_method = $myIdRec->saved_payment_method;
                    $row->payment_details = $myIdRec->saved_payment_details;
                }
            }

            $row->save();

            return $row;
        });

        return response()->json([
            'success' => true,
            'message' => $payout->status === 'partially_paid'
                ? "Payable portion marked as Paid for {$payout->my_id_code} ({$payout->payout_month}). Held/Net-60 balance preserved."
                : "Monthly payout marked as Paid for {$payout->my_id_code} ({$payout->payout_month}).",
            'data' => $payout,
        ]);
    }

    /**
     * Revert a Paid / Partially Paid monthly cycle back to unpaid and re-sync status.
     */
    public function revertUnpaid(int|string $id): JsonResponse
    {
        $payout = DB::transaction(function () use ($id): MyIdPayout {
            /** @var MyIdPayout $row */
            $row = MyIdPayout::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (Schema::hasColumn('my_id_payouts', 'paid_usd')) {
                $row->paid_usd = 0;
                $row->paid_bdt = 0;
            }
            if (Schema::hasColumn('my_id_payouts', 'payment_reference')) {
                $row->payment_reference = null;
            }
            $row->status = 'processing';
            $row->completed_at = null;
            $row->completed_by = null;
            $row->save();

            MonthlyPayoutLedgerService::syncMonthlyCycles($row->my_id_code);

            return $row->fresh();
        });

        return response()->json([
            'success' => true,
            'message' => "Payout for {$payout->my_id_code} ({$payout->payout_month}) reverted to unpaid ({$payout->status}).",
            'data' => $payout,
        ]);
    }

    /**
     * Update payout request status (legacy + manual status control).
     */
    public function updateStatus(Request $request, int|string $id): JsonResponse
    {
        $payout = MyIdPayout::query()->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:running,pending,on_hold,waiting,review,accepted,processing,partially_paid,completed,rejected'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
            'payment_reference' => ['nullable', 'string', 'max:255'],
        ]);

        $nextStatus = strtolower(trim($validated['status']));
        $payout->status = $nextStatus;

        if ($request->has('admin_notes')) {
            $notes = trim((string) $request->input('admin_notes', ''));
            $payout->admin_notes = $notes !== '' ? $notes : null;
        }

        if ($request->has('payment_reference') && Schema::hasColumn('my_id_payouts', 'payment_reference')) {
            $ref = trim((string) $request->input('payment_reference', ''));
            $payout->payment_reference = $ref !== '' ? $ref : null;
        }

        if ($nextStatus === 'completed') {
            $payout->completed_at = Carbon::now('UTC');
            if (Schema::hasColumn('my_id_payouts', 'paid_usd')) {
                $payout->paid_usd = $payout->payable_usd ?? $payout->total_usd;
                $payout->paid_bdt = $payout->payable_bdt ?? $payout->total_bdt;
            }
            $user = $request->user('api') ?? $request->user();
            if ($user) {
                $payout->completed_by = $user->id;
            }
        } elseif ($nextStatus !== 'partially_paid' && $payout->completed_at !== null) {
            $payout->completed_at = null;
            $payout->completed_by = null;
        }

        $payout->save();

        return response()->json([
            'success' => true,
            'message' => "Payout status updated to {$nextStatus} successfully.",
            'data' => $payout,
        ]);
    }

    /**
     * Get global My ID payout settings.
     */
    public function getSettings(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'payout_enabled' => Setting::boolean(self::SETTING_PAYOUT_ENABLED, false),
            ],
        ]);
    }

    /**
     * Update global My ID payout settings (enable/disable requests globally).
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'payout_enabled' => ['required', 'boolean'],
        ]);

        $enabled = (bool) $validated['payout_enabled'];
        Setting::setBoolean(self::SETTING_PAYOUT_ENABLED, $enabled);

        return response()->json([
            'success' => true,
            'message' => 'Global My ID payout setting updated.',
            'data' => [
                'payout_enabled' => $enabled,
            ],
        ]);
    }
}
