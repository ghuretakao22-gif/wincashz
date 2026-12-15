<?php

namespace App\Services;

use App\Models\MyId;
use App\Models\MyIdPayout;
use App\Models\MyIdProviderPayoutSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MonthlyPayoutLedgerService
{
    public const RETROACTIVE_START_MONTH = '2026-11';

    public static function normalizeProviderKey(string $provider): string
    {
        return strtolower(trim($provider));
    }

    /**
     * Discover all providers from offerwalls, my_id_earnings, and payout rules,
     * ensuring each exists in my_id_provider_payout_settings.
     *
     * @return Collection<string, MyIdProviderPayoutSetting>
     */
    public static function discoverProviders(): Collection
    {
        if (!Schema::hasTable('my_id_provider_payout_settings')) {
            return collect();
        }

        $discovered = [];

        if (Schema::hasTable('offerwalls')) {
            $offerwallCols = Schema::getColumnListing('offerwalls');
            $candidateCols = ['slug', 'postback_slug', 'provider', 'code', 'name', 'title'];
            $selectCols = array_values(array_intersect($candidateCols, $offerwallCols));

            if (!empty($selectCols)) {
                $walls = DB::table('offerwalls')->get($selectCols);
                foreach ($walls as $wall) {
                    $raw = trim((string) (
                        ($wall->slug ?? null)
                        ?: ($wall->postback_slug ?? null)
                        ?: ($wall->provider ?? null)
                        ?: ($wall->code ?? null)
                        ?: ($wall->name ?? null)
                        ?: ($wall->title ?? null)
                        ?: ''
                    ));
                    if ($raw !== '') {
                        $key = static::normalizeProviderKey($raw);
                        $display = trim((string) (($wall->name ?? null) ?: ($wall->title ?? null) ?: $raw));
                        $discovered[$key] = $display !== '' ? $display : $raw;
                    }
                }
            }
        }

        if (Schema::hasTable('my_id_earnings') && Schema::hasColumn('my_id_earnings', 'provider')) {
            $providers = DB::table('my_id_earnings')
                ->whereNotNull('provider')
                ->where('provider', '!=', '')
                ->distinct()
                ->pluck('provider');
            foreach ($providers as $prov) {
                $raw = trim((string) $prov);
                if ($raw !== '') {
                    $key = static::normalizeProviderKey($raw);
                    $discovered[$key] ??= $raw;
                }
            }
        }

        if (Schema::hasTable('my_id_payout_rules') && Schema::hasColumn('my_id_payout_rules', 'provider')) {
            $ruleProviders = DB::table('my_id_payout_rules')
                ->whereNotNull('provider')
                ->where('provider', '!=', '')
                ->distinct()
                ->pluck('provider');
            foreach ($ruleProviders as $prov) {
                $raw = trim((string) $prov);
                if ($raw !== '') {
                    $key = static::normalizeProviderKey($raw);
                    $discovered[$key] ??= $raw;
                }
            }
        }

        $existing = MyIdProviderPayoutSetting::query()->get()->keyBy('provider_key');

        foreach ($discovered as $key => $displayName) {
            if (!$existing->has($key)) {
                $created = MyIdProviderPayoutSetting::create([
                    'provider_key' => $key,
                    'provider_name' => $displayName,
                    'payout_term_days' => 30,
                    'is_held' => false,
                ]);
                $existing->put($key, $created);
            }
        }

        return $existing;
    }

    /**
     * Synchronize all monthly payout cycles (idempotent, transactional).
     *
     * @return array{
     *   synced_cycles: int,
     *   my_ids_processed: int,
     *   as_of_utc: string
     * }
     */
    public static function syncMonthlyCycles(?string $myIdCode = null, ?Carbon $asOfNow = null): array
    {
        $now = ($asOfNow ? $asOfNow->copy() : Carbon::now('UTC'))->setTimezone('UTC');
        $currentMonth = $now->format('Y-m');
        $filterCode = $myIdCode !== null && trim($myIdCode) !== '' ? trim($myIdCode) : null;

        return DB::transaction(function () use ($now, $currentMonth, $filterCode): array {
            if (!Schema::hasTable('my_id_payouts')) {
                return [
                    'synced_cycles' => 0,
                    'my_ids_processed' => 0,
                    'as_of_utc' => $now->toIso8601String(),
                ];
            }

            $providerSettings = static::discoverProviders();
            $hasExtraTable = Schema::hasTable('my_id_extra_earnings');
            $hasEarningsTable = Schema::hasTable('my_id_earnings');
            $hasExpandedCols = Schema::hasColumn('my_id_payouts', 'offers_usd');

            // Collect all distinct (my_id_code, YYYY-MM) pairs
            $pairs = [];
            $addPair = static function (string $code, string $month) use (&$pairs, $filterCode): void {
                $c = trim($code);
                $m = trim($month);
                if ($c === '' || !preg_match('/^\d{4}-\d{2}$/', $m)) {
                    return;
                }
                if ($filterCode !== null && $c !== $filterCode) {
                    return;
                }
                $pairs[$c . '|' . $m] = [$c, $m];
            };

            if ($hasEarningsTable) {
                $q = DB::table('my_id_earnings')
                    ->selectRaw("DISTINCT TRIM(my_id_code) as code, SUBSTR(COALESCE(completed_at, created_at), 1, 7) as m");
                if ($filterCode !== null) {
                    $q->where('my_id_code', $filterCode);
                }
                foreach ($q->get() as $row) {
                    $addPair((string) ($row->code ?? ''), (string) ($row->m ?? ''));
                }
            }

            if ($hasExtraTable) {
                $q = DB::table('my_id_extra_earnings')
                    ->selectRaw('DISTINCT TRIM(my_id_code) as code, earning_month as m');
                if ($filterCode !== null) {
                    $q->where('my_id_code', $filterCode);
                }
                foreach ($q->get() as $row) {
                    $addPair((string) ($row->code ?? ''), (string) ($row->m ?? ''));
                }
            }

            $existingPayoutsQuery = MyIdPayout::query();
            if ($filterCode !== null) {
                $existingPayoutsQuery->where('my_id_code', $filterCode);
            }
            $existingPayouts = $existingPayoutsQuery->get()->keyBy(
                fn (MyIdPayout $p) => trim((string) $p->my_id_code) . '|' . trim((string) $p->payout_month)
            );
            foreach ($existingPayouts as $p) {
                $addPair((string) $p->my_id_code, (string) $p->payout_month);
            }

            // Ensure active My IDs always have a current-month running row
            $myIdsByCode = collect();
            if (Schema::hasTable('my_ids')) {
                $myIdQuery = MyId::query();
                if ($filterCode !== null) {
                    $myIdQuery->where('my_id_code', $filterCode);
                }
                $myIds = $myIdQuery->get();
                $myIdsByCode = $myIds->keyBy('my_id_code');

                foreach ($myIds as $m) {
                    if ($m->is_active) {
                        $addPair((string) $m->my_id_code, $currentMonth);
                    }
                }
            }

            $syncedCycles = 0;
            $processedMyIds = [];

            foreach ($pairs as $pairKey => [$code, $month]) {
                /** @var MyIdPayout|null $existing */
                $existing = $existingPayouts->get($pairKey);
                /** @var MyId|null $myIdRecord */
                $myIdRecord = $myIdsByCode->get($code);

                $periodStart = Carbon::createFromFormat('!Y-m', $month, 'UTC')->startOfMonth();
                $periodEnd = $periodStart->copy()->endOfMonth()->startOfDay();
                $net30ReleaseDate = $periodEnd->copy()->addDays(30);
                $net60ReleaseDate = $periodEnd->copy()->addDays(60);

                // Aggregate offers by provider for this (code, month)
                $offersCount = 0;
                $offersUsd = 0.0;
                $offersBdt = 0.0;
                $heldUsd = 0.0;
                $heldBdt = 0.0;
                $net60PendingUsd = 0.0;
                $net60PendingBdt = 0.0;
                $holdBreakdown = [];

                if ($hasEarningsTable) {
                    $providerRows = DB::table('my_id_earnings')
                        ->where('my_id_code', $code)
                        ->where(function ($q) use ($month): void {
                            $q->where('completed_at', 'like', $month . '%')
                                ->orWhere(function ($q2) use ($month): void {
                                    $q2->whereNull('completed_at')->where('created_at', 'like', $month . '%');
                                });
                        })
                        ->selectRaw("
                            LOWER(TRIM(COALESCE(provider, ''))) as provider_key,
                            MAX(COALESCE(NULLIF(TRIM(provider), ''), 'Unknown Provider')) as display_provider,
                            COUNT(*) as cnt,
                            COALESCE(SUM(payout_usd), 0) as usd,
                            COALESCE(SUM(payout_bdt), 0) as bdt
                        ")
                        ->groupBy('provider_key')
                        ->get();

                    foreach ($providerRows as $pRow) {
                        $pKey = (string) ($pRow->provider_key ?? '');
                        $pName = (string) ($pRow->display_provider ?? 'Unknown Provider');
                        $cnt = (int) ($pRow->cnt ?? 0);
                        $pUsd = round((float) ($pRow->usd ?? 0), 4);
                        $pBdt = round((float) ($pRow->bdt ?? 0), 2);

                        $offersCount += $cnt;
                        $offersUsd += $pUsd;
                        $offersBdt += $pBdt;

                        /** @var MyIdProviderPayoutSetting|null $setting */
                        $setting = $providerSettings->get($pKey);
                        $termDays = (int) ($setting?->payout_term_days ?? 30);
                        $isHeld = (bool) ($setting?->is_held ?? false);

                        if ($isHeld && $pUsd > 0) {
                            $heldUsd += $pUsd;
                            $heldBdt += $pBdt;
                            $holdBreakdown[] = [
                                'provider' => $setting?->provider_name ?: $pName,
                                'provider_key' => $pKey,
                                'type' => 'manual_hold',
                                'reason' => $setting?->hold_reason ?: 'Admin manual hold',
                                'release_date' => null,
                                'usd' => round($pUsd, 4),
                                'bdt' => round($pBdt, 2),
                            ];
                        } elseif ($termDays >= 60 && $now->lt($net60ReleaseDate) && $pUsd > 0) {
                            $net60PendingUsd += $pUsd;
                            $net60PendingBdt += $pBdt;
                            $heldUsd += $pUsd;
                            $heldBdt += $pBdt;
                            $holdBreakdown[] = [
                                'provider' => $setting?->provider_name ?: $pName,
                                'provider_key' => $pKey,
                                'type' => 'net60',
                                'reason' => 'Net-60 provider maturity',
                                'release_date' => $net60ReleaseDate->toDateString(),
                                'usd' => round($pUsd, 4),
                                'bdt' => round($pBdt, 2),
                            ];
                        }
                    }
                }

                // Aggregate Extra Earn for this (code, month)
                $extraUsd = 0.0;
                $extraBdt = 0.0;
                if ($hasExtraTable) {
                    $extraStats = DB::table('my_id_extra_earnings')
                        ->where('my_id_code', $code)
                        ->where('earning_month', $month)
                        ->selectRaw('COALESCE(SUM(amount_usd), 0) as usd, COALESCE(SUM(amount_bdt), 0) as bdt')
                        ->first();
                    $extraUsd = round((float) ($extraStats->usd ?? 0), 4);
                    $extraBdt = round((float) ($extraStats->bdt ?? 0), 2);
                }

                if (!$hasExpandedCols && $existing && $offersCount === 0 && abs($extraUsd) < 0.0001) {
                    $syncedCycles++;
                    $processedMyIds[$code] = true;
                    continue;
                }

                $offersUsd = round($offersUsd, 4);
                $offersBdt = round($offersBdt, 2);
                $heldUsd = round($heldUsd, 4);
                $heldBdt = round($heldBdt, 2);
                $net60PendingUsd = round($net60PendingUsd, 4);
                $net60PendingBdt = round($net60PendingBdt, 2);

                $totalUsd = round(max(0, $offersUsd + $extraUsd), 4);
                $totalBdt = round(max(0, $offersBdt + $extraBdt), 2);

                $payableUsd = round(max(0, $totalUsd - $heldUsd), 4);
                $payableBdt = round(max(0, $totalBdt - $heldBdt), 2);

                $paidUsd = round((float) ($existing?->paid_usd ?? 0), 4);
                $paidBdt = round((float) ($existing?->paid_bdt ?? 0), 2);

                // Legacy completed rows before paid_usd column existed
                if ($existing && $existing->status === 'completed' && $paidUsd <= 0 && (float) $existing->total_usd > 0) {
                    $paidUsd = round((float) $existing->total_usd, 4);
                    $paidBdt = round((float) $existing->total_bdt, 2);
                }

                $dueUsd = round(max(0, $payableUsd - $paidUsd), 4);

                // Automatic status resolution
                if ($existing && $existing->status === 'rejected') {
                    $nextStatus = 'rejected';
                } elseif ($existing && $existing->status === 'completed' && $heldUsd <= 0.0001 && $dueUsd <= 0.0001) {
                    // Preserve settled completed history untouched
                    $syncedCycles++;
                    $processedMyIds[$code] = true;
                    continue;
                } elseif ($month >= $currentMonth) {
                    $nextStatus = 'running';
                } elseif ($existing && $existing->status === 'on_hold' && $now->gte($net30ReleaseDate)) {
                    // Preserve Admin manual row-level hold until explicitly released back to processing
                    $nextStatus = 'on_hold';
                } elseif ($paidUsd > 0.0001 && ($heldUsd > 0.0001 || $dueUsd > 0.0001)) {
                    $nextStatus = ($dueUsd > 0.0001 && $now->gte($net30ReleaseDate))
                        ? 'processing'
                        : 'partially_paid';
                } elseif ($now->lt($net30ReleaseDate)) {
                    $nextStatus = 'pending';
                } elseif ($dueUsd > 0.0001) {
                    $nextStatus = 'processing';
                } elseif ($heldUsd > 0.0001) {
                    $nextStatus = 'on_hold';
                } elseif ($paidUsd > 0.0001) {
                    $nextStatus = 'completed';
                } else {
                    $nextStatus = 'pending';
                }

                $payload = [
                    'total_offers' => $offersCount,
                    'total_usd' => round($totalUsd, 2),
                    'total_bdt' => round($totalBdt, 2),
                    'status' => $nextStatus,
                ];

                if ($hasExpandedCols) {
                    $payload['offers_usd'] = $offersUsd;
                    $payload['offers_bdt'] = $offersBdt;
                    $payload['extra_usd'] = $extraUsd;
                    $payload['extra_bdt'] = $extraBdt;
                    $payload['held_usd'] = $heldUsd;
                    $payload['held_bdt'] = $heldBdt;
                    $payload['net60_pending_usd'] = $net60PendingUsd;
                    $payload['net60_pending_bdt'] = $net60PendingBdt;
                    $payload['payable_usd'] = $payableUsd;
                    $payload['payable_bdt'] = $payableBdt;
                    $payload['paid_usd'] = $paidUsd;
                    $payload['paid_bdt'] = $paidBdt;
                    $payload['hold_breakdown'] = $holdBreakdown;
                    $payload['period_start'] = $periodStart->toDateString();
                    $payload['period_end'] = $periodEnd->toDateString();
                    $payload['net30_release_date'] = $net30ReleaseDate->toDateString();
                    $payload['net60_release_date'] = $net60ReleaseDate->toDateString();
                }

                // Auto-attach saved payment method onto unpaid rows if not already set
                if ($myIdRecord && !empty($myIdRecord->saved_payment_method)) {
                    if (!$existing || empty($existing->payment_method)) {
                        $payload['payment_method'] = $myIdRecord->saved_payment_method;
                        $payload['payment_details'] = $myIdRecord->saved_payment_details;
                    }
                }

                if ($existing) {
                    $existing->fill($payload);
                    $existing->save();
                } elseif ($hasExpandedCols) {
                    $createData = array_merge([
                        'my_id_code' => $code,
                        'payout_month' => $month,
                        'payment_method' => $myIdRecord?->saved_payment_method,
                        'payment_details' => $myIdRecord?->saved_payment_details,
                    ], $payload);

                    if (Schema::hasColumn('my_id_payouts', 'user_id')) {
                        $createData['user_id'] = null;
                    }

                    MyIdPayout::create($createData);
                }

                $syncedCycles++;
                $processedMyIds[$code] = true;
            }

            return [
                'synced_cycles' => $syncedCycles,
                'my_ids_processed' => count($processedMyIds),
                'as_of_utc' => $now->toIso8601String(),
            ];
        });
    }
}
