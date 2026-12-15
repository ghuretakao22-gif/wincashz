<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MyId;
use App\Models\MyIdPayoutRule;
use App\Models\MyIdProviderPayoutSetting;
use App\Models\User;
use App\Services\MyIdEarningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ModeratorDashboardController extends Controller
{
    /**
     * Get Moderator Dashboard data:
     * - Top cards: My ID, Friendly Name, Linked Users, Completed Offers, Total USD Earn, Total BDT Earn
     * - Period filter: 'today', 'this_month', 'all' OR month string 'YYYY-MM'
     * - Offer Summary Table: aggregated by (offer_name, provider) for this My ID
     * - Grouped Earning Table: detailed breakdown
     * - Leaderboard: Top 5 My IDs by Total BDT + own rank
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('api') ?? $request->user();
        $myIdCode = trim((string) ($user?->my_id ?? ''));

        $currentMonth = Carbon::now('UTC')->format('Y-m');
        $todayDate = Carbon::now('UTC')->format('Y-m-d');

        // Available months from snapshot earnings, extra earnings, and payout cycles
        $rawMonths = [];
        if (Schema::hasTable('my_id_earnings')) {
            $rawMonths = DB::table('my_id_earnings')
                ->selectRaw("DISTINCT SUBSTR(COALESCE(completed_at, created_at), 1, 7) as month_val")
                ->whereNotNull(DB::raw("COALESCE(completed_at, created_at)"))
                ->orderByDesc('month_val')
                ->pluck('month_val')
                ->filter(fn ($m) => !empty($m) && preg_match('/^\d{4}-\d{2}$/', (string) $m))
                ->values()
                ->all();
        }
        if (Schema::hasTable('my_id_extra_earnings')) {
            $extraMonths = DB::table('my_id_extra_earnings')
                ->where('my_id_code', $myIdCode)
                ->distinct()
                ->pluck('earning_month')
                ->filter(fn ($m) => !empty($m) && preg_match('/^\d{4}-\d{2}$/', (string) $m))
                ->values()
                ->all();
            $rawMonths = array_merge($rawMonths, $extraMonths);
        }
        if (Schema::hasTable('my_id_payouts')) {
            $payoutMonths = DB::table('my_id_payouts')
                ->where('my_id_code', $myIdCode)
                ->distinct()
                ->pluck('payout_month')
                ->filter(fn ($m) => !empty($m) && preg_match('/^\d{4}-\d{2}$/', (string) $m))
                ->values()
                ->all();
            $rawMonths = array_merge($rawMonths, $payoutMonths);
        }

        $allMonths = array_values(array_unique(array_merge([$currentMonth], $rawMonths)));
        rsort($allMonths);

        $requestedPeriod = strtolower(trim((string) $request->input('period', '')));
        $requestedMonth = trim((string) $request->input('month', ''));

        // Determine active filter mode: 'today', 'this_month', 'all', or custom 'YYYY-MM'
        $activePeriod = 'this_month';
        $selectedMonth = $currentMonth;

        if ($requestedPeriod === 'today' || $requestedMonth === 'today') {
            $activePeriod = 'today';
            $selectedMonth = 'today';
        } elseif ($requestedPeriod === 'all' || $requestedMonth === 'all') {
            $activePeriod = 'all';
            $selectedMonth = 'all';
        } elseif ($requestedMonth !== '' && in_array($requestedMonth, $allMonths, true)) {
            $activePeriod = ($requestedMonth === $currentMonth) ? 'this_month' : 'custom';
            $selectedMonth = $requestedMonth;
        }

        // If user has no My ID or my_id_earnings table does not exist
        if ($myIdCode === '' || !Schema::hasTable('my_id_earnings')) {
            return response()->json([
                'status' => 'success',
                'data' => [
                    'my_id' => $myIdCode !== '' ? $myIdCode : null,
                    'friendly_name' => null,
                    'has_my_id' => $myIdCode !== '',
                    'total_linked_users' => 0,
                    'active_period' => $activePeriod,
                    'selected_month' => $selectedMonth,
                    'months' => $allMonths,
                    'summary' => [
                        'my_id' => $myIdCode !== '' ? $myIdCode : null,
                        'friendly_name' => null,
                        'total_linked_users' => 0,
                        'total_completed_offers' => 0,
                        'total_usd_earn' => 0.0,
                        'total_bdt_earn' => 0.0,
                        'today_completed_offers' => 0,
                        'today_usd_earn' => 0.0,
                        'today_bdt_earn' => 0.0,
                        'chargebacks_count' => 0,
                        'chargebacks_amount' => 0.0,
                    ],
                    'offer_summary' => [],
                    'items' => [],
                    'top_workers' => [],
                    'my_rank' => [
                        'rank' => 1,
                        'total_teams' => 1,
                        'my_id_code' => $myIdCode !== '' ? $myIdCode : null,
                        'monthly_usd' => 0.0,
                        'monthly_bdt' => 0.0,
                    ],
                    'leaderboard' => [
                        'top_workers' => [],
                        'top_5' => [],
                        'my_rank' => [
                            'rank' => 1,
                            'total_teams' => 1,
                            'my_id_code' => $myIdCode !== '' ? $myIdCode : null,
                            'monthly_usd' => 0.0,
                            'monthly_bdt' => 0.0,
                        ],
                        'own_rank' => [
                            'rank' => 1,
                            'total_teams' => 1,
                            'my_id_code' => $myIdCode !== '' ? $myIdCode : null,
                            'monthly_usd' => 0.0,
                            'monthly_bdt' => 0.0,
                        ],
                    ],
                ],
            ]);
        }

        // Fetch My ID record details
        $myIdRecord = MyId::query()->where('my_id_code', $myIdCode)->first();
        $friendlyName = $myIdRecord?->friendly_name;

        // Total linked users assigned to this My ID
        $totalLinkedUsers = User::query()->where('my_id', $myIdCode)->count();

        // Query earnings strictly isolated to this My ID with period filter
        $earningsQuery = DB::table('my_id_earnings')->where('my_id_code', $myIdCode);

        if ($activePeriod === 'today') {
            $earningsQuery->where(function ($q) use ($todayDate) {
                $q->where('completed_at', 'like', $todayDate . '%')
                  ->orWhere(function ($q2) use ($todayDate) {
                      $q2->whereNull('completed_at')->where('created_at', 'like', $todayDate . '%');
                  });
            });
        } elseif ($activePeriod === 'all') {
            // No date limit
        } else {
            // Filter by selectedMonth (e.g. current month or specific historical month)
            $targetMonth = ($selectedMonth !== '' && $selectedMonth !== 'all') ? $selectedMonth : $currentMonth;
            $earningsQuery->where(function ($q) use ($targetMonth) {
                $q->where('completed_at', 'like', $targetMonth . '%')
                  ->orWhere(function ($q2) use ($targetMonth) {
                      $q2->whereNull('completed_at')->where('created_at', 'like', $targetMonth . '%');
                  });
            });
        }

        // 1. Offer Summary Table: Exactly 8 columns per specification
        // Columns: 1. Provider, 2. Offer Name, 3. Coin, 4. Today Offers, 5. Total Offers, 6. Offer Price (USD), 7. Net USD, 8. Net BDT
        $offerSummarySub = (clone $earningsQuery)
            ->selectRaw("
                COALESCE(NULLIF(TRIM(provider), ''), 'Unknown Provider') as norm_provider,
                COALESCE(NULLIF(TRIM(offer_name), ''), NULLIF(TRIM(offer_id), ''), 'Standard Offer') as norm_offer_name,
                COALESCE(coin_amount, 0) as norm_coin_amount,
                COALESCE(payout_usd, 0) as norm_payout_usd,
                COALESCE(payout_bdt, 0) as norm_payout_bdt,
                CASE WHEN COALESCE(completed_at, created_at) LIKE ? THEN 1 ELSE 0 END as is_today
            ", [$todayDate . '%']);

        $providerSettings = Schema::hasTable('my_id_provider_payout_settings')
            ? MyIdProviderPayoutSetting::query()->get()->keyBy('provider_key')
            : collect();

        $offerSummary = DB::query()
            ->fromSub($offerSummarySub, 'off_sub')
            ->selectRaw("
                norm_provider as provider,
                norm_offer_name as offer_name,
                norm_coin_amount as coin,
                SUM(is_today) as today_offers,
                COUNT(*) as total_offers,
                norm_payout_usd as offer_price,
                COALESCE(SUM(norm_payout_usd), 0) as net_usd,
                COALESCE(SUM(norm_payout_bdt), 0) as net_bdt
            ")
            ->groupBy('norm_provider', 'norm_offer_name', 'norm_coin_amount', 'norm_payout_usd')
            ->orderByDesc('total_offers')
            ->orderByDesc('net_usd')
            ->get()
            ->map(function ($row) use ($providerSettings) {
                $pKey = strtolower(trim((string) $row->provider));
                $pSetting = $providerSettings->get($pKey);

                return [
                    'is_extra_earn' => false,
                    'provider' => (string) $row->provider,
                    'offer_name' => (string) $row->offer_name,
                    'coin' => round((float) $row->coin, 2),
                    'today_offers' => (int) $row->today_offers,
                    'total_offers' => (int) $row->total_offers,
                    'offer_price' => round((float) $row->offer_price, 4),
                    'net_usd' => round((float) $row->net_usd, 2),
                    'net_bdt' => round((float) $row->net_bdt, 2),
                    'payout_term_days' => (int) ($pSetting?->payout_term_days ?? 30),
                    'is_held' => (bool) ($pSetting?->is_held ?? false),
                    'hold_reason' => $pSetting?->hold_reason,
                    // Backward-compat keys
                    'total_completed' => (int) $row->total_offers,
                    'earnings_usd' => round((float) $row->net_usd, 2),
                    'earnings_bdt' => round((float) $row->net_bdt, 2),
                ];
            })
            ->values()
            ->all();

        // Inject Extra Earn row for the selected month / all-time period
        $extraEarnUsd = 0.0;
        $extraEarnBdt = 0.0;
        if ($activePeriod !== 'today' && Schema::hasTable('my_id_extra_earnings')) {
            $extraQuery = DB::table('my_id_extra_earnings')->where('my_id_code', $myIdCode);
            if ($activePeriod !== 'all') {
                $targetMonth = ($selectedMonth !== '' && $selectedMonth !== 'all') ? $selectedMonth : $currentMonth;
                $extraQuery->where('earning_month', $targetMonth);
            }
            $extraRows = $extraQuery->get(['amount_usd', 'amount_bdt', 'note']);
            if ($extraRows->isNotEmpty()) {
                $extraEarnUsd = round((float) $extraRows->sum('amount_usd'), 4);
                $extraEarnBdt = round((float) $extraRows->sum('amount_bdt'), 2);
                $notesList = $extraRows->pluck('note')->filter(fn ($n) => trim((string) $n) !== '')->unique()->values()->all();
                $noteLabel = !empty($notesList) ? implode('; ', array_slice($notesList, 0, 2)) : 'Admin Extra Adjustment';

                if (abs($extraEarnUsd) >= 0.0001 || abs($extraEarnBdt) >= 0.01) {
                    $offerSummary[] = [
                        'is_extra_earn' => true,
                        'provider' => 'Extra Earn',
                        'offer_name' => $noteLabel,
                        'coin' => 0,
                        'today_offers' => 0,
                        'total_offers' => $extraRows->count(),
                        'offer_price' => round($extraEarnUsd, 4),
                        'net_usd' => round($extraEarnUsd, 2),
                        'net_bdt' => round($extraEarnBdt, 2),
                        'payout_term_days' => 30,
                        'is_held' => false,
                        'hold_reason' => null,
                        'total_completed' => $extraRows->count(),
                        'earnings_usd' => round($extraEarnUsd, 2),
                        'earnings_bdt' => round($extraEarnBdt, 2),
                    ];
                }
            }
        }

        // 2. Detailed grouped items
        $records = $earningsQuery->get([
            'id',
            'provider',
            'offer_id',
            'offer_name',
            'coin_amount',
            'payout_usd',
            'usd_bdt_rate',
            'payout_bdt',
            'completed_at',
            'created_at',
        ]);

        $grouped = [];
        $totalCompletedOffers = 0;
        $totalUsdEarn = 0.0;
        $totalBdtEarn = 0.0;

        foreach ($records as $r) {
            $provider = trim((string) ($r->provider ?? 'Unknown Provider'));
            if ($provider === '') {
                $provider = 'Unknown Provider';
            }

            $offer = trim((string) (!empty($r->offer_name) ? $r->offer_name : (!empty($r->offer_id) ? $r->offer_id : 'Standard Offer')));
            if ($offer === '') {
                $offer = 'Standard Offer';
            }

            $coinAmount = (float) ($r->coin_amount ?? 0);
            $rateUsd = (float) ($r->payout_usd ?? 0);
            $payoutBdt = (float) ($r->payout_bdt ?? 0);

            $groupKey = $provider . '___' . $offer . '___' . number_format($coinAmount, 4, '.', '') . '___' . number_format($rateUsd, 4, '.', '');

            if (!isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'provider' => $provider,
                    'offer' => $offer,
                    'coins' => $coinAmount,
                    'quantity' => 0,
                    'rate_usd' => $rateUsd,
                    'total_usd' => 0.0,
                    'total_bdt' => 0.0,
                ];
            }

            $grouped[$groupKey]['quantity'] += 1;
            $grouped[$groupKey]['total_usd'] += $rateUsd;
            $grouped[$groupKey]['total_bdt'] += $payoutBdt;

            $totalCompletedOffers += 1;
            $totalUsdEarn += $rateUsd;
            $totalBdtEarn += $payoutBdt;
        }

        $items = array_values($grouped);
        usort($items, function ($a, $b) {
            $cmpProvider = strcasecmp($a['provider'], $b['provider']);
            if ($cmpProvider !== 0) {
                return $cmpProvider;
            }
            $cmpOffer = strcasecmp($a['offer'], $b['offer']);
            if ($cmpOffer !== 0) {
                return $cmpOffer;
            }
            return $a['coins'] <=> $b['coins'];
        });

        $sl = 1;
        foreach ($items as &$item) {
            $item['sl'] = $sl++;
            $item['coins'] = round($item['coins'], 2);
            $item['rate_usd'] = round($item['rate_usd'], 2);
            $item['rate_bdt'] = $item['quantity'] > 0 ? round($item['total_bdt'] / $item['quantity'], 2) : 0.0;
            $item['total_usd'] = round($item['total_usd'], 2);
            $item['total_bdt'] = round($item['total_bdt'], 2);
        }
        unset($item);

        // 3. Top 5 Workers strictly scoped to this moderator's My ID for CURRENT MONTH (UTC)
        $workersSub = DB::table('my_id_earnings')
            ->leftJoin('users', 'users.id', '=', 'my_id_earnings.user_id')
            ->where('my_id_earnings.my_id_code', $myIdCode)
            ->where(function ($q) use ($currentMonth) {
                $q->where('my_id_earnings.completed_at', 'like', $currentMonth . '%')
                  ->orWhere(function ($q2) use ($currentMonth) {
                      $q2->whereNull('my_id_earnings.completed_at')->where('my_id_earnings.created_at', 'like', $currentMonth . '%');
                  });
            })
            ->selectRaw("
                COALESCE(my_id_earnings.user_id, 0) as w_user_id,
                COALESCE(NULLIF(TRIM(users.username), ''), 'Worker') as w_username,
                COALESCE(my_id_earnings.payout_usd, 0) as w_usd,
                COALESCE(my_id_earnings.payout_bdt, 0) as w_bdt
            ");

        $topWorkers = DB::query()
            ->fromSub($workersSub, 'w_sub')
            ->selectRaw("
                w_user_id as user_id,
                w_username as username,
                COUNT(*) as completed_offers,
                COALESCE(SUM(w_usd), 0) as total_usd,
                COALESCE(SUM(w_bdt), 0) as total_bdt
            ")
            ->groupBy('w_user_id', 'w_username')
            ->orderByDesc('completed_offers')
            ->orderByDesc('total_usd')
            ->limit(5)
            ->get()
            ->map(function ($row, $index) {
                return [
                    'rank' => $index + 1,
                    'user_id' => (int) $row->user_id,
                    'username' => (string) $row->username,
                    'completed_offers' => (int) $row->completed_offers,
                    'payout_usd' => round((float) $row->total_usd, 2),
                    'payout_bdt' => round((float) $row->total_bdt, 2),
                ];
            })
            ->values()
            ->all();

        // 4. "Monthly Team Leaderboard (UTC)" & "My Rank"
        // Include ALL My IDs (including #1000, #1001). For #1000/#1001, score using MyIdPayoutRule
        // (matching regular team rules) rather than raw upstream provider revenue.
        $allTeamsSub = DB::table('my_id_earnings')
            ->where(function ($q) use ($currentMonth) {
                $q->where('completed_at', 'like', $currentMonth . '%')
                  ->orWhere(function ($q2) use ($currentMonth) {
                      $q2->whereNull('completed_at')->where('created_at', 'like', $currentMonth . '%');
                  });
            })
            ->whereNotNull('my_id_code')
            ->where('my_id_code', '!=', '')
            ->selectRaw("
                TRIM(my_id_code) as t_code,
                COALESCE(payout_usd, 0) as t_usd,
                COALESCE(payout_bdt, 0) as t_bdt
            ");

        $rankedTeams = DB::query()
            ->fromSub($allTeamsSub, 't_sub')
            ->selectRaw("
                t_code as my_id_code,
                COALESCE(SUM(t_usd), 0) as total_usd,
                COALESCE(SUM(t_bdt), 0) as total_bdt,
                COUNT(*) as completed_offers
            ")
            ->groupBy('t_code')
            ->orderByDesc('total_usd')
            ->orderByDesc('completed_offers')
            ->get();

        // Compute rule-based leaderboard totals for #1000 and #1001 without exposing raw revenue
        $ruleBasedAdminTeamStats = $this->buildRuleBasedLeaderboardStatsForRawAdminIds($currentMonth);

        $teamFriendlyNames = [];
        $activeMyIdsCount = 0;
        if (Schema::hasTable('my_ids')) {
            $teamFriendlyNames = DB::table('my_ids')
                ->whereNotNull('my_id_code')
                ->pluck('friendly_name', 'my_id_code')
                ->all();
            $activeMyIdsCount = DB::table('my_ids')
                ->where('is_active', true)
                ->count();
        }

        $computedTeamsByCode = [];
        foreach ($rankedTeams as $team) {
            $code = (string) $team->my_id_code;
            $friendly = $teamFriendlyNames[$code] ?? null;
            $teamName = !empty($friendly) ? $friendly : $code;

            if (MyIdEarningService::isRawRevenueMyId($code)) {
                $ruleStat = $ruleBasedAdminTeamStats[$code] ?? ['offers' => 0, 'usd' => 0.0, 'bdt' => 0.0];
                $offers = (int) $ruleStat['offers'];
                $usd = (float) $ruleStat['usd'];
                $bdt = (float) $ruleStat['bdt'];
            } else {
                $offers = (int) $team->completed_offers;
                $usd = (float) $team->total_usd;
                $bdt = (float) $team->total_bdt;
            }

            $computedTeamsByCode[$code] = [
                'my_id_code' => $code,
                'team_name' => $teamName,
                'total_offers' => $offers,
                'total_usd' => $usd,
                'total_bdt' => $bdt,
            ];
        }

        // Also include #1000/#1001 if they had completed_tasks this month without my_id_earnings rows yet
        foreach ($ruleBasedAdminTeamStats as $adminCode => $ruleStat) {
            if (!isset($computedTeamsByCode[$adminCode]) && $ruleStat['offers'] > 0) {
                $friendly = $teamFriendlyNames[$adminCode] ?? null;
                $computedTeamsByCode[$adminCode] = [
                    'my_id_code' => $adminCode,
                    'team_name' => !empty($friendly) ? $friendly : $adminCode,
                    'total_offers' => (int) $ruleStat['offers'],
                    'total_usd' => (float) $ruleStat['usd'],
                    'total_bdt' => (float) $ruleStat['bdt'],
                ];
            }
        }

        $sortedTeams = array_values($computedTeamsByCode);
        usort($sortedTeams, function (array $a, array $b): int {
            $usdCmp = $b['total_usd'] <=> $a['total_usd'];
            if ($usdCmp !== 0) {
                return $usdCmp;
            }
            $offersCmp = $b['total_offers'] <=> $a['total_offers'];
            if ($offersCmp !== 0) {
                return $offersCmp;
            }
            return strcmp($a['my_id_code'], $b['my_id_code']);
        });

        $allRankedTeams = [];
        $rankCounter = 1;
        $foundMyRank = false;
        $myMonthlyOffers = 0;
        $myMonthlyUsd = 0.0;
        $myMonthlyBdt = 0.0;
        $myRankPosition = null;

        foreach ($sortedTeams as $team) {
            $code = (string) $team['my_id_code'];
            $isOwn = ($code === $myIdCode);
            $offers = (int) $team['total_offers'];
            $usd = (float) $team['total_usd'];
            $bdt = (float) $team['total_bdt'];

            if ($isOwn) {
                $foundMyRank = true;
                $myRankPosition = $rankCounter;
                $myMonthlyOffers = $offers;
                $myMonthlyUsd = $usd;
                $myMonthlyBdt = $bdt;
            }

            $allRankedTeams[] = [
                'rank' => $rankCounter,
                'my_id_code' => $code,
                'team_name' => $team['team_name'],
                'total_offers' => $offers,
                'total_income_usd' => round($usd, 2),
                'total_income_bdt' => round($bdt, 2),
                'is_own_team' => $isOwn,
            ];

            $rankCounter++;
        }

        $totalTeamsCount = max($activeMyIdsCount, count($allRankedTeams), 1);

        if (!$foundMyRank) {
            $myRankPosition = min($totalTeamsCount, count($allRankedTeams) + 1);
        }

        // Show Top 10 teams only per specification
        $teamLeaderboard = array_slice($allRankedTeams, 0, 10);

        $isInTop10 = ($myRankPosition !== null && $myRankPosition <= 10 && $myRankPosition <= count($allRankedTeams));

        $myRankData = [
            'rank' => $myRankPosition,
            'total_teams' => $totalTeamsCount,
            'my_id_code' => $myIdCode,
            'team_name' => !empty($friendlyName) ? $friendlyName : $myIdCode,
            'total_offers' => $myMonthlyOffers,
            'total_income_usd' => round($myMonthlyUsd, 2),
            'total_income_bdt' => round($myMonthlyBdt, 2),
            'monthly_usd' => round($myMonthlyUsd, 2),
            'monthly_bdt' => round($myMonthlyBdt, 2),
            'is_in_top_10' => $isInTop10,
            'is_own_team' => true,
        ];

        // Today stats for this My ID (always computed for today UTC)
        $todayStats = DB::table('my_id_earnings')
            ->where('my_id_code', $myIdCode)
            ->where(function ($q) use ($todayDate) {
                $q->where('completed_at', 'like', $todayDate . '%')
                  ->orWhere(function ($q2) use ($todayDate) {
                      $q2->whereNull('completed_at')->where('created_at', 'like', $todayDate . '%');
                  });
            })
            ->selectRaw('COUNT(*) as completed_cnt, COALESCE(SUM(payout_usd), 0) as usd_sum, COALESCE(SUM(payout_bdt), 0) as bdt_sum')
            ->first();

        $todayCompletedOffers = (int) ($todayStats->completed_cnt ?? 0);
        $todayUsdEarn = (float) ($todayStats->usd_sum ?? 0);
        $todayBdtEarn = (float) ($todayStats->bdt_sum ?? 0);

        // Chargebacks for users linked to this My ID
        $chargebacksCount = 0;
        $chargebacksAmount = 0.0;
        if (Schema::hasTable('chargebacks')) {
            $linkedUserIds = User::query()->where('my_id', $myIdCode)->pluck('id');
            if ($linkedUserIds->isNotEmpty()) {
                $cbQuery = DB::table('chargebacks')->whereIn('user_id', $linkedUserIds);
                if ($activePeriod === 'today') {
                    $cbQuery->where('created_at', 'like', $todayDate . '%');
                } elseif ($activePeriod !== 'all') {
                    $targetMonth = ($selectedMonth !== '' && $selectedMonth !== 'all') ? $selectedMonth : $currentMonth;
                    $cbQuery->where('created_at', 'like', $targetMonth . '%');
                }
                $chargebacksCount = (int) (clone $cbQuery)->count();
                $chargebacksAmount = (float) (clone $cbQuery)->sum('currency_reward');
            }
        }

        $totalUsdEarn += $extraEarnUsd;
        $totalBdtEarn += $extraEarnBdt;

        $hasPaymentMethod = !empty($myIdRecord?->saved_payment_method);

        return response()->json([
            'status' => 'success',
            'data' => [
                'my_id' => $myIdCode,
                'friendly_name' => $friendlyName,
                'has_my_id' => true,
                'has_payment_method' => $hasPaymentMethod,
                'saved_payment_method' => $myIdRecord?->saved_payment_method,
                'saved_payment_details' => $myIdRecord?->saved_payment_details,
                'total_linked_users' => $totalLinkedUsers,
                'active_period' => $activePeriod,
                'selected_month' => $selectedMonth,
                'months' => $allMonths,
                'summary' => [
                    'my_id' => $myIdCode,
                    'friendly_name' => $friendlyName,
                    'total_linked_users' => $totalLinkedUsers,
                    'total_completed_offers' => $totalCompletedOffers,
                    'total_usd_earn' => round($totalUsdEarn, 2),
                    'total_bdt_earn' => round($totalBdtEarn, 2),
                    'extra_earn_usd' => round($extraEarnUsd, 2),
                    'extra_earn_bdt' => round($extraEarnBdt, 2),
                    'today_completed_offers' => $todayCompletedOffers,
                    'today_usd_earn' => round($todayUsdEarn, 2),
                    'today_bdt_earn' => round($todayBdtEarn, 2),
                    'chargebacks_count' => $chargebacksCount,
                    'chargebacks_amount' => round($chargebacksAmount, 2),
                ],
                'team_leaderboard' => $teamLeaderboard,
                'offer_summary' => $offerSummary,
                'items' => $items,
                'top_workers' => $topWorkers,
                'my_rank' => $myRankData,
                'leaderboard' => [
                    'team_leaderboard' => $teamLeaderboard,
                    'teams' => $teamLeaderboard,
                    'top_10' => $teamLeaderboard,
                    'top_workers' => $topWorkers,
                    'top_5' => $topWorkers,
                    'my_rank' => $myRankData,
                    'own_rank' => $myRankData,
                ],
            ],
        ]);
    }

    /**
     * Calculate monthly leaderboard totals for #1000 and #1001 strictly using
     * MyIdPayoutRule resolution (never raw upstream provider revenue).
     *
     * @return array<string, array{offers: int, usd: float, bdt: float}>
     */
    private function buildRuleBasedLeaderboardStatsForRawAdminIds(string $currentMonth): array
    {
        $stats = [];
        $hasRulesTable = Schema::hasTable('my_id_payout_rules');
        $hasCompletedTasks = Schema::hasTable('completed_tasks');
        $globalRate = MyIdEarningService::getUsdBdtRate();

        $rawEarnings = DB::table('my_id_earnings')
            ->where(function ($q) use ($currentMonth) {
                $q->where('completed_at', 'like', $currentMonth . '%')
                  ->orWhere(function ($q2) use ($currentMonth) {
                      $q2->whereNull('completed_at')->where('created_at', 'like', $currentMonth . '%');
                  });
            })
            ->whereNotNull('my_id_code')
            ->where('my_id_code', '!=', '')
            ->whereRaw("REPLACE(TRIM(my_id_code), '#', '') IN ('1000', '1001')")
            ->get(['my_id_code', 'completed_task_id', 'provider', 'offer_id', 'coin_amount']);

        $taskIds = $rawEarnings->pluck('completed_task_id')->filter()->unique()->values()->all();
        $linkedTasks = ($hasCompletedTasks && $taskIds !== [])
            ? DB::table('completed_tasks')->whereIn('id', $taskIds)->get()->keyBy('id')
            : collect();

        $seenTaskIds = [];

        foreach ($rawEarnings as $row) {
            $code = trim((string) $row->my_id_code);
            $task = $row->completed_task_id ? $linkedTasks->get($row->completed_task_id) : null;
            if ($row->completed_task_id) {
                $seenTaskIds[(int) $row->completed_task_id] = true;
            }

            $provider = (string) ($task->offer_wall_name ?? $row->provider ?? '');
            $offerId = $task->offer_id ?? $row->offer_id;
            $coins = (float) ($task->currency_reward ?? $row->coin_amount ?? 0);

            $usd = 0.0;
            $bdt = 0.0;
            if ($hasRulesTable) {
                $resolved = MyIdPayoutRule::resolvePayout($provider, $offerId !== null ? (string) $offerId : null, $coins);
                if (!empty($resolved['matched'])) {
                    $usd = round(max(0.0, (float) ($resolved['payout_usd'] ?? 0)), 4);
                    $rate = (float) ($resolved['usd_bdt_rate'] ?? $globalRate);
                    $bdt = round($usd * ($rate > 0 ? $rate : $globalRate), 2);
                }
            }

            $stats[$code] ??= ['offers' => 0, 'usd' => 0.0, 'bdt' => 0.0];
            $stats[$code]['offers'] += 1;
            $stats[$code]['usd'] += $usd;
            $stats[$code]['bdt'] += $bdt;
        }

        // Also account for any current-month completed_tasks of #1000/#1001 not yet present in my_id_earnings
        if ($hasCompletedTasks && Schema::hasColumn('users', 'my_id')) {
            $unlinkedTasks = DB::table('completed_tasks')
                ->join('users', 'users.id', '=', 'completed_tasks.user_id')
                ->leftJoin('my_id_earnings', 'completed_tasks.id', '=', 'my_id_earnings.completed_task_id')
                ->whereNull('my_id_earnings.id')
                ->whereRaw("REPLACE(TRIM(COALESCE(users.my_id, '')), '#', '') IN ('1000', '1001')")
                ->where('completed_tasks.created_at', 'like', $currentMonth . '%')
                ->get([
                    'completed_tasks.id as task_id',
                    'completed_tasks.offer_wall_name',
                    'completed_tasks.offer_id',
                    'completed_tasks.currency_reward',
                    'users.my_id as user_my_id',
                ]);

            foreach ($unlinkedTasks as $task) {
                if (isset($seenTaskIds[(int) $task->task_id])) {
                    continue;
                }
                $code = trim((string) $task->user_my_id);
                $usd = 0.0;
                $bdt = 0.0;
                if ($hasRulesTable) {
                    $resolved = MyIdPayoutRule::resolvePayout(
                        (string) ($task->offer_wall_name ?? ''),
                        $task->offer_id !== null ? (string) $task->offer_id : null,
                        (float) ($task->currency_reward ?? 0)
                    );
                    if (!empty($resolved['matched'])) {
                        $usd = round(max(0.0, (float) ($resolved['payout_usd'] ?? 0)), 4);
                        $rate = (float) ($resolved['usd_bdt_rate'] ?? $globalRate);
                        $bdt = round($usd * ($rate > 0 ? $rate : $globalRate), 2);
                    }
                }

                $stats[$code] ??= ['offers' => 0, 'usd' => 0.0, 'bdt' => 0.0];
                $stats[$code]['offers'] += 1;
                $stats[$code]['usd'] += $usd;
                $stats[$code]['bdt'] += $bdt;
            }
        }

        return $stats;
    }
}
