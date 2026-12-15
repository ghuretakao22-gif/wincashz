import React, { useState, useEffect, useCallback, useMemo } from 'react';
import { useSearchParams } from 'react-router-dom';
import {
  CreditCard,
  Search,
  Calendar,
  RefreshCw,
  AlertCircle,
  CheckCircle2,
  Clock,
  Hourglass,
  DollarSign,
  ShieldCheck,
  X,
  ChevronLeft,
  ChevronRight,
  Building2,
  Smartphone,
  Coins,
  Plus,
  Pencil,
  Trash2,
  Lock,
  Sparkles,
  RotateCcw,
  Sliders,
  Info,
} from 'lucide-react';
import { api } from '../services/api';

export default function AdminMyIdPaymentsPage() {
  const [searchParams] = useSearchParams();
  const initialTab = searchParams.get('tab') || 'settlement';
  const initialMyId = searchParams.get('my_id') || '';

  const [activeTab, setActiveTab] = useState(
    ['settlement', 'extra', 'providers'].includes(initialTab) ? initialTab : 'settlement'
  );

  // Shared notifications
  const [successMsg, setSuccessMsg] = useState(null);
  const [error, setError] = useState(null);

  // ==================== TAB 1: SETTLEMENT DESK ====================
  const [loading, setLoading] = useState(true);
  const [summary, setSummary] = useState({
    total_requests: 0,
    waiting: 0,
    processing: 0,
    completed: 0,
    total_offers_usd: 0,
    total_extra_usd: 0,
    total_held_usd: 0,
    total_payable_usd: 0,
    total_payable_bdt: 0,
    total_paid_usd: 0,
    total_paid_bdt: 0,
  });
  const [requests, setRequests] = useState([]);
  const [months, setMonths] = useState([]);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('all');
  const [monthFilter, setMonthFilter] = useState('all');
  const [currentPage, setCurrentPage] = useState(1);
  const [pagination, setPagination] = useState({
    current_page: 1,
    last_page: 1,
    per_page: 25,
    total: 0,
  });
  const [expandedHoldId, setExpandedHoldId] = useState(null);

  // Mark Paid Modal
  const [settlingRow, setSettlingRow] = useState(null);
  const [paymentRef, setPaymentRef] = useState('');
  const [adminNotes, setAdminNotes] = useState('');
  const [settlingSaving, setSettlingSaving] = useState(false);

  // ==================== TAB 2: EXTRA EARN ====================
  const [myIds, setMyIds] = useState([]);
  const [extraList, setExtraList] = useState([]);
  const [extraLoading, setExtraLoading] = useState(false);
  const [extraFilterMyId, setExtraFilterMyId] = useState(initialMyId || 'all');
  const [extraFilterMonth, setExtraFilterMonth] = useState('all');

  const currentUtcMonth = new Date().toISOString().slice(0, 7);
  const [extraFormMyId, setExtraFormMyId] = useState(initialMyId || '');
  const [extraFormMonth, setExtraFormMonth] = useState(currentUtcMonth);
  const [extraFormUsd, setExtraFormUsd] = useState('');
  const [extraFormRate, setExtraFormRate] = useState('122.00');
  const [extraFormBdt, setExtraFormBdt] = useState('');
  const [extraFormNote, setExtraFormNote] = useState('');
  const [extraEditingId, setExtraEditingId] = useState(null);
  const [extraSubmitting, setExtraSubmitting] = useState(false);

  // ==================== TAB 3: PROVIDER TERMS & HOLDS ====================
  const [providers, setProviders] = useState([]);
  const [providersLoading, setProvidersLoading] = useState(false);
  const [savingProviderKey, setSavingProviderKey] = useState(null);
  const [holdReasonsDraft, setHoldReasonsDraft] = useState({});

  const showToast = (msgText) => {
    setSuccessMsg(msgText);
    setTimeout(() => setSuccessMsg(null), 5000);
  };

  const formatMonthLabel = (m) => {
    if (!m || m === 'all') return 'All Months';
    const [year, month] = m.split('-');
    if (!year || !month) return m;
    const date = new Date(Date.UTC(parseInt(year, 10), parseInt(month, 10) - 1, 1));
    return date.toLocaleString('en-US', { month: 'long', year: 'numeric', timeZone: 'UTC' });
  };

  // Clickable scrollable month options: next 2 months + current month + last 12 months + any DB months
  const monthOptions = useMemo(() => {
    const set = new Set();
    const now = new Date();
    const baseYear = now.getUTCFullYear();
    const baseMonth = now.getUTCMonth(); // 0-indexed

    for (let offset = 2; offset >= -12; offset--) {
      const d = new Date(Date.UTC(baseYear, baseMonth + offset, 1));
      const ym = `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
      set.add(ym);
    }

    (months || []).forEach((m) => {
      if (m && /^\d{4}-\d{2}$/.test(m)) set.add(m);
    });
    (extraList || []).forEach((e) => {
      if (e?.earning_month && /^\d{4}-\d{2}$/.test(e.earning_month)) set.add(e.earning_month);
    });

    return Array.from(set).sort((a, b) => b.localeCompare(a));
  }, [months, extraList]);

  // Fetch Settlement Desk
  const fetchPayouts = useCallback(async (page = 1) => {
    setLoading(true);
    setError(null);
    try {
      const params = { page, per_page: 25 };
      if (search.trim()) params.search = search.trim();
      if (statusFilter !== 'all') params.status = statusFilter;
      if (monthFilter !== 'all') params.month = monthFilter;

      const res = await api.getAdminMyIdPayouts(params);
      if (res && res.success) {
        setRequests(res.data || []);
        if (res.summary) setSummary(res.summary);
        setMonths(res.months || []);
        if (res.pagination) {
          setPagination(res.pagination);
          setCurrentPage(res.pagination.current_page);
        }
      } else {
        setError(res?.message || 'Failed to fetch monthly payout cycles.');
      }
    } catch (err) {
      setError(err?.message || 'Network error fetching payout cycles.');
    } finally {
      setLoading(false);
    }
  }, [search, statusFilter, monthFilter]);

  // Fetch My IDs & Global Rate for Extra Earn
  const fetchMyIdsAndRate = useCallback(async () => {
    try {
      const [myIdRes, settingsRes] = await Promise.all([
        api.getAdminMyIds({}),
        api.getAdminMyIdSettings().catch(() => null),
      ]);
      const list = myIdRes?.data || [];
      setMyIds(Array.isArray(list) ? list : []);
      if (settingsRes?.data?.my_id_usd_bdt_rate) {
        setExtraFormRate(String(settingsRes.data.my_id_usd_bdt_rate));
      }
      if (!extraFormMyId && list.length > 0 && !initialMyId) {
        setExtraFormMyId(list[0].my_id_code);
      }
    } catch (err) {
      console.error('Failed to load My IDs:', err);
    }
  }, [extraFormMyId, initialMyId]);

  const fetchExtraEarnings = useCallback(async () => {
    setExtraLoading(true);
    try {
      const params = {};
      if (extraFilterMyId && extraFilterMyId !== 'all') params.my_id_code = extraFilterMyId;
      if (extraFilterMonth && extraFilterMonth !== 'all') params.earning_month = extraFilterMonth;
      const res = await api.getAdminExtraEarnings(params);
      setExtraList(res?.data || []);
    } catch (err) {
      setError(err?.message || 'Failed to load Extra Earn entries.');
    } finally {
      setExtraLoading(false);
    }
  }, [extraFilterMyId, extraFilterMonth]);

  const fetchProviders = useCallback(async () => {
    setProvidersLoading(true);
    try {
      const res = await api.getAdminProviderPayoutSettings();
      const rows = res?.data || [];
      setProviders(rows);
      const reasons = {};
      rows.forEach((p) => {
        reasons[p.provider_key] = p.hold_reason || '';
      });
      setHoldReasonsDraft(reasons);
    } catch (err) {
      setError(err?.message || 'Failed to load provider payout settings.');
    } finally {
      setProvidersLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchPayouts(1);
  }, [fetchPayouts]);

  useEffect(() => {
    fetchMyIdsAndRate();
  }, [fetchMyIdsAndRate]);

  useEffect(() => {
    if (activeTab === 'extra') {
      fetchExtraEarnings();
    } else if (activeTab === 'providers') {
      fetchProviders();
    }
  }, [activeTab, fetchExtraEarnings, fetchProviders]);

  // Linked USD / BDT handlers
  const handleUsdInput = (val) => {
    setExtraFormUsd(val);
    const num = parseFloat(val);
    const rate = parseFloat(extraFormRate) || 122;
    if (!isNaN(num)) {
      setExtraFormBdt((num * rate).toFixed(2));
    } else {
      setExtraFormBdt('');
    }
  };

  const handleBdtInput = (val) => {
    setExtraFormBdt(val);
    const num = parseFloat(val);
    const rate = parseFloat(extraFormRate) || 122;
    if (!isNaN(num) && rate > 0) {
      setExtraFormUsd((num / rate).toFixed(4));
    } else {
      setExtraFormUsd('');
    }
  };

  const handleRateInput = (val) => {
    setExtraFormRate(val);
    const usd = parseFloat(extraFormUsd);
    const rate = parseFloat(val);
    if (!isNaN(usd) && !isNaN(rate) && rate > 0) {
      setExtraFormBdt((usd * rate).toFixed(2));
    }
  };

  const handleExtraSubmit = async (e) => {
    e.preventDefault();
    setError(null);
    if (!extraFormMyId) {
      setError('Please select a My ID.');
      return;
    }
    if (!extraFormMonth || !/^\d{4}-\d{2}$/.test(extraFormMonth)) {
      setError('Target month must be in YYYY-MM format.');
      return;
    }
    if (extraFormUsd === '' || isNaN(Number(extraFormUsd))) {
      setError('Please enter a valid Extra Earn USD amount.');
      return;
    }

    setExtraSubmitting(true);
    try {
      const payload = {
        my_id_code: extraFormMyId,
        earning_month: extraFormMonth,
        amount_usd: Number(extraFormUsd),
        usd_bdt_rate: Number(extraFormRate) || 122,
        note: extraFormNote.trim() || null,
      };

      if (extraEditingId) {
        await api.updateAdminExtraEarning(extraEditingId, payload);
        showToast(`Extra Earn #${extraEditingId} updated — ${extraFormMonth} payout & Offer Summary synced immediately.`);
      } else {
        await api.createAdminExtraEarning(payload);
        showToast(`Extra Earn added for ${extraFormMyId} (${extraFormMonth}) — payout ledger & Offer Summary updated.`);
      }

      setExtraEditingId(null);
      setExtraFormUsd('');
      setExtraFormBdt('');
      setExtraFormNote('');
      await Promise.all([fetchExtraEarnings(), fetchPayouts(currentPage)]);
    } catch (err) {
      setError(err?.message || 'Failed to save Extra Earn entry.');
    } finally {
      setExtraSubmitting(false);
    }
  };

  const handleEditExtra = (row) => {
    setExtraEditingId(row.id);
    setExtraFormMyId(row.my_id_code);
    setExtraFormMonth(row.earning_month);
    setExtraFormRate(String(row.usd_bdt_rate || '122.00'));
    setExtraFormUsd(String(row.amount_usd));
    setExtraFormBdt(String(row.amount_bdt));
    setExtraFormNote(row.note || '');
  };

  const handleDeleteExtra = async (row) => {
    if (!window.confirm(`Delete Extra Earn of $${Number(row.amount_usd).toFixed(2)} for ${row.my_id_code} (${row.earning_month})?`)) {
      return;
    }
    try {
      await api.deleteAdminExtraEarning(row.id);
      showToast(`Extra Earn deleted — ${row.my_id_code} (${row.earning_month}) totals recalculated.`);
      await Promise.all([fetchExtraEarnings(), fetchPayouts(currentPage)]);
    } catch (err) {
      setError(err?.message || 'Failed to delete Extra Earn entry.');
    }
  };

  // Mark Paid
  const handleMarkPaidSubmit = async (e) => {
    e.preventDefault();
    if (!settlingRow) return;
    setSettlingSaving(true);
    try {
      const res = await api.markAdminMyIdPayoutPaid(settlingRow.id, {
        payment_reference: paymentRef.trim() || null,
        admin_notes: adminNotes.trim() || null,
      });
      showToast(res?.message || `Payout for ${settlingRow.my_id_code} marked as Paid.`);
      setSettlingRow(null);
      setPaymentRef('');
      setAdminNotes('');
      fetchPayouts(currentPage);
    } catch (err) {
      setError(err?.message || 'Failed to mark payout as paid.');
    } finally {
      setSettlingSaving(false);
    }
  };

  const handleRevertUnpaid = async (row) => {
    if (!window.confirm(`Revert ${row.my_id_code} (${row.payout_month}) back to unpaid?`)) return;
    try {
      const res = await api.revertAdminMyIdPayoutUnpaid(row.id);
      showToast(res?.message || 'Reverted payout status.');
      fetchPayouts(currentPage);
    } catch (err) {
      setError(err?.message || 'Failed to revert payout.');
    }
  };

  // Provider Term / Hold Update
  const handleUpdateProvider = async (prov, updates) => {
    setSavingProviderKey(prov.provider_key);
    try {
      const res = await api.updateAdminProviderPayoutSetting(prov.provider_key, {
        ...updates,
        hold_reason: holdReasonsDraft[prov.provider_key] ?? prov.hold_reason ?? '',
      });
      showToast(res?.message || `Updated ${prov.provider_name} settings across all My IDs.`);
      await Promise.all([fetchProviders(), fetchPayouts(currentPage)]);
    } catch (err) {
      setError(err?.message || 'Failed to update provider payout settings.');
    } finally {
      setSavingProviderKey(null);
    }
  };

  const renderStatusBadge = (status) => {
    const s = String(status || '').toUpperCase();
    if (s === 'RUNNING') {
      return (
        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">
          <Sparkles className="w-3 h-3" /> Running
        </span>
      );
    }
    if (s === 'PENDING' || s === 'WAITING') {
      return (
        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">
          <Hourglass className="w-3 h-3" /> Pending (Net-30)
        </span>
      );
    }
    if (s === 'ON_HOLD') {
      return (
        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-500/15 text-rose-300 border border-rose-500/30">
          <Lock className="w-3 h-3" /> On Hold
        </span>
      );
    }
    if (s === 'PROCESSING' || s === 'ACCEPTED') {
      return (
        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30">
          <Clock className="w-3 h-3" /> Processing
        </span>
      );
    }
    if (s === 'PARTIALLY_PAID') {
      return (
        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-500/15 text-indigo-300 border border-indigo-500/30">
          <CheckCircle2 className="w-3 h-3" /> Partially Paid
        </span>
      );
    }
    if (s === 'COMPLETED' || s === 'PAID') {
      return (
        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
          <ShieldCheck className="w-3 h-3" /> Paid
        </span>
      );
    }
    return (
      <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-500/15 text-slate-400 border border-slate-500/30">
        {s}
      </span>
    );
  };

  const renderSavedMethod = (row) => {
    const m = row.saved_payment_method;
    const d = row.saved_payment_details || {};
    if (!m) {
      return <span className="text-[11px] text-amber-400/80 font-semibold">Not Saved</span>;
    }
    if (m === 'bkash' || m === 'nagad') {
      return (
        <div className="text-[11px]">
          <span className="uppercase font-extrabold text-brand-300">{m}:</span>{' '}
          <span className="font-mono text-white">{d.mobile_number || '—'}</span>
        </div>
      );
    }
    if (m === 'bank') {
      return (
        <div className="text-[11px]">
          <span className="font-bold text-cyan-300">{d.bank_name || 'Bank'}:</span>{' '}
          <span className="font-mono text-white">{d.account_number || '—'}</span>
        </div>
      );
    }
    return (
      <div className="text-[11px]">
        <span className="font-bold text-amber-300">Binance:</span>{' '}
        <span className="font-mono text-white">{d.binance_id || d.wallet_address || '—'}</span>
      </div>
    );
  };

  return (
    <div className="space-y-5 max-w-7xl mx-auto pb-12">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-[#0d121a] p-4 sm:p-5 rounded-2xl border border-white/5">
        <div>
          <h1 className="text-xl sm:text-2xl font-black text-white flex items-center gap-2.5 tracking-tight">
            <CreditCard className="w-6 h-6 sm:w-7 sm:h-7 text-brand-400 shrink-0" />
            <span>My ID Net-30/60 Payments & Extra Earn</span>
          </h1>
          <p className="text-xs sm:text-sm text-slate-400 mt-1">
            Automated monthly settlement desk, month-specific Extra Earn adjustments, and Offerwall Net-30/Net-60 & Hold controls.
          </p>
        </div>

        <button
          type="button"
          onClick={() => {
            fetchPayouts(currentPage);
            if (activeTab === 'extra') fetchExtraEarnings();
            if (activeTab === 'providers') fetchProviders();
          }}
          className="min-h-[40px] self-start sm:self-auto flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10 text-xs font-semibold"
        >
          <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin text-brand-400' : ''}`} />
          <span>Sync & Refresh</span>
        </button>
      </div>

      {/* Navigation Tabs (Scrollable on Mobile) */}
      <div className="flex items-center justify-start gap-2 overflow-x-auto no-scrollbar pb-1">
        {[
          { id: 'settlement', label: 'Monthly Settlement Desk', icon: CreditCard },
          { id: 'extra', label: 'Extra Earn Adjustments', icon: Sparkles },
          { id: 'providers', label: 'Offerwall Terms (Net-30/60 & Hold)', icon: Sliders },
        ].map((t) => {
          const Icon = t.icon;
          const active = activeTab === t.id;
          return (
            <button
              key={t.id}
              type="button"
              onClick={() => setActiveTab(t.id)}
              className={`shrink-0 min-h-[44px] flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition-all whitespace-nowrap ${
                active
                  ? 'bg-gradient-to-r from-brand-400 to-cyan-400 text-slate-950 shadow-glow-emerald'
                  : 'bg-[#0d121a] text-slate-300 hover:text-white border border-white/10'
              }`}
            >
              <Icon className="w-4 h-4" />
              <span>{t.label}</span>
            </button>
          );
        })}
      </div>

      {/* Feedback Banners */}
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
          <button onClick={() => setError(null)} className="ml-auto text-rose-400 hover:text-white">
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {/* ==================== TAB 1: MONTHLY SETTLEMENT DESK ==================== */}
      {activeTab === 'settlement' && (
        <div className="space-y-4">
          {/* KPI Summary */}
          <div className="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
            <div className="bg-[#0e141e] border border-white/10 p-3.5 sm:p-4 rounded-2xl">
              <div className="text-[11px] font-bold text-slate-400 uppercase">Offers Earn</div>
              <div className="text-lg sm:text-xl font-black text-white mt-1 font-mono">
                ${Number(summary.total_offers_usd || 0).toFixed(2)}
              </div>
            </div>
            <div className="bg-[#0e141e] border border-emerald-500/20 p-3.5 sm:p-4 rounded-2xl">
              <div className="text-[11px] font-bold text-emerald-400 uppercase">Extra Earn</div>
              <div className="text-lg sm:text-xl font-black text-emerald-300 mt-1 font-mono">
                ${Number(summary.total_extra_usd || 0).toFixed(2)}
              </div>
            </div>
            <div className="bg-[#0e141e] border border-rose-500/20 p-3.5 sm:p-4 rounded-2xl">
              <div className="text-[11px] font-bold text-rose-400 uppercase">On Hold / Net-60</div>
              <div className="text-lg sm:text-xl font-black text-rose-300 mt-1 font-mono">
                ${Number(summary.total_held_usd || 0).toFixed(2)}
              </div>
            </div>
            <div className="bg-[#0e141e] border border-purple-500/20 p-3.5 sm:p-4 rounded-2xl">
              <div className="text-[11px] font-bold text-purple-400 uppercase">Payable Due</div>
              <div className="text-lg sm:text-xl font-black text-purple-300 mt-1 font-mono">
                ${Number(summary.total_payable_usd || 0).toFixed(2)}
              </div>
              <div className="text-[10px] text-purple-400/80 font-mono">
                ৳{Math.round(Number(summary.total_payable_bdt || 0)).toLocaleString()}
              </div>
            </div>
            <div className="col-span-2 lg:col-span-1 bg-[#0e141e] border border-brand-500/25 p-3.5 sm:p-4 rounded-2xl">
              <div className="text-[11px] font-bold text-brand-400 uppercase">Total Paid</div>
              <div className="text-lg sm:text-xl font-black text-brand-300 mt-1 font-mono">
                ${Number(summary.total_paid_usd || 0).toFixed(2)}
              </div>
              <div className="text-[10px] text-brand-400/80 font-mono">
                ৳{Math.round(Number(summary.total_paid_bdt || 0)).toLocaleString()}
              </div>
            </div>
          </div>

          {/* Filter Bar */}
          <div className="flex flex-col sm:flex-row gap-2.5 bg-[#0d121a] p-3.5 rounded-2xl border border-white/10">
            <div className="relative flex-1">
              <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search My ID or Friendly Name..."
                className="w-full min-h-[42px] pl-10 pr-4 py-2 rounded-xl glass-input text-xs"
              />
            </div>

            <select
              value={monthFilter}
              onChange={(e) => setMonthFilter(e.target.value)}
              className="w-full sm:w-44 min-h-[42px] px-3 py-2 rounded-xl glass-input text-xs"
            >
              <option value="all">All Months</option>
              {months.map((m) => (
                <option key={m} value={m} className="bg-[#0e141e]">
                  {formatMonthLabel(m)} ({m})
                </option>
              ))}
            </select>

            <select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="w-full sm:w-44 min-h-[42px] px-3 py-2 rounded-xl glass-input text-xs"
            >
              <option value="all">All Statuses</option>
              <option value="processing">Processing (Ready)</option>
              <option value="pending">Pending (Net-30)</option>
              <option value="running">Running</option>
              <option value="on_hold">On Hold</option>
              <option value="partially_paid">Partially Paid</option>
              <option value="completed">Paid</option>
            </select>
          </div>

          {/* Settlement Table */}
          <div className="bg-[#0d121a] border border-white/10 rounded-2xl overflow-hidden shadow-xl">
            <div className="w-full overflow-x-auto">
              <table className="w-full min-w-[960px] text-left border-collapse text-xs whitespace-nowrap">
                <thead>
                  <tr className="border-b border-white/5 bg-white/[0.02] text-slate-400 uppercase text-[10px] font-bold tracking-wider">
                    <th className="py-3 px-4">My ID</th>
                    <th className="py-3 px-4">Month</th>
                    <th className="py-3 px-4 text-right">Offers</th>
                    <th className="py-3 px-4 text-right">Extra Earn</th>
                    <th className="py-3 px-4 text-right">On Hold</th>
                    <th className="py-3 px-4 text-right">Payable / Paid</th>
                    <th className="py-3 px-4">Saved Payment Method</th>
                    <th className="py-3 px-4">Release Date</th>
                    <th className="py-3 px-4">Status</th>
                    <th className="py-3 px-4 text-right">Action</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-white/5">
                  {loading && requests.length === 0 ? (
                    <tr>
                      <td colSpan="10" className="py-10 text-center text-slate-500">
                        <RefreshCw className="w-5 h-5 animate-spin mx-auto mb-2 text-brand-400" />
                        Loading monthly cycles...
                      </td>
                    </tr>
                  ) : requests.length === 0 ? (
                    <tr>
                      <td colSpan="10" className="py-10 text-center text-slate-500">
                        No monthly payout cycles match your filter.
                      </td>
                    </tr>
                  ) : (
                    requests.map((row) => {
                      const hasHold = Number(row.held_usd || 0) > 0;
                      const breakdown = Array.isArray(row.hold_breakdown) ? row.hold_breakdown : [];
                      const isExpanded = expandedHoldId === row.id;
                      const canMarkPaid = row.status !== 'completed' && Number(row.due_usd || 0) > 0;

                      return (
                        <React.Fragment key={row.id}>
                          <tr className="hover:bg-white/[0.02] transition-colors">
                            <td className="py-3 px-4">
                              <div className="flex items-center gap-1.5 flex-wrap">
                                <span className="font-mono font-bold text-white">{row.my_id_code}</span>
                                {row.is_raw_revenue && (
                                  <span className="px-1.5 py-0.5 rounded bg-amber-500/15 border border-amber-500/30 text-amber-300 text-[9px] font-extrabold uppercase tracking-wider">
                                    Raw Revenue
                                  </span>
                                )}
                              </div>
                              {row.friendly_name && (
                                <div className="text-[11px] text-brand-400">{row.friendly_name}</div>
                              )}
                            </td>
                            <td className="py-3 px-4 font-semibold text-slate-200">
                              <div>{row.payout_month}</div>
                              <div className="text-[10px] text-slate-500">{row.total_offers} offers</div>
                            </td>
                            <td className="py-3 px-4 text-right font-mono text-slate-200">
                              <div>${Number(row.offers_usd || 0).toFixed(2)}</div>
                              <div className="text-[10px] text-slate-500">৳{Math.round(Number(row.offers_bdt || 0)).toLocaleString()}</div>
                            </td>
                            <td className="py-3 px-4 text-right font-mono">
                              {Number(row.extra_usd || 0) !== 0 ? (
                                <span className="text-emerald-300 font-bold">
                                  ${Number(row.extra_usd).toFixed(2)}
                                </span>
                              ) : (
                                <span className="text-slate-600">$0.00</span>
                              )}
                            </td>
                            <td className="py-3 px-4 text-right font-mono">
                              {hasHold ? (
                                <button
                                  type="button"
                                  onClick={() => setExpandedHoldId(isExpanded ? null : row.id)}
                                  className="inline-flex items-center gap-1 text-rose-300 hover:text-rose-200 font-bold"
                                  title="Inspect hold breakdown"
                                >
                                  <Info className="w-3 h-3" />
                                  <span>${Number(row.held_usd).toFixed(2)}</span>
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
                              {Number(row.paid_usd || 0) > 0 && (
                                <div className="text-[10px] text-emerald-400">
                                  Paid: ${Number(row.paid_usd).toFixed(2)}
                                </div>
                              )}
                            </td>
                            <td className="py-3 px-4">{renderSavedMethod(row)}</td>
                            <td className="py-3 px-4 font-mono text-slate-300">
                              {row.net30_release_date || '—'}
                            </td>
                            <td className="py-3 px-4">{renderStatusBadge(row.status)}</td>
                            <td className="py-3 px-4 text-right">
                              <div className="inline-flex items-center gap-1.5">
                                {canMarkPaid && (
                                  <button
                                    type="button"
                                    onClick={() => {
                                      setSettlingRow(row);
                                      setPaymentRef(row.payment_reference || '');
                                      setAdminNotes(row.admin_notes || '');
                                    }}
                                    className="min-h-[36px] px-3 py-1.5 rounded-lg bg-gradient-to-r from-brand-400 to-cyan-400 text-slate-950 font-extrabold text-[11px] hover:brightness-110"
                                  >
                                    Mark Paid
                                  </button>
                                )}
                                {(row.status === 'completed' || row.status === 'partially_paid') && (
                                  <button
                                    type="button"
                                    onClick={() => handleRevertUnpaid(row)}
                                    className="min-h-[36px] px-2.5 py-1.5 rounded-lg bg-white/5 hover:bg-rose-500/20 text-slate-300 hover:text-rose-300 border border-white/10 text-[11px] font-semibold inline-flex items-center gap-1"
                                    title="Revert to unpaid"
                                  >
                                    <RotateCcw className="w-3 h-3" />
                                    <span>Revert</span>
                                  </button>
                                )}
                              </div>
                            </td>
                          </tr>

                          {isExpanded && breakdown.length > 0 && (
                            <tr className="bg-rose-500/[0.04]">
                              <td colSpan="10" className="px-4 py-3 whitespace-normal">
                                <div className="flex flex-wrap gap-2">
                                  {breakdown.map((b, bIdx) => (
                                    <span
                                      key={bIdx}
                                      className="px-2.5 py-1 rounded-lg bg-black/40 border border-rose-500/20 text-[11px] text-slate-200"
                                    >
                                      <strong>{b.provider}</strong> ({b.type === 'net60' ? 'Net-60' : 'Manual Hold'}): ${Number(b.usd || 0).toFixed(2)} {b.release_date ? `• Unlocks ${b.release_date}` : ''} {b.reason ? `• ${b.reason}` : ''}
                                    </span>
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

            {pagination.last_page > 1 && (
              <div className="p-3.5 border-t border-white/5 flex items-center justify-between text-xs text-slate-400">
                <span>
                  Page {pagination.current_page} of {pagination.last_page} ({pagination.total} cycles)
                </span>
                <div className="flex items-center gap-1.5">
                  <button
                    onClick={() => fetchPayouts(Math.max(1, currentPage - 1))}
                    disabled={currentPage <= 1}
                    className="p-1.5 rounded-lg bg-white/5 disabled:opacity-30"
                  >
                    <ChevronLeft className="w-4 h-4" />
                  </button>
                  <button
                    onClick={() => fetchPayouts(Math.min(pagination.last_page, currentPage + 1))}
                    disabled={currentPage >= pagination.last_page}
                    className="p-1.5 rounded-lg bg-white/5 disabled:opacity-30"
                  >
                    <ChevronRight className="w-4 h-4" />
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      )}

      {/* ==================== TAB 2: EXTRA EARN ADJUSTMENTS ==================== */}
      {activeTab === 'extra' && (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-5">
          {/* Add / Edit Form */}
          <div className="lg:col-span-5 bg-[#0d121a] border border-white/10 rounded-2xl p-4 sm:p-5 space-y-4 h-fit">
            <h2 className="text-base font-extrabold text-white flex items-center gap-2">
              <Sparkles className="w-4 h-4 text-emerald-400" />
              <span>{extraEditingId ? `Edit Extra Earn #${extraEditingId}` : 'Add Month-Specific Extra Earn'}</span>
            </h2>

            <form onSubmit={handleExtraSubmit} className="space-y-3.5">
              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">Select My ID *</label>
                <select
                  value={extraFormMyId}
                  onChange={(e) => setExtraFormMyId(e.target.value)}
                  disabled={!!extraEditingId}
                  className="w-full min-h-[44px] px-3 py-2 rounded-xl glass-input text-xs font-mono"
                >
                  <option value="">-- Choose My ID --</option>
                  {myIds.map((m) => (
                    <option key={m.id} value={m.my_id_code} className="bg-[#0e141e]">
                      {m.my_id_code} {m.friendly_name ? `(${m.friendly_name})` : ''}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">Target Month (YYYY-MM) *</label>
                <select
                  value={extraFormMonth}
                  onChange={(e) => setExtraFormMonth(e.target.value)}
                  className="w-full min-h-[44px] px-3 py-2 rounded-xl glass-input text-xs font-mono cursor-pointer"
                  required
                >
                  {monthOptions.map((m) => (
                    <option key={m} value={m} className="bg-[#0e141e] text-slate-100">
                      {formatMonthLabel(m)} ({m})
                    </option>
                  ))}
                </select>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div>
                  <label className="block text-xs font-semibold text-slate-300 mb-1">Amount (USD) *</label>
                  <input
                    type="number"
                    step="0.0001"
                    value={extraFormUsd}
                    onChange={(e) => handleUsdInput(e.target.value)}
                    placeholder="e.g. 5.00"
                    className="w-full min-h-[44px] px-3 py-2 rounded-xl glass-input text-xs font-mono"
                    required
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-300 mb-1">FX Rate</label>
                  <input
                    type="number"
                    step="0.01"
                    min="0.01"
                    value={extraFormRate}
                    onChange={(e) => handleRateInput(e.target.value)}
                    className="w-full min-h-[44px] px-3 py-2 rounded-xl glass-input text-xs font-mono"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-300 mb-1">Amount (BDT)</label>
                  <input
                    type="number"
                    step="0.01"
                    value={extraFormBdt}
                    onChange={(e) => handleBdtInput(e.target.value)}
                    placeholder="Auto"
                    className="w-full min-h-[44px] px-3 py-2 rounded-xl glass-input text-xs font-mono"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">Note / Reason (Optional)</label>
                <input
                  type="text"
                  value={extraFormNote}
                  onChange={(e) => setExtraFormNote(e.target.value)}
                  placeholder="e.g. August missed leads credit"
                  maxLength={500}
                  className="w-full min-h-[44px] px-3 py-2 rounded-xl glass-input text-xs"
                />
              </div>

              <div className="flex items-center gap-2 pt-1">
                <button
                  type="submit"
                  disabled={extraSubmitting}
                  className="flex-1 min-h-[44px] px-4 py-2 rounded-xl bg-gradient-to-r from-brand-400 to-cyan-400 text-slate-950 font-extrabold text-xs flex items-center justify-center gap-1.5 shadow-glow-emerald disabled:opacity-50"
                >
                  <Plus className="w-4 h-4" />
                  <span>{extraSubmitting ? 'Saving & Syncing...' : extraEditingId ? 'Update & Sync Month' : 'Add Extra Earn & Sync'}</span>
                </button>
                {extraEditingId && (
                  <button
                    type="button"
                    onClick={() => {
                      setExtraEditingId(null);
                      setExtraFormUsd('');
                      setExtraFormBdt('');
                      setExtraFormNote('');
                    }}
                    className="min-h-[44px] px-3 py-2 rounded-xl bg-white/5 text-xs font-semibold text-slate-300"
                  >
                    Cancel
                  </button>
                )}
              </div>
            </form>
          </div>

          {/* Extra Earn History Table */}
          <div className="lg:col-span-7 bg-[#0d121a] border border-white/10 rounded-2xl overflow-hidden shadow-xl">
            <div className="p-4 border-b border-white/5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
              <h3 className="text-sm font-bold text-white">Extra Earn History</h3>
              <div className="flex flex-col sm:flex-row gap-2">
                <select
                  value={extraFilterMyId}
                  onChange={(e) => setExtraFilterMyId(e.target.value)}
                  className="min-h-[38px] px-3 py-1.5 rounded-xl glass-input text-xs"
                >
                  <option value="all">All My IDs</option>
                  {myIds.map((m) => (
                    <option key={m.id} value={m.my_id_code} className="bg-[#0e141e]">
                      {m.my_id_code} {m.friendly_name ? `(${m.friendly_name})` : ''}
                    </option>
                  ))}
                </select>
                <select
                  value={extraFilterMonth}
                  onChange={(e) => setExtraFilterMonth(e.target.value)}
                  className="min-h-[38px] px-3 py-1.5 rounded-xl glass-input text-xs font-mono cursor-pointer"
                >
                  <option value="all" className="bg-[#0e141e]">All Months</option>
                  {monthOptions.map((m) => (
                    <option key={m} value={m} className="bg-[#0e141e] text-slate-100">
                      {formatMonthLabel(m)} ({m})
                    </option>
                  ))}
                </select>
              </div>
            </div>

            <div className="w-full overflow-x-auto">
              <table className="w-full min-w-[600px] text-left border-collapse text-xs whitespace-nowrap">
                <thead>
                  <tr className="border-b border-white/5 bg-white/[0.02] text-slate-400 uppercase text-[10px] font-bold">
                    <th className="py-3 px-4">My ID</th>
                    <th className="py-3 px-4">Month</th>
                    <th className="py-3 px-4 text-right">USD</th>
                    <th className="py-3 px-4 text-right">BDT</th>
                    <th className="py-3 px-4">Note</th>
                    <th className="py-3 px-4 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-white/5">
                  {extraLoading ? (
                    <tr>
                      <td colSpan="6" className="py-8 text-center text-slate-500">Loading...</td>
                    </tr>
                  ) : extraList.length === 0 ? (
                    <tr>
                      <td colSpan="6" className="py-8 text-center text-slate-500">No Extra Earn entries found.</td>
                    </tr>
                  ) : (
                    extraList.map((row) => (
                      <tr key={row.id} className="hover:bg-white/[0.02]">
                        <td className="py-3 px-4 font-mono font-bold text-white">
                          {row.my_id_code}
                          {row.friendly_name && (
                            <span className="ml-1.5 font-sans text-[11px] font-normal text-brand-400">
                              ({row.friendly_name})
                            </span>
                          )}
                        </td>
                        <td className="py-3 px-4 font-mono text-slate-300">{row.earning_month}</td>
                        <td className="py-3 px-4 text-right font-mono font-bold text-emerald-300">
                          ${Number(row.amount_usd).toFixed(2)}
                        </td>
                        <td className="py-3 px-4 text-right font-mono text-cyan-300">
                          ৳{Math.round(Number(row.amount_bdt)).toLocaleString()}
                        </td>
                        <td className="py-3 px-4 text-slate-300 max-w-[180px] truncate" title={row.note || ''}>
                          {row.note || '—'}
                        </td>
                        <td className="py-3 px-4 text-right">
                          <div className="inline-flex items-center gap-1.5">
                            <button
                              type="button"
                              onClick={() => handleEditExtra(row)}
                              className="p-2 rounded-lg bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white"
                              title="Edit"
                            >
                              <Pencil className="w-3.5 h-3.5" />
                            </button>
                            <button
                              type="button"
                              onClick={() => handleDeleteExtra(row)}
                              className="p-2 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-400"
                              title="Delete"
                            >
                              <Trash2 className="w-3.5 h-3.5" />
                            </button>
                          </div>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* ==================== TAB 3: OFFERWALL TERMS (NET-30/60) & HOLD MANAGER ==================== */}
      {activeTab === 'providers' && (
        <div className="bg-[#0d121a] border border-white/10 rounded-2xl overflow-hidden shadow-xl">
          <div className="p-4 sm:p-5 border-b border-white/5">
            <h2 className="text-sm sm:text-base font-black text-white flex items-center gap-2">
              <Sliders className="w-4 h-4 text-brand-400" />
              <span>Offerwall Payout Terms (Net-30 / Net-60) & Global Wall Holds</span>
            </h2>
            <p className="text-[11px] sm:text-xs text-slate-400 mt-0.5">
              Switch any offerwall between Net-30 and Net-60, or place a wall On Hold. Changes immediately recalculate held & payable balances for every My ID.
            </p>
          </div>

          <div className="w-full overflow-x-auto">
            <table className="w-full min-w-[780px] text-left border-collapse text-xs whitespace-nowrap">
              <thead>
                <tr className="border-b border-white/5 bg-white/[0.02] text-slate-400 uppercase text-[10px] font-bold">
                  <th className="py-3 px-4">Offerwall / Provider</th>
                  <th className="py-3 px-4">Payout Term</th>
                  <th className="py-3 px-4">Manual Hold</th>
                  <th className="py-3 px-4">Hold Reason</th>
                  <th className="py-3 px-4 text-right">Currently Held</th>
                  <th className="py-3 px-4 text-right">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-white/5">
                {providersLoading ? (
                  <tr>
                    <td colSpan="6" className="py-10 text-center text-slate-500">
                      Loading offerwall payout settings...
                    </td>
                  </tr>
                ) : providers.length === 0 ? (
                  <tr>
                    <td colSpan="6" className="py-10 text-center text-slate-500">
                      No offerwall providers discovered yet.
                    </td>
                  </tr>
                ) : (
                  providers.map((prov) => {
                    const isSaving = savingProviderKey === prov.provider_key;
                    return (
                      <tr key={prov.provider_key} className="hover:bg-white/[0.02]">
                        <td className="py-3 px-4">
                          <div className="font-bold text-white">{prov.provider_name}</div>
                          <div className="text-[10px] text-slate-500 font-mono">{prov.provider_key}</div>
                        </td>
                        <td className="py-3 px-4">
                          <div className="inline-flex rounded-xl bg-white/5 p-1 border border-white/10">
                            {[30, 60].map((days) => (
                              <button
                                key={days}
                                type="button"
                                disabled={isSaving}
                                onClick={() => handleUpdateProvider(prov, { payout_term_days: days })}
                                className={`px-3 py-1 rounded-lg text-[11px] font-bold transition-all ${
                                  prov.payout_term_days === days
                                    ? days === 60
                                      ? 'bg-purple-500 text-white shadow-sm'
                                      : 'bg-brand-500 text-slate-950 shadow-sm'
                                    : 'text-slate-400 hover:text-white'
                                }`}
                              >
                                Net-{days}
                              </button>
                            ))}
                          </div>
                        </td>
                        <td className="py-3 px-4">
                          <button
                            type="button"
                            disabled={isSaving}
                            onClick={() => handleUpdateProvider(prov, { is_held: !prov.is_held })}
                            className={`min-h-[34px] px-3 py-1 rounded-xl text-[11px] font-extrabold border transition-all inline-flex items-center gap-1.5 ${
                              prov.is_held
                                ? 'bg-rose-500/20 border-rose-500/40 text-rose-300'
                                : 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300'
                            }`}
                          >
                            <Lock className="w-3 h-3" />
                            <span>{prov.is_held ? 'HELD (ON)' : 'ACTIVE (OFF)'}</span>
                          </button>
                        </td>
                        <td className="py-3 px-4">
                          <input
                            type="text"
                            value={holdReasonsDraft[prov.provider_key] ?? ''}
                            onChange={(e) =>
                              setHoldReasonsDraft((prev) => ({
                                ...prev,
                                [prov.provider_key]: e.target.value,
                              }))
                            }
                            placeholder="Optional hold reason..."
                            className="w-48 px-2.5 py-1.5 rounded-lg glass-input text-xs"
                          />
                        </td>
                        <td className="py-3 px-4 text-right font-mono">
                          {Number(prov.held_usd || 0) > 0 ? (
                            <div className="text-rose-300 font-bold">
                              ${Number(prov.held_usd).toFixed(2)} ({prov.held_my_ids_count})
                            </div>
                          ) : (
                            <span className="text-slate-600">$0.00</span>
                          )}
                        </td>
                        <td className="py-3 px-4 text-right">
                          <button
                            type="button"
                            disabled={isSaving}
                            onClick={() =>
                              handleUpdateProvider(prov, {
                                payout_term_days: prov.payout_term_days,
                                is_held: prov.is_held,
                              })
                            }
                            className="min-h-[34px] px-3 py-1 rounded-lg bg-white/10 hover:bg-white/15 text-white text-[11px] font-bold disabled:opacity-50"
                          >
                            {isSaving ? 'Saving...' : 'Save Reason'}
                          </button>
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* ==================== MARK PAID MODAL ==================== */}
      {settlingRow && (
        <div className="fixed inset-0 z-[60] flex items-center justify-center p-3 sm:p-4 bg-black/80 backdrop-blur-sm animate-fadeIn">
          <div className="bg-[#0e141e] border border-white/10 rounded-3xl w-full max-w-md max-h-[90dvh] overflow-y-auto p-5 sm:p-6 shadow-2xl space-y-4">
            <div className="flex items-center justify-between border-b border-white/10 pb-3">
              <div>
                <h3 className="text-base font-extrabold text-white">
                  Mark Monthly Payout as Paid
                </h3>
                <p className="text-xs text-slate-400 mt-0.5">
                  {settlingRow.my_id_code} • {settlingRow.payout_month} • Due: ${Number(settlingRow.due_usd || 0).toFixed(2)} (৳{Math.round(Number(settlingRow.due_bdt || 0)).toLocaleString()})
                </p>
              </div>
              <button
                type="button"
                onClick={() => setSettlingRow(null)}
                className="p-1.5 rounded-lg text-slate-400 hover:text-white"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {Number(settlingRow.held_usd || 0) > 0 && (
              <div className="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-[11px] text-amber-200">
                Note: ${Number(settlingRow.held_usd).toFixed(2)} is currently On Hold / Net-60. Marking the due amount as Paid will set status to <strong>Partially Paid</strong> and preserve the held balance for later settlement.
              </div>
            )}

            <form onSubmit={handleMarkPaidSubmit} className="space-y-3.5">
              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">
                  Payment Reference / Transaction ID
                </label>
                <input
                  type="text"
                  value={paymentRef}
                  onChange={(e) => setPaymentRef(e.target.value)}
                  placeholder="e.g. TXN-998877"
                  className="w-full min-h-[44px] px-3 py-2 rounded-xl glass-input text-xs font-mono"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">
                  Admin Notes (Optional)
                </label>
                <textarea
                  rows={2}
                  value={adminNotes}
                  onChange={(e) => setAdminNotes(e.target.value)}
                  placeholder="Optional settlement notes..."
                  className="w-full px-3 py-2 rounded-xl glass-input text-xs"
                />
              </div>

              <div className="flex items-center justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setSettlingRow(null)}
                  className="min-h-[42px] px-4 py-2 rounded-xl bg-white/5 text-xs font-semibold text-slate-300"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={settlingSaving}
                  className="min-h-[42px] px-5 py-2 rounded-xl bg-gradient-to-r from-brand-400 to-cyan-400 text-slate-950 font-extrabold text-xs shadow-glow-emerald disabled:opacity-50"
                >
                  {settlingSaving ? 'Settling...' : 'Confirm & Mark Paid'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
