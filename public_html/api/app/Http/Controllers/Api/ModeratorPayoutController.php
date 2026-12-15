<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MyId;
use App\Models\MyIdPayout;
use App\Models\Setting;
use App\Services\MonthlyPayoutLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ModeratorPayoutController extends Controller
{
    /**
     * Get automated monthly Net-30/Net-60 payout ledger, hold breakdown, and saved payment method.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? $request->user();
        $myIdCode = trim((string) ($user?->my_id ?? ''));

        $payoutEnabled = Setting::boolean(AdminMyIdPayoutController::SETTING_PAYOUT_ENABLED, false);
        $currentMonth = Carbon::now('UTC')->format('Y-m');
        $todayUtc = Carbon::now('UTC')->startOfDay();

        if ($myIdCode === '') {
            return response()->json([
                'status' => 'success',
                'data' => [
                    'my_id' => null,
                    'friendly_name' => null,
                    'has_my_id' => false,
                    'has_payment_method' => false,
                    'saved_payment_method' => null,
                    'saved_payment_details' => null,
                    'payout_enabled' => $payoutEnabled,
                    'selected_month' => $currentMonth,
                    'months' => [$currentMonth],
                    'summary' => [
                        'running_usd' => 0.0,
                        'running_bdt' => 0.0,
                        'pending_net30_usd' => 0.0,
                        'pending_net30_bdt' => 0.0,
                        'held_usd' => 0.0,
                        'held_bdt' => 0.0,
                        'processing_usd' => 0.0,
                        'processing_bdt' => 0.0,
                        'paid_usd' => 0.0,
                        'paid_bdt' => 0.0,
                    ],
                    'selected_month_data' => [
                        'total_offers' => 0,
                        'total_usd' => 0.0,
                        'total_bdt' => 0.0,
                        'payout_status' => 'NOT_REQUESTED',
                        'can_submit' => false,
                        'existing_payout' => null,
                    ],
                    'ledger' => [],
                    'history' => [],
                ],
            ]);
        }

        // Sync monthly cycles for this My ID so November, current month, holds & Extra Earn are always live
        MonthlyPayoutLedgerService::syncMonthlyCycles($myIdCode);

        $myIdRecord = Schema::hasTable('my_ids')
            ? MyId::query()->where('my_id_code', $myIdCode)->first()
            : null;
        $friendlyName = $myIdRecord?->friendly_name;
        $hasPaymentMethod = !empty($myIdRecord?->saved_payment_method);

        $payouts = Schema::hasTable('my_id_payouts')
            ? MyIdPayout::query()
                ->where('my_id_code', $myIdCode)
                ->orderByDesc('payout_month')
                ->get()
            : collect();

        $hasExpanded = Schema::hasTable('my_id_payouts') && Schema::hasColumn('my_id_payouts', 'offers_usd');

        $runningUsd = 0.0;
        $runningBdt = 0.0;
        $pendingNet30Usd = 0.0;
        $pendingNet30Bdt = 0.0;
        $heldTotalUsd = 0.0;
        $heldTotalBdt = 0.0;
        $processingUsd = 0.0;
        $processingBdt = 0.0;
        $paidTotalUsd = 0.0;
        $paidTotalBdt = 0.0;

        $ledger = $payouts->map(function (MyIdPayout $p) use (
            $hasExpanded,
            $todayUtc,
            &$runningUsd,
            &$runningBdt,
            &$pendingNet30Usd,
            &$pendingNet30Bdt,
            &$heldTotalUsd,
            &$heldTotalBdt,
            &$processingUsd,
            &$processingBdt,
            &$paidTotalUsd,
            &$paidTotalBdt
        ): array {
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

            $releaseDate = $hasExpanded && $p->net30_release_date
                ? $p->net30_release_date->copy()->startOfDay()
                : Carbon::createFromFormat('Y-m', $p->payout_month, 'UTC')->endOfMonth()->startOfDay()->addDays(30);

            $daysRemaining = max(0, (int) $todayUtc->diffInDays($releaseDate, false));

            $status = strtolower((string) $p->status);

            if ($status === 'running') {
                $runningUsd += $payableUsd;
                $runningBdt += $payableBdt;
            } elseif ($status === 'pending' || $status === 'waiting') {
                $pendingNet30Usd += $dueUsd;
                $pendingNet30Bdt += $dueBdt;
            } elseif ($status === 'processing' || $status === 'accepted' || $status === 'review') {
                $processingUsd += $dueUsd;
                $processingBdt += $dueBdt;
            }

            if ($status !== 'completed' && $status !== 'rejected') {
                $heldTotalUsd += $heldUsd;
                $heldTotalBdt += $heldBdt;
            }

            $paidTotalUsd += $paidUsd;
            $paidTotalBdt += $paidBdt;

            $statusUpper = strtoupper($status);
            $statusLabel = match ($statusUpper) {
                'RUNNING' => 'RUNNING',
                'PENDING', 'WAITING' => 'PENDING (NET-30)',
                'ON_HOLD' => 'ON HOLD',
                'PROCESSING', 'ACCEPTED' => 'PROCESSING',
                'PARTIALLY_PAID' => 'PARTIALLY PAID',
                'COMPLETED', 'PAID' => 'PAID',
                default => $statusUpper,
            };

            return [
                'id' => $p->id,
                'month' => $p->payout_month,
                'payout_month' => $p->payout_month,
                'offers' => $p->total_offers,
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
                'usd' => round((float) $p->total_usd, 2),
                'bdt' => round((float) $p->total_bdt, 2),
                'hold_breakdown' => $hasExpanded ? ($p->hold_breakdown ?? []) : [],
                'net30_release_date' => $releaseDate->toDateString(),
                'net60_release_date' => $hasExpanded && $p->net60_release_date ? $p->net60_release_date->toDateString() : null,
                'days_remaining' => $daysRemaining,
                'method' => $p->payment_method,
                'details' => $p->payment_details,
                'status' => $status,
                'status_label' => $statusLabel,
                'payment_reference' => $hasExpanded ? $p->payment_reference : null,
                'admin_notes' => $p->admin_notes,
                'requested_date' => $p->created_at ? $p->created_at->format('Y-m-d H:i') : null,
                'paid_date' => $p->completed_at ? $p->completed_at->format('Y-m-d H:i') : null,
            ];
        })->values()->all();

        $allMonths = collect($ledger)->pluck('month')->push($currentMonth)->unique()->sortDesc()->values()->all();
        $requestedMonth = trim((string) $request->query('month', ''));
        $selectedMonth = ($requestedMonth !== '' && in_array($requestedMonth, $allMonths, true))
            ? $requestedMonth
            : ($allMonths[0] ?? $currentMonth);

        $selectedRow = collect($ledger)->firstWhere('month', $selectedMonth);
        $selectedOffers = (int) ($selectedRow['total_offers'] ?? 0);
        $selectedUsd = (float) ($selectedRow['usd'] ?? 0.0);
        $selectedBdt = (float) ($selectedRow['bdt'] ?? 0.0);

        if (!$selectedRow && Schema::hasTable('my_id_earnings')) {
            $fallbackStats = DB::table('my_id_earnings')
                ->where('my_id_code', $myIdCode)
                ->where(function ($q) use ($selectedMonth): void {
                    $q->where('completed_at', 'like', $selectedMonth . '%')
                        ->orWhere(function ($q2) use ($selectedMonth): void {
                            $q2->whereNull('completed_at')->where('created_at', 'like', $selectedMonth . '%');
                        });
                })
                ->selectRaw('COUNT(*) as total_offers, COALESCE(SUM(payout_usd), 0) as total_usd, COALESCE(SUM(payout_bdt), 0) as total_bdt')
                ->first();
            $selectedOffers = (int) ($fallbackStats->total_offers ?? 0);
            $selectedUsd = round((float) ($fallbackStats->total_usd ?? 0), 2);
            $selectedBdt = round((float) ($fallbackStats->total_bdt ?? 0), 2);
        }

        $canSubmitLegacy = ($selectedRow === null || empty($selectedRow['method'])) && $payoutEnabled && ($selectedBdt > 0) && ($selectedOffers > 0);

        return response()->json([
            'status' => 'success',
            'data' => [
                'my_id' => $myIdCode,
                'friendly_name' => $friendlyName,
                'has_my_id' => true,
                'has_payment_method' => $hasPaymentMethod,
                'saved_payment_method' => $myIdRecord?->saved_payment_method,
                'saved_payment_details' => $myIdRecord?->saved_payment_details,
                'payment_method_updated_at' => $myIdRecord?->payment_method_updated_at?->toIso8601String(),
                'payout_enabled' => $payoutEnabled,
                'selected_month' => $selectedMonth,
                'months' => $allMonths,
                'summary' => [
                    'running_usd' => round($runningUsd, 2),
                    'running_bdt' => round($runningBdt, 2),
                    'pending_net30_usd' => round($pendingNet30Usd, 2),
                    'pending_net30_bdt' => round($pendingNet30Bdt, 2),
                    'held_usd' => round($heldTotalUsd, 2),
                    'held_bdt' => round($heldTotalBdt, 2),
                    'processing_usd' => round($processingUsd, 2),
                    'processing_bdt' => round($processingBdt, 2),
                    'paid_usd' => round($paidTotalUsd, 2),
                    'paid_bdt' => round($paidTotalBdt, 2),
                ],
                'selected_month_data' => [
                    'total_offers' => $selectedOffers,
                    'total_usd' => $selectedUsd,
                    'total_bdt' => $selectedBdt,
                    'payout_status' => $selectedRow ? strtoupper($selectedRow['status']) : 'NOT_REQUESTED',
                    'can_submit' => $canSubmitLegacy,
                    'existing_payout' => $selectedRow,
                ],
                'ledger' => $ledger,
                'history' => $ledger,
            ],
        ]);
    }

    /**
     * Get the authenticated moderator's saved payment method for their My ID.
     */
    public function getPaymentMethod(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? $request->user();
        $myIdCode = trim((string) ($user?->my_id ?? ''));

        if ($myIdCode === '' || !Schema::hasTable('my_ids')) {
            return response()->json([
                'status' => 'success',
                'data' => [
                    'my_id' => $myIdCode !== '' ? $myIdCode : null,
                    'has_payment_method' => false,
                    'saved_payment_method' => null,
                    'saved_payment_details' => null,
                ],
            ]);
        }

        $myIdRecord = MyId::query()->where('my_id_code', $myIdCode)->first();

        return response()->json([
            'status' => 'success',
            'data' => [
                'my_id' => $myIdCode,
                'has_payment_method' => !empty($myIdRecord?->saved_payment_method),
                'saved_payment_method' => $myIdRecord?->saved_payment_method,
                'saved_payment_details' => $myIdRecord?->saved_payment_details,
                'payment_method_updated_at' => $myIdRecord?->payment_method_updated_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Save or update the moderator's payout method on their My ID.
     */
    public function savePaymentMethod(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? $request->user();
        $myIdCode = trim((string) ($user?->my_id ?? ''));

        if ($myIdCode === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'Your account is not linked to an active My ID.',
            ], 422);
        }

        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:bkash,nagad,bank,binance'],
            'mobile_number' => ['nullable', 'string', 'max:30'],
            'account_holder_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'branch_name' => ['nullable', 'string', 'max:255'],
            'binance_id' => ['nullable', 'string', 'max:150'],
            'wallet_address' => ['nullable', 'string', 'max:255'],
            'payment_details' => ['nullable', 'array'],
        ]);

        $method = strtolower(trim($validated['payment_method']));
        $incomingDetails = is_array($validated['payment_details'] ?? null) ? $validated['payment_details'] : [];

        if ($method === 'bkash' || $method === 'nagad') {
            $mobile = trim((string) ($validated['mobile_number'] ?? $incomingDetails['mobile_number'] ?? ''));
            if ($mobile === '' || strlen($mobile) < 10 || !preg_match('/^[0-9+\s-]+$/', $mobile)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Please enter a valid 11-digit mobile number.',
                ], 422);
            }
            $details = ['mobile_number' => $mobile];
        } elseif ($method === 'bank') {
            $holder = trim((string) ($validated['account_holder_name'] ?? $incomingDetails['account_holder_name'] ?? ''));
            $accNo = trim((string) ($validated['account_number'] ?? $incomingDetails['account_number'] ?? ''));
            $bankName = trim((string) ($validated['bank_name'] ?? $incomingDetails['bank_name'] ?? ''));
            $branch = trim((string) ($validated['branch_name'] ?? $incomingDetails['branch_name'] ?? ''));

            if ($holder === '' || $accNo === '' || $bankName === '') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Account holder name, account number, and bank name are required.',
                ], 422);
            }

            $details = [
                'account_holder_name' => $holder,
                'account_number' => $accNo,
                'bank_name' => $bankName,
                'branch_name' => $branch,
            ];
        } else {
            // binance
            $binanceId = trim((string) ($validated['binance_id'] ?? $incomingDetails['binance_id'] ?? ''));
            $walletAddress = trim((string) ($validated['wallet_address'] ?? $incomingDetails['wallet_address'] ?? ''));
            if ($binanceId === '' && $walletAddress === '') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Binance Pay ID or USDT (TRC20) address is required.',
                ], 422);
            }
            $details = array_filter([
                'binance_id' => $binanceId,
                'wallet_address' => $walletAddress,
            ], fn ($v) => $v !== '');
        }

        $myIdRecord = DB::transaction(function () use ($myIdCode, $method, $details): ?MyId {
            $record = MyId::query()->where('my_id_code', $myIdCode)->first();
            if (!$record) {
                return null;
            }

            if (Schema::hasColumn('my_ids', 'saved_payment_method')) {
                $record->saved_payment_method = $method;
                $record->saved_payment_details = $details;
                $record->payment_method_updated_at = Carbon::now('UTC');
                $record->save();
            }

            // Attach onto unpaid payout cycles
            if (Schema::hasTable('my_id_payouts')) {
                MyIdPayout::query()
                    ->where('my_id_code', $myIdCode)
                    ->whereNotIn('status', ['completed', 'rejected'])
                    ->update([
                        'payment_method' => $method,
                        'payment_details' => json_encode($details, JSON_UNESCAPED_UNICODE),
                    ]);
            }

            return $record->fresh();
        });

        if (!$myIdRecord) {
            return response()->json([
                'status' => 'error',
                'message' => 'My ID record not found.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Payment method saved successfully.',
            'data' => [
                'my_id' => $myIdCode,
                'has_payment_method' => true,
                'saved_payment_method' => $myIdRecord->saved_payment_method,
                'saved_payment_details' => $myIdRecord->saved_payment_details,
                'payment_method_updated_at' => $myIdRecord->payment_method_updated_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Legacy manual payout submission (kept backward-compatible with Phase 12 tests).
     */
    public function store(Request $request): JsonResponse
    {
        if (!Setting::boolean(AdminMyIdPayoutController::SETTING_PAYOUT_ENABLED, false)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Payout requests are temporarily disabled by the administrator.',
            ], 422);
        }

        $user = $request->user('api') ?? $request->user();
        $myIdCode = trim((string) ($user?->my_id ?? ''));

        if ($myIdCode === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'Your account is not linked to an active My ID.',
            ], 422);
        }

        $validated = $request->validate([
            'month' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'payment_method' => ['required', 'string', 'in:bkash,nagad,bank'],
        ]);

        $month = $validated['month'];
        $method = $validated['payment_method'];

        $paymentDetails = [];
        if ($method === 'bkash' || $method === 'nagad') {
            $subVal = $request->validate([
                'mobile_number' => ['required', 'string', 'min:10', 'max:20', 'regex:/^[0-9+\s-]+$/'],
            ]);
            $paymentDetails = ['mobile_number' => trim($subVal['mobile_number'])];
        } else {
            $subVal = $request->validate([
                'account_holder_name' => ['required', 'string', 'max:255'],
                'account_number' => ['required', 'string', 'max:100'],
                'bank_name' => ['required', 'string', 'max:255'],
                'branch_name' => ['nullable', 'string', 'max:255'],
            ]);
            $paymentDetails = [
                'account_holder_name' => trim($subVal['account_holder_name']),
                'account_number' => trim($subVal['account_number']),
                'bank_name' => trim($subVal['bank_name']),
                'branch_name' => trim((string) ($subVal['branch_name'] ?? '')),
            ];
        }

        $existing = MyIdPayout::query()
            ->where('my_id_code', $myIdCode)
            ->where('payout_month', $month)
            ->first();

        if ($existing && !empty($existing->payment_method)) {
            $statusWord = $existing->status === 'completed' ? 'already been paid' : 'already been submitted for review';
            return response()->json([
                'status' => 'error',
                'message' => "Payout for {$month} has {$statusWord}. A month cannot be requested twice.",
            ], 422);
        }

        $stats = DB::table('my_id_earnings')
            ->where('my_id_code', $myIdCode)
            ->where(function ($q) use ($month): void {
                $q->where('completed_at', 'like', $month . '%')
                    ->orWhere(function ($q2) use ($month): void {
                        $q2->whereNull('completed_at')->where('created_at', 'like', $month . '%');
                    });
            })
            ->selectRaw('COUNT(*) as total_offers, COALESCE(SUM(payout_usd), 0) as total_usd, COALESCE(SUM(payout_bdt), 0) as total_bdt')
            ->first();

        $offers = (int) ($stats->total_offers ?? 0);
        $usd = round((float) ($stats->total_usd ?? 0), 2);
        $bdt = round((float) ($stats->total_bdt ?? 0), 2);

        if ($bdt <= 0 || $offers <= 0) {
            return response()->json([
                'status' => 'error',
                'message' => "No eligible earnings found for {$month}.",
            ], 422);
        }

        if ($existing) {
            $existing->update([
                'user_id' => $user->id,
                'payment_method' => $method,
                'payment_details' => $paymentDetails,
                'status' => 'waiting',
            ]);
            $payout = $existing->fresh();
        } else {
            $payout = MyIdPayout::create([
                'my_id_code' => $myIdCode,
                'user_id' => $user->id,
                'payout_month' => $month,
                'total_offers' => $offers,
                'total_usd' => $usd,
                'total_bdt' => $bdt,
                'payment_method' => $method,
                'payment_details' => $paymentDetails,
                'status' => 'waiting',
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Payout request submitted successfully and is waiting for review.',
            'data' => [
                'id' => $payout->id,
                'my_id_code' => $payout->my_id_code,
                'payout_month' => $payout->payout_month,
                'total_offers' => $payout->total_offers,
                'total_usd' => (float) $payout->total_usd,
                'total_bdt' => (float) $payout->total_bdt,
                'payment_method' => $payout->payment_method,
                'payment_details' => $payout->payment_details,
                'status' => $payout->status,
                'requested_at' => $payout->created_at?->toIso8601String(),
            ],
        ], 201);
    }
}
