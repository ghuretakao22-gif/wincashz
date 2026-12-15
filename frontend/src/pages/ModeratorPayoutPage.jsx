import React, { useState, useEffect, useCallback } from 'react';
import {
  Wallet,
  Calendar,
  DollarSign,
  RefreshCw,
  AlertCircle,
  CheckCircle2,
  Clock,
  Hourglass,
  ShieldCheck,
  Smartphone,
  Building2,
  Coins,
  Lock,
  Pencil,
  Info,
  Sparkles,
} from 'lucide-react';
import { api } from '../services/api';
import ModeratorPaymentMethodModal from '../components/ModeratorPaymentMethodModal';

export default function ModeratorPayoutPage() {
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [successMsg, setSuccessMsg] = useState(null);
  const [payoutData, setPayoutData] = useState(null);
  const [showMethodModal, setShowMethodModal] = useState(false);
  const [expandedHoldId, setExpandedHoldId] = useState(null);

  const formatMonthLabel = (m) => {
    if (!m) return '';
    const [year, month] = m.split('-');
    if (!year || !month) return m;
    const date = new Date(parseInt(year, 10), parseInt(month, 10) - 1, 1);
    return date.toLocaleString('en-US', { month: 'long', year: 'numeric' });
  };

  const fetchPayoutDetails = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.getModeratorPayouts();
      if (res && res.status === 'success' && res.data) {
        setPayoutData(res.data);
      } else {
        setError(res?.message || 'Failed to load payout ledger.');
      }
    } catch (err) {
      setError(err?.message || 'Network error loading payout ledger.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchPayoutDetails();
  }, [fetchPayoutDetails]);

  const renderStatusBadge = (status) => {
    const s = String(status || '').toUpperCase();
    if (s === 'RUNNING') {
      return (
        <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-cyan-500/10 text-cyan-300 border border-cyan-500/30">
          <Sparkles className="w-3 h-3" />
          Running
        </span>
      );
    }
    if (s === 'PENDING' || s === 'WAITING') {
      return (
        <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-500/10 text-amber-300 border border-amber-500/30">
          <Hourglass className="w-3 h-3" />
          Pending (Net-30)
        </span>
      );
    }
    if (s === 'ON_HOLD') {
      return (
        <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-500/10 text-rose-300 border border-rose-500/30">
          <Lock className="w-3 h-3" />
          On Hold
        </span>
      );
    }
    if (s === 'PROCESSING' || s === 'ACCEPTED') {
      return (
        <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30">
          <Clock className="w-3 h-3" />
          Processing
        </span>
      );
    }
    if (s === 'PARTIALLY_PAID') {
      return (
        <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-indigo-500/15 text-indigo-300 border border-indigo-500/30">
          <CheckCircle2 className="w-3 h-3" />
          Partially Paid
        </span>
      );
    }
    if (s === 'COMPLETED' || s === 'PAID') {
      return (
        <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
          <ShieldCheck className="w-3 h-3" />
          Paid
        </span>
      );
    }
    return (
      <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-500/10 text-slate-400 border border-slate-500/30">
        {s}
      </span>
    );
  };

  const renderSavedMethodDetails = () => {
    const method = payoutData?.saved_payment_method;
    const d = payoutData?.saved_payment_details || {};
    if (!method) return null;

    if (method === 'bkash' || method === 'nagad') {
      return (
        <div className="flex items-center gap-2 text-xs text-slate-200">
          <Smartphone className="w-4 h-4 text-brand-400 shrink-0" />
          <span className="uppercase font-extrabold text-brand-300">{method}</span>
          <span className="text-slate-400">•</span>
          <span className="font-mono font-bold text-white">{d.mobile_number || '—'}</span>
        </div>
      );
    }
    if (method === 'bank') {
      return (
        <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-200">
          <Building2 className="w-4 h-4 text-cyan-400 shrink-0" />
          <span className="font-bold text-cyan-300">{d.bank_name || 'Bank'}</span>
          <span className="text-slate-400">•</span>
          <span className="font-mono font-bold text-white">{d.account_number || '—'}</span>
          {d.account_holder_name && <span className="text-slate-400">({d.account_holder_name})</span>}
        </div>
      );
    }
    return (
      <div className="flex flex-wrap items-center gap-2 text-xs text-slate-200">
        <Coins className="w-4 h-4 text-amber-400 shrink-0" />
        <span className="uppercase font-bold text-amber-300">Binance</span>
        <span className="font-mono font-bold text-white">
          {d.binance_id || d.wallet_address || '—'}
        </span>
      </div>
    );
  };

  const summary = payoutData?.summary || {
    running_usd: 0,
    running_bdt: 0,
    pending_net30_usd: 0,
    pending_net30_bdt: 0,
    held_usd: 0,
    held_bdt: 0,
    processing_usd: 0,
    processing_bdt: 0,
    paid_usd: 0,
    paid_bdt: 0,
  };

  const ledger = payoutData?.ledger || payoutData?.history || [];

  return (
    <div className="space-y-5 max-w-6xl mx-auto pb-12">
      {/* Top Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-[#0d121a] p-4 sm:p-5 rounded-2xl border border-white/5">
        <div>
          <h1 className="text-xl sm:text-2xl font-black text-white flex items-center gap-2.5 tracking-tight">
            <Wallet className="w-6 h-6 sm:w-7 sm:h-7 text-brand-400 shrink-0" />
            <span>Monthly Net-30/60 Payout Ledger</span>
          </h1>
          <p className="text-xs sm:text-sm text-slate-400 mt-1">
            Automated monthly cycles for My ID{' '}
            <span className="font-mono font-bold text-white px-2 py-0.5 rounded bg-white/5 border border-white/10">
              {payoutData?.my_id || '---'}
            </span>
            {payoutData?.friendly_name && (
              <span className="text-slate-300 ml-1.5">({payoutData.friendly_name})</span>
            )}
          </p>
        </div>

        <button
          onClick={fetchPayoutDetails}
          disabled={loading}
          className="min-h-[40px] self-start sm:self-auto flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 text-xs font-semibold transition-all active:scale-95"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin text-brand-400' : ''}`} />
          <span>Refresh Ledger</span>
        </button>
      </div>

      {/* Saved Payment Method Card */}
      <div className="bg-[#0d121a] border border-white/10 rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div className="space-y-1.5">
          <div className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
            Saved Payout Account (Auto-Settlement)
          </div>
          {payoutData?.has_payment_method ? (
            renderSavedMethodDetails()
          ) : (
            <div className="flex items-center gap-2 text-xs text-amber-300 font-semibold">
              <AlertCircle className="w-4 h-4 text-amber-400 shrink-0" />
              <span>No payout method saved yet. Add your bKash, Nagad, Bank, or Binance account to receive settlements.</span>
            </div>
          )}
        </div>

        <button
          type="button"
          onClick={() => setShowMethodModal(true)}
          className={`min-h-[42px] px-4 py-2 rounded-xl text-xs font-extrabold flex items-center justify-center gap-1.5 shrink-0 transition-all ${
            payoutData?.has_payment_method
              ? 'bg-white/5 hover:bg-white/10 text-white border border-white/10'
              : 'bg-gradient-to-r from-brand-400 to-cyan-400 text-slate-950 shadow-glow-emerald'
          }`}
        >
          <Pencil className="w-3.5 h-3.5" />
          <span>{payoutData?.has_payment_method ? 'Edit Payment Method' : 'Add Payment Method'}</span>
        </button>
      </div>

      {successMsg && (
        <div className="p-3.5 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-xs flex items-center gap-2.5">
          <CheckCircle2 className="w-4 h-4 text-emerald-400 shrink-0" />
          <span>{successMsg}</span>
        </div>
      )}

      {error && (
        <div className="p-3.5 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs flex items-center gap-2.5">
          <AlertCircle className="w-4 h-4 text-rose-400 shrink-0" />
          <span>{error}</span>
        </div>
      )}

      {/* 5 Summary KPI Cards */}
      <div className="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
        <div className="bg-[#0e141e] border border-cyan-500/20 p-3.5 sm:p-4 rounded-2xl">
          <div className="text-[11px] font-bold text-cyan-400 uppercase tracking-wider">Running Month</div>
          <div className="text-lg sm:text-xl font-black text-white mt-1.5 font-mono">
            ${Number(summary.running_usd || 0).toFixed(2)}
          </div>
          <div className="text-[11px] text-cyan-300/80 font-mono">
            ৳{Math.round(Number(summary.running_bdt || 0)).toLocaleString()}
          </div>
        </div>

        <div className="bg-[#0e141e] border border-amber-500/20 p-3.5 sm:p-4 rounded-2xl">
          <div className="text-[11px] font-bold text-amber-400 uppercase tracking-wider">Pending Net-30</div>
          <div className="text-lg sm:text-xl font-black text-white mt-1.5 font-mono">
            ${Number(summary.pending_net30_usd || 0).toFixed(2)}
          </div>
          <div className="text-[11px] text-amber-300/80 font-mono">
            ৳{Math.round(Number(summary.pending_net30_bdt || 0)).toLocaleString()}
          </div>
        </div>

        <div className="bg-[#0e141e] border border-rose-500/20 p-3.5 sm:p-4 rounded-2xl">
          <div className="text-[11px] font-bold text-rose-400 uppercase tracking-wider">On Hold / Net-60</div>
          <div className="text-lg sm:text-xl font-black text-white mt-1.5 font-mono">
            ${Number(summary.held_usd || 0).toFixed(2)}
          </div>
          <div className="text-[11px] text-rose-300/80 font-mono">
            ৳{Math.round(Number(summary.held_bdt || 0)).toLocaleString()}
          </div>
        </div>

        <div className="bg-[#0e141e] border border-purple-500/20 p-3.5 sm:p-4 rounded-2xl">
          <div className="text-[11px] font-bold text-purple-400 uppercase tracking-wider">Processing</div>
          <div className="text-lg sm:text-xl font-black text-white mt-1.5 font-mono">
            ${Number(summary.processing_usd || 0).toFixed(2)}
          </div>
          <div className="text-[11px] text-purple-300/80 font-mono">
            ৳{Math.round(Number(summary.processing_bdt || 0)).toLocaleString()}
          </div>
        </div>

        <div className="col-span-2 lg:col-span-1 bg-[#0e141e] border border-emerald-500/20 p-3.5 sm:p-4 rounded-2xl">
          <div className="text-[11px] font-bold text-emerald-400 uppercase tracking-wider">Total Paid</div>
          <div className="text-lg sm:text-xl font-black text-emerald-300 mt-1.5 font-mono">
            ${Number(summary.paid_usd || 0).toFixed(2)}
          </div>
          <div className="text-[11px] text-emerald-400/80 font-mono">
            ৳{Math.round(Number(summary.paid_bdt || 0)).toLocaleString()}
          </div>
        </div>
      </div>

      {/* Single-Line Monthly Net-30/60 Payment Ledger */}
      <div className="bg-[#0d121a] border border-white/10 rounded-2xl overflow-hidden shadow-xl">
        <div className="p-4 sm:p-5 border-b border-white/5 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
          <div>
            <h2 className="text-sm sm:text-base font-black text-white flex items-center gap-2">
              <Calendar className="w-4 h-4 text-brand-400" />
              <span>Monthly Net-30 / Net-60 Payment History</span>
            </h2>
            <p className="text-[11px] text-slate-400 mt-0.5">
              Every closed month matures automatically after 30 days (or 60 days for Net-60 offerwalls). No manual request needed.
            </p>
          </div>
        </div>

        <div className="w-full overflow-x-auto">
          <table className="w-full min-w-[780px] text-left border-collapse text-xs whitespace-nowrap">
            <thead>
              <tr className="border-b border-white/5 bg-white/[0.02] text-slate-400 uppercase text-[10px] font-bold tracking-wider">
                <th className="py-3 px-4">Month</th>
                <th className="py-3 px-4 text-right">Offers Earn</th>
                <th className="py-3 px-4 text-right">Extra Earn</th>
                <th className="py-3 px-4 text-right">On Hold (Wall/Net-60)</th>
                <th className="py-3 px-4 text-right">Payable (USD / BDT)</th>
                <th className="py-3 px-4">Release Date & Countdown</th>
                <th className="py-3 px-4 text-right">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-white/5 font-medium">
              {loading && ledger.length === 0 ? (
                <tr>
                  <td colSpan="7" className="py-10 text-center text-slate-500">
                    <RefreshCw className="w-5 h-5 animate-spin mx-auto mb-2 text-brand-400" />
                    Loading monthly cycles...
                  </td>
                </tr>
              ) : ledger.length === 0 ? (
                <tr>
                  <td colSpan="7" className="py-10 text-center text-slate-500">
                    No monthly cycles recorded yet.
                  </td>
                </tr>
              ) : (
                ledger.map((row) => {
                  const hasHold = Number(row.held_usd || 0) > 0;
                  const breakdown = Array.isArray(row.hold_breakdown) ? row.hold_breakdown : [];
                  const isExpanded = expandedHoldId === row.id;

                  return (
                    <React.Fragment key={row.id || row.payout_month}>
                      <tr className="hover:bg-white/[0.02] transition-colors">
                        <td className="py-3 px-4 font-bold text-white">
                          <div>{formatMonthLabel(row.payout_month)}</div>
                          <div className="text-[10px] text-slate-500 font-mono">{row.total_offers} offers</div>
                        </td>
                        <td className="py-3 px-4 text-right font-mono text-slate-200">
                          <div>${Number(row.offers_usd || 0).toFixed(2)}</div>
                          <div className="text-[10px] text-slate-500">৳{Math.round(Number(row.offers_bdt || 0)).toLocaleString()}</div>
                        </td>
                        <td className="py-3 px-4 text-right font-mono">
                          {Number(row.extra_usd || 0) !== 0 ? (
                            <>
                              <div className="text-emerald-300 font-bold">
                                {Number(row.extra_usd) > 0 ? '+' : ''}${Number(row.extra_usd).toFixed(2)}
                              </div>
                              <div className="text-[10px] text-emerald-500/80">
                                ৳{Math.round(Number(row.extra_bdt || 0)).toLocaleString()}
                              </div>
                            </>
                          ) : (
                            <span className="text-slate-600">$0.00</span>
                          )}
                        </td>
                        <td className="py-3 px-4 text-right font-mono">
                          {hasHold ? (
                            <button
                              type="button"
                              onClick={() => setExpandedHoldId(isExpanded ? null : row.id)}
                              className="inline-flex flex-col items-end text-rose-300 hover:text-rose-200 cursor-pointer"
                              title="Click to inspect held offerwalls"
                            >
                              <span className="inline-flex items-center gap-1 font-bold">
                                <Info className="w-3 h-3" />
                                ${Number(row.held_usd).toFixed(2)}
                              </span>
                              <span className="text-[10px] text-rose-400/80">
                                ৳{Math.round(Number(row.held_bdt || 0)).toLocaleString()}
                              </span>
                            </button>
                          ) : (
                            <span className="text-slate-600">$0.00</span>
                          )}
                        </td>
                        <td className="py-3 px-4 text-right font-mono">
                          <div className="font-extrabold text-brand-300">
                            ${Number(row.payable_usd || 0).toFixed(2)}
                          </div>
                          <div className="text-[10px] text-cyan-300">
                            ৳{Math.round(Number(row.payable_bdt || 0)).toLocaleString()}
                          </div>
                          {Number(row.paid_usd || 0) > 0 && row.status !== 'completed' && (
                            <div className="text-[10px] text-emerald-400">
                              Paid: ${Number(row.paid_usd).toFixed(2)}
                            </div>
                          )}
                        </td>
                        <td className="py-3 px-4 text-slate-300">
                          <div className="font-mono text-xs">{row.net30_release_date || '—'}</div>
                          {row.status === 'running' ? (
                            <div className="text-[10px] text-cyan-400">Accumulating</div>
                          ) : row.status === 'completed' ? (
                            <div className="text-[10px] text-emerald-400">Settled {row.paid_date ? `(${row.paid_date})` : ''}</div>
                          ) : row.days_remaining > 0 ? (
                            <div className="text-[10px] text-amber-400">{row.days_remaining} day(s) left</div>
                          ) : (
                            <div className="text-[10px] text-emerald-400">Net-30 Matured</div>
                          )}
                        </td>
                        <td className="py-3 px-4 text-right">
                          {renderStatusBadge(row.status)}
                        </td>
                      </tr>

                      {isExpanded && breakdown.length > 0 && (
                        <tr className="bg-rose-500/[0.04]">
                          <td colSpan="7" className="px-4 py-3 whitespace-normal">
                            <div className="text-[11px] font-bold text-rose-300 mb-1.5">
                              Held / Net-60 Breakdown for {formatMonthLabel(row.payout_month)}:
                            </div>
                            <div className="flex flex-wrap gap-2">
                              {breakdown.map((b, bIdx) => (
                                <div
                                  key={bIdx}
                                  className="px-2.5 py-1.5 rounded-xl bg-black/40 border border-rose-500/20 text-[11px] text-slate-200 flex items-center gap-2"
                                >
                                  <span className="font-bold text-white">{b.provider}</span>
                                  <span className="px-1.5 py-0.5 rounded bg-rose-500/20 text-rose-300 text-[9px] font-bold uppercase">
                                    {b.type === 'net60' ? 'Net-60' : 'Manual Hold'}
                                  </span>
                                  <span className="font-mono text-rose-200">
                                    ${Number(b.usd || 0).toFixed(2)} (৳{Math.round(Number(b.bdt || 0)).toLocaleString()})
                                  </span>
                                  {b.release_date && (
                                    <span className="text-slate-400">• Unlocks {b.release_date}</span>
                                  )}
                                  {b.reason && (
                                    <span className="text-slate-400">• {b.reason}</span>
                                  )}
                                </div>
                              ))}
                            </div>
                          </td>
                        </tr>
                      )}
                    </React.Fragment>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>

      <ModeratorPaymentMethodModal
        isOpen={showMethodModal}
        initialMethod={payoutData?.saved_payment_method}
        initialDetails={payoutData?.saved_payment_details}
        onClose={() => setShowMethodModal(false)}
        onSaved={() => {
          setSuccessMsg('Payout method saved successfully.');
          setTimeout(() => setSuccessMsg(null), 4000);
          fetchPayoutDetails();
        }}
      />
    </div>
  );
}
