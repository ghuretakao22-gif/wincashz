<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MyIdProviderPayoutSetting;
use App\Services\MonthlyPayoutLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminProviderPayoutSettingController extends Controller
{
    public function index(): JsonResponse
    {
        if (!Schema::hasTable('my_id_provider_payout_settings')) {
            return response()->json([
                'success' => true,
                'data' => [],
            ]);
        }

        $settings = MonthlyPayoutLedgerService::discoverProviders();

        // Compute live unpaid earnings and held totals per provider from my_id_payouts.hold_breakdown
        $heldStatsByProvider = [];
        $unpaidStatsByProvider = [];

        if (Schema::hasTable('my_id_payouts') && Schema::hasColumn('my_id_payouts', 'hold_breakdown')) {
            $payouts = DB::table('my_id_payouts')
                ->whereNotIn('status', ['completed', 'rejected'])
                ->get(['hold_breakdown']);

            foreach ($payouts as $p) {
                $breakdown = is_string($p->hold_breakdown)
                    ? json_decode($p->hold_breakdown, true)
                    : (is_array($p->hold_breakdown) ? $p->hold_breakdown : []);

                if (!is_array($breakdown)) {
                    continue;
                }

                foreach ($breakdown as $item) {
                    $pKey = MonthlyPayoutLedgerService::normalizeProviderKey((string) ($item['provider_key'] ?? $item['provider'] ?? ''));
                    if ($pKey === '') {
                        continue;
                    }
                    $heldStatsByProvider[$pKey] ??= ['my_ids_count' => 0, 'held_usd' => 0.0, 'held_bdt' => 0.0];
                    $heldStatsByProvider[$pKey]['my_ids_count'] += 1;
                    $heldStatsByProvider[$pKey]['held_usd'] += (float) ($item['usd'] ?? 0);
                    $heldStatsByProvider[$pKey]['held_bdt'] += (float) ($item['bdt'] ?? 0);
                }
            }
        }

        if (Schema::hasTable('my_id_earnings')) {
            $rows = DB::table('my_id_earnings')
                ->selectRaw('LOWER(TRIM(provider)) as p_key, COUNT(*) as offers_count, COALESCE(SUM(payout_usd), 0) as total_usd, COALESCE(SUM(payout_bdt), 0) as total_bdt')
                ->groupBy('p_key')
                ->get();

            foreach ($rows as $row) {
                $k = (string) ($row->p_key ?? '');
                if ($k !== '') {
                    $unpaidStatsByProvider[$k] = [
                        'offers_count' => (int) $row->offers_count,
                        'total_usd' => round((float) $row->total_usd, 2),
                        'total_bdt' => round((float) $row->total_bdt, 2),
                    ];
                }
            }
        }

        $data = $settings->sortBy('provider_name')->values()->map(function (MyIdProviderPayoutSetting $setting) use ($heldStatsByProvider, $unpaidStatsByProvider): array {
            $k = $setting->provider_key;
            $held = $heldStatsByProvider[$k] ?? ['my_ids_count' => 0, 'held_usd' => 0.0, 'held_bdt' => 0.0];
            $earned = $unpaidStatsByProvider[$k] ?? ['offers_count' => 0, 'total_usd' => 0.0, 'total_bdt' => 0.0];

            return [
                'id' => $setting->id,
                'provider_key' => $k,
                'provider_name' => $setting->provider_name,
                'payout_term_days' => (int) $setting->payout_term_days,
                'is_held' => (bool) $setting->is_held,
                'hold_reason' => $setting->hold_reason,
                'held_my_ids_count' => $held['my_ids_count'],
                'held_usd' => round($held['held_usd'], 2),
                'held_bdt' => round($held['held_bdt'], 2),
                'total_offers' => $earned['offers_count'],
                'total_usd' => $earned['total_usd'],
                'total_bdt' => $earned['total_bdt'],
                'updated_at' => $setting->updated_at?->toIso8601String(),
            ];
        })->all();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function update(Request $request, string $providerKey): JsonResponse
    {
        $key = MonthlyPayoutLedgerService::normalizeProviderKey(urldecode($providerKey));
        if ($key === '') {
            return response()->json([
                'success' => false,
                'message' => 'Provider key is required.',
            ], 422);
        }

        $validated = $request->validate([
            'payout_term_days' => ['nullable', 'integer', 'in:30,60'],
            'is_held' => ['nullable', 'boolean'],
            'hold_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $admin = $request->user('api') ?? $request->user();

        $result = DB::transaction(function () use ($key, $validated, $request, $admin): array {
            $setting = MyIdProviderPayoutSetting::query()->where('provider_key', $key)->first();
            if (!$setting) {
                $setting = MyIdProviderPayoutSetting::create([
                    'provider_key' => $key,
                    'provider_name' => ucfirst($key),
                    'payout_term_days' => 30,
                    'is_held' => false,
                ]);
            }

            if (array_key_exists('payout_term_days', $validated) && $validated['payout_term_days'] !== null) {
                $setting->payout_term_days = (int) $validated['payout_term_days'];
            }

            if (array_key_exists('is_held', $validated) && $validated['is_held'] !== null) {
                $setting->is_held = (bool) $validated['is_held'];
            }

            if ($request->has('hold_reason')) {
                $reason = trim((string) ($validated['hold_reason'] ?? ''));
                $setting->hold_reason = $reason !== '' ? $reason : null;
            }

            if (!$setting->is_held && !$request->has('hold_reason')) {
                $setting->hold_reason = null;
            }

            $setting->updated_by = $admin?->id;
            $setting->save();

            $syncSummary = MonthlyPayoutLedgerService::syncMonthlyCycles();

            return [
                'setting' => $setting,
                'sync_summary' => $syncSummary,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => "Provider '{$result['setting']->provider_name}' payout settings updated and all monthly cycles synchronized.",
            'data' => $result['setting'],
            'sync_summary' => $result['sync_summary'],
        ]);
    }
}
