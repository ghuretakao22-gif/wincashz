<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MyId;
use App\Models\MyIdExtraEarning;
use App\Models\MyIdPayout;
use App\Services\MonthlyPayoutLedgerService;
use App\Services\MyIdEarningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminMyIdExtraEarningController extends Controller
{
    private function isMonthFullyPaidLocked(string $myIdCode, string $month): bool
    {
        if (!Schema::hasTable('my_id_payouts')) {
            return false;
        }

        $payout = MyIdPayout::query()
            ->where('my_id_code', $myIdCode)
            ->where('payout_month', $month)
            ->first();

        if (!$payout) {
            return false;
        }

        $heldUsd = Schema::hasColumn('my_id_payouts', 'held_usd')
            ? (float) ($payout->held_usd ?? 0)
            : 0.0;

        return $payout->status === 'completed' && $heldUsd <= 0.0001;
    }

    public function index(Request $request): JsonResponse
    {
        if (!Schema::hasTable('my_id_extra_earnings')) {
            return response()->json([
                'success' => true,
                'data' => [],
                'summary' => ['count' => 0, 'total_usd' => 0.0, 'total_bdt' => 0.0],
            ]);
        }

        $myIdCode = trim((string) $request->query('my_id_code', ''));
        $month = trim((string) ($request->query('earning_month', $request->query('month', ''))));

        $query = MyIdExtraEarning::query()->orderByDesc('earning_month')->orderByDesc('id');

        if ($myIdCode !== '' && strtolower($myIdCode) !== 'all') {
            $query->where('my_id_code', $myIdCode);
        }

        if ($month !== '' && strtolower($month) !== 'all') {
            $query->where('earning_month', $month);
        }

        $rows = $query->get();

        $myIdsMap = Schema::hasTable('my_ids')
            ? MyId::query()->pluck('friendly_name', 'my_id_code')->all()
            : [];

        $data = $rows->map(fn (MyIdExtraEarning $row): array => [
            'id' => $row->id,
            'my_id_id' => $row->my_id_id,
            'my_id_code' => $row->my_id_code,
            'friendly_name' => $myIdsMap[$row->my_id_code] ?? null,
            'earning_month' => $row->earning_month,
            'amount_usd' => round((float) $row->amount_usd, 4),
            'usd_bdt_rate' => round((float) $row->usd_bdt_rate, 2),
            'amount_bdt' => round((float) $row->amount_bdt, 2),
            'note' => $row->note,
            'created_by' => $row->created_by,
            'created_at' => $row->created_at?->toIso8601String(),
            'updated_at' => $row->updated_at?->toIso8601String(),
        ])->values()->all();

        return response()->json([
            'success' => true,
            'data' => $data,
            'summary' => [
                'count' => count($data),
                'total_usd' => round((float) $rows->sum('amount_usd'), 2),
                'total_bdt' => round((float) $rows->sum('amount_bdt'), 2),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'my_id_code' => ['required', 'string', 'max:50'],
            'earning_month' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'amount_usd' => ['nullable', 'numeric'],
            'amount_bdt' => ['nullable', 'numeric'],
            'usd_bdt_rate' => ['nullable', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if (!array_key_exists('amount_usd', $validated) && !array_key_exists('amount_bdt', $validated)) {
            return response()->json([
                'success' => false,
                'message' => 'Either amount_usd or amount_bdt is required.',
            ], 422);
        }

        if ($validated['amount_usd'] === null && $validated['amount_bdt'] === null) {
            return response()->json([
                'success' => false,
                'message' => 'Either amount_usd or amount_bdt must be provided.',
            ], 422);
        }

        $code = trim($validated['my_id_code']);
        $month = trim($validated['earning_month']);
        $myIdRecord = Schema::hasTable('my_ids')
            ? MyId::query()->where('my_id_code', $code)->first()
            : null;

        if (!$myIdRecord) {
            return response()->json([
                'success' => false,
                'message' => "My ID '{$code}' not found.",
            ], 404);
        }

        if ($this->isMonthFullyPaidLocked($code, $month)) {
            return response()->json([
                'success' => false,
                'message' => "Month {$month} for My ID {$code} is already marked Paid. Revert payout status first before modifying Extra Earn.",
            ], 422);
        }

        $rate = isset($validated['usd_bdt_rate']) && (float) $validated['usd_bdt_rate'] > 0
            ? (float) $validated['usd_bdt_rate']
            : MyIdEarningService::getUsdBdtRate();

        if ($validated['amount_usd'] !== null) {
            $usd = round((float) $validated['amount_usd'], 4);
            $bdt = round($usd * $rate, 2);
        } else {
            $bdt = round((float) $validated['amount_bdt'], 2);
            $usd = $rate > 0 ? round($bdt / $rate, 4) : 0.0;
        }

        $admin = $request->user('api') ?? $request->user();
        $note = isset($validated['note']) && trim((string) $validated['note']) !== ''
            ? trim((string) $validated['note'])
            : null;

        $entry = DB::transaction(function () use ($myIdRecord, $code, $month, $usd, $rate, $bdt, $note, $admin): MyIdExtraEarning {
            $created = MyIdExtraEarning::create([
                'my_id_id' => $myIdRecord->id,
                'my_id_code' => $code,
                'earning_month' => $month,
                'amount_usd' => $usd,
                'usd_bdt_rate' => $rate,
                'amount_bdt' => $bdt,
                'note' => $note,
                'created_by' => $admin?->id,
            ]);

            MonthlyPayoutLedgerService::syncMonthlyCycles($code);

            return $created;
        });

        return response()->json([
            'success' => true,
            'message' => "Extra Earn added for {$code} ({$month}) and monthly ledger synchronized.",
            'data' => $entry,
        ], 201);
    }

    public function update(Request $request, int|string $id): JsonResponse
    {
        $entry = MyIdExtraEarning::query()->find($id);
        if (!$entry) {
            return response()->json([
                'success' => false,
                'message' => "Extra Earn entry #{$id} not found.",
            ], 404);
        }

        $validated = $request->validate([
            'earning_month' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'amount_usd' => ['nullable', 'numeric'],
            'amount_bdt' => ['nullable', 'numeric'],
            'usd_bdt_rate' => ['nullable', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $newMonth = isset($validated['earning_month']) ? trim($validated['earning_month']) : $entry->earning_month;

        if ($this->isMonthFullyPaidLocked($entry->my_id_code, $entry->earning_month) ||
            $this->isMonthFullyPaidLocked($entry->my_id_code, $newMonth)) {
            return response()->json([
                'success' => false,
                'message' => "Cannot edit Extra Earn for a fully Paid month. Revert payout status first.",
            ], 422);
        }

        $rate = isset($validated['usd_bdt_rate']) && (float) $validated['usd_bdt_rate'] > 0
            ? (float) $validated['usd_bdt_rate']
            : ((float) $entry->usd_bdt_rate > 0 ? (float) $entry->usd_bdt_rate : MyIdEarningService::getUsdBdtRate());

        if (array_key_exists('amount_usd', $validated) && $validated['amount_usd'] !== null) {
            $usd = round((float) $validated['amount_usd'], 4);
            $bdt = round($usd * $rate, 2);
        } elseif (array_key_exists('amount_bdt', $validated) && $validated['amount_bdt'] !== null) {
            $bdt = round((float) $validated['amount_bdt'], 2);
            $usd = $rate > 0 ? round($bdt / $rate, 4) : 0.0;
        } else {
            $usd = round((float) $entry->amount_usd, 4);
            $bdt = round($usd * $rate, 2);
        }

        DB::transaction(function () use ($entry, $newMonth, $usd, $rate, $bdt, $request, $validated): void {
            $entry->earning_month = $newMonth;
            $entry->amount_usd = $usd;
            $entry->usd_bdt_rate = $rate;
            $entry->amount_bdt = $bdt;
            if ($request->has('note')) {
                $note = trim((string) ($validated['note'] ?? ''));
                $entry->note = $note !== '' ? $note : null;
            }
            $entry->save();

            MonthlyPayoutLedgerService::syncMonthlyCycles($entry->my_id_code);
        });

        return response()->json([
            'success' => true,
            'message' => "Extra Earn #{$entry->id} updated and monthly ledger synchronized.",
            'data' => $entry->fresh(),
        ]);
    }

    public function destroy(int|string $id): JsonResponse
    {
        $entry = MyIdExtraEarning::query()->find($id);
        if (!$entry) {
            return response()->json([
                'success' => false,
                'message' => "Extra Earn entry #{$id} not found.",
            ], 404);
        }

        if ($this->isMonthFullyPaidLocked($entry->my_id_code, $entry->earning_month)) {
            return response()->json([
                'success' => false,
                'message' => "Cannot delete Extra Earn for a fully Paid month ({$entry->earning_month}). Revert payout status first.",
            ], 422);
        }

        $code = $entry->my_id_code;

        DB::transaction(function () use ($entry, $code): void {
            $entry->delete();
            MonthlyPayoutLedgerService::syncMonthlyCycles($code);
        });

        return response()->json([
            'success' => true,
            'message' => "Extra Earn #{$id} deleted and monthly ledger synchronized.",
        ]);
    }
}
