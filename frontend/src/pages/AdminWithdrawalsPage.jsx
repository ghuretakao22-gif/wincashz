import React, { useState, useEffect, useCallback } from 'react';
import {
  Search,
  Check,
  X,
  RotateCcw,
  AlertCircle,
  CheckCircle2,
  Clock,
  RefreshCw,
  Wallet,
  Edit3,
  PauseCircle,
  PlayCircle,
  BadgeCheck,
  Banknote,
} from 'lucide-react';
import TableExport from '../components/TableExport';
import { api } from '../services/api';

const MONTH_NAMES = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
];

function formatMonthLabel(ym) {
  if (!ym || !/^\d{4}-\d{2}$/.test(ym)) return ym || '—';
  const [y, m] = ym.split('-');
  const idx = parseInt(m, 10) - 1;
  return `${MONTH_NAMES[idx] || m} ${y} (${ym})`;
}

function formatPaymentSummary(method, details) {
  if (!method) return null;
  const d = details && typeof details === 'object' ? details : {};
  const label = method.toUpperCase();
  const primary =
    d.mobile_number ||
    d.account_number ||
    d.binance_id ||
    d.wallet_address ||
    d.email ||
    '';
  const secondary = d.bank_name || d.account_holder_name || d.network || '';
  return { label, primary, secondary };
}

function StatusBadge({ status }) {
  const s = (status || '').toLowerCase();
  if (s === 'processing') {
    return (
      <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
        <Clock className="w-3 h-3" /> Processing
      </span>
    );
  }
  if (s === 'on_hold') {
    return (
      <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-400 border border-amber-500/30">
        <PauseCircle className="w-3 h-3" /> On Hold
      </span>
    );
  }
  if (s === 'partially_paid') {
    return (
      <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-cyan-500/15 text-cyan-400 border border-cyan-500/30">
        <Banknote className="w-3 h-3" /> Partially Paid
      </span>
    );
  }
  if (s === 'completed') {
    return (
      <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-green-500/15 text-green-400 border border-green-500/30">
        <BadgeCheck className="w-3 h-3" /> Paid
      </span>
    );
  }
  return (
    <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-500/15 text-slate-300 border border-white/10">
      {status || '—'}
    </span>
  );
}

export default function AdminWithdrawalsPage() {
  const [activeTab, setActiveTab] = useState('my_id'); // 'my_id' | 'users'

  // My ID Net-30 Queue State
  const [queueRows, setQueueRows] = useState([]);
  const [queueCounts, setQueueCounts] = useState({
    processing: 0,
    on_hold: 0,
    completed: 0,
    all: 0,
    processing_due_usd: 0,
    processing_due_bdt: 0,
  });
  const [queueMonths, setQueueMonths] = useState([]);
  const [queueStatus, setQueueStatus] = useState('processing'); // 'processing' | 'on_hold' | 'completed' | 'all'
  const [queueMonth, setQueueMonth] = useState('all');
  const [queueSearch, setQueueSearch] = useState('');
  const [queueLoading, setQueueLoading] = useState(true);

  // Edit Modal State
  const [editRow, setEditRow] = useState(null);
  const [editMethod, setEditMethod] = useState('bkash');
  const [editMobile, setEditMobile] = useState('');
  const [editBankName, setEditBankName] = useState('');
  const [editAccountHolder, setEditAccountHolder] = useState('');
  const [editAccountNumber, setEditAccountNumber] = useState('');
  const [editBranchName, setEditBranchName] = useState('');
  const [editBinanceId, setEditBinanceId] = useState('');
  const [editStatus, setEditStatus] = useState('processing');
  const [editNotes, setEditNotes] = useState('');
  const [editReference, setEditReference] = useState('');
  const [editSaveToMyId, setEditSaveToMyId] = useState(true);
  const [editSaving, setEditSaving] = useState(false);

  // Mark Paid Modal State
  const [payRow, setPayRow] = useState(null);
  const [payReference, setPayReference] = useState('');
  const [payNotes, setPayNotes] = useState('');
  const [paySaving, setPaySaving] = useState(false);

  // Regular User Withdrawals State
  const [withdrawals, setWithdrawals] = useState([]);
  const [usersLoading, setUsersLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [actionLoading, setActionLoading] = useState(null);
  const [msg, setMsg] = useState(null);

  const fetchMyIdQueue = useCallback(async () => {
    setQueueLoading(true);
    try {
      const res = await api.getAdminMyIdWithdrawalsQueue({
        status: queueStatus,
        month: queueMonth,
        search: queueSearch.trim(),
      });
      setQueueRows(Array.isArray(res?.data) ? res.data : []);
      if (res?.counts) setQueueCounts(res.counts);
      if (Array.isArray(res?.months)) setQueueMonths(res.months);
    } catch (err) {
      console.error('Failed to load My ID withdrawals queue:', err);
      setMsg({ type: 'error', text: err.message || 'Failed to load My ID Net-30 payouts queue.' });
      setQueueRows([]);
    } finally {
      setQueueLoading(false);
    }
  }, [queueStatus, queueMonth, queueSearch]);

  const fetchWithdrawals = useCallback(async () => {
    setUsersLoading(true);
    try {
      const res = await api.getAdminPendingWithdrawals();
      const list = res.withdrawals || res.pending_withdrawals || res.data || (Array.isArray(res) ? res : []);
      setWithdrawals(Array.isArray(list) ? list : []);
    } catch (err) {
      console.error('Failed to load pending withdrawals from backend:', err);
      setMsg({ type: 'error', text: err.message || 'Failed to connect to backend pending withdrawals API.' });
      setWithdrawals([]);
    } finally {
      setUsersLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchMyIdQueue();
  }, [fetchMyIdQueue]);

  useEffect(() => {
    fetchWithdrawals();
  }, [fetchWithdrawals]);

  const handleRefresh = () => {
    setMsg(null);
    if (activeTab === 'my_id') {
      fetchMyIdQueue();
    } else {
      fetchWithdrawals();
    }
  };

  // Open Edit Modal
  const openEditModal = (row) => {
    const details = row.payment_details && typeof row.payment_details === 'object' ? row.payment_details : {};
    setEditRow(row);
    setEditMethod(row.payment_method || 'bkash');
    setEditMobile(details.mobile_number || '');
    setEditBankName(details.bank_name || '');
    setEditAccountHolder(details.account_holder_name || '');
    setEditAccountNumber(details.account_number || '');
    setEditBranchName(details.branch_name || '');
    setEditBinanceId(details.binance_id || details.wallet_address || '');
    setEditStatus(row.status === 'on_hold' ? 'on_hold' : 'processing');
    setEditNotes(row.admin_notes || '');
    setEditReference(row.payment_reference || '');
    setEditSaveToMyId(true);
  };

  const handleSaveEdit = async (e) => {
    e.preventDefault();
    if (!editRow) return;
    setEditSaving(true);
    setMsg(null);

    let paymentDetails = {};
    if (editMethod === 'bkash' || editMethod === 'nagad') {
      if (editMobile.trim()) paymentDetails = { mobile_number: editMobile.trim() };
    } else if (editMethod === 'bank') {
      paymentDetails = {
        account_holder_name: editAccountHolder.trim(),
        account_number: editAccountNumber.trim(),
        bank_name: editBankName.trim(),
        branch_name: editBranchName.trim(),
      };
    } else if (editMethod === 'binance') {
      if (editBinanceId.trim()) paymentDetails = { binance_id: editBinanceId.trim() };
    }

    const payload = {
      admin_notes: editNotes.trim(),
      payment_reference: editReference.trim(),
      update_saved_method: editSaveToMyId,
    };

    if (Object.keys(paymentDetails).length > 0) {
      payload.payment_method = editMethod;
      payload.payment_details = paymentDetails;
    }

    if (editRow.status !== 'completed') {
      payload.status = editStatus;
    }

    try {
      const res = await api.updateAdminMyIdWithdrawalsQueueRow(editRow.id, payload);
      setMsg({ type: 'success', text: res?.message || `Updated ${editRow.my_id_code} (${editRow.payout_month}).` });
      setEditRow(null);
      await fetchMyIdQueue();
    } catch (err) {
      setMsg({ type: 'error', text: err.message || 'Failed to update queue row.' });
    } finally {
      setEditSaving(false);
    }
  };

  // Open Mark Paid Modal
  const openPayModal = (row) => {
    setPayRow(row);
    setPayReference(row.payment_reference || '');
    setPayNotes(row.admin_notes || '');
  };

  const handleConfirmMarkPaid = async (e) => {
    e.preventDefault();
    if (!payRow) return;
    setPaySaving(true);
    setMsg(null);
    try {
      const res = await api.markAdminMyIdPayoutPaid(payRow.id, {
        payment_reference: payReference.trim() || null,
        admin_notes: payNotes.trim() || null,
      });
      setMsg({ type: 'success', text: res?.message || `Marked ${payRow.my_id_code} (${payRow.payout_month}) as Paid.` });
      setPayRow(null);
      await fetchMyIdQueue();
    } catch (err) {
      setMsg({ type: 'error', text: err.message || 'Failed to mark payout as Paid.' });
    } finally {
      setPaySaving(false);
    }
  };

  // Regular User Withdrawal Actions
  const handleAction = async (id, action) => {
    if (!window.confirm(`Are you sure you want to ${action} this withdrawal?`)) return;
    setActionLoading(id);
    setMsg(null);
    try {
      await api.updatePendingWithdrawal(id, action);
      setMsg({ type: 'success', text: `Withdrawal #${id} successfully marked as ${action}!` });
      setWithdrawals((prev) => prev.filter((w) => w.id !== id));
    } catch (err) {
      setMsg({ type: 'error', text: err.message || 'Action failed.' });
    } finally {
      setActionLoading(null);
    }
  };

  const filteredUsers = withdrawals.filter((w) => {
    const q = search.toLowerCase();
    return (
      (w.user_name || '').toLowerCase().includes(q) ||
      (w.user_email || '').toLowerCase().includes(q) ||
      (w.method_name || '').toLowerCase().includes(q) ||
      (w.account || '').toLowerCase().includes(q) ||
      String(w.user_id || '').includes(q)
    );
  });

  const exportData = activeTab === 'my_id' ? queueRows : filteredUsers;
  const exportFilename = activeTab === 'my_id' ? 'wincashz_my_id_payout_queue' : 'wincashz_pending_withdrawals';
  const isRefreshing = activeTab === 'my_id' ? queueLoading : usersLoading;

  return (
    <div className="space-y-5">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl sm:text-2xl font-bold text-white">Pending Cashouts Manager</h1>
          <p className="text-xs text-slate-400">
            Auto-synced My ID Net-30/60 payouts &amp; user withdrawal requests.
          </p>
        </div>

        <div className="flex items-center gap-2.5">
          <TableExport data={exportData} filename={exportFilename} />
          <button
            onClick={handleRefresh}
            disabled={isRefreshing}
            className="p-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white border border-white/10"
            title="Refresh queue"
          >
            <RefreshCw className={`w-4 h-4 ${isRefreshing ? 'animate-spin' : ''}`} />
          </button>
        </div>
      </div>

      {/* Top Queue Switcher */}
      <div className="flex flex-wrap items-center gap-2 p-1.5 rounded-2xl bg-white/[0.03] border border-white/10 w-full sm:w-fit">
        <button
          type="button"
          onClick={() => setActiveTab('my_id')}
          className={`flex-1 sm:flex-none px-4 py-2 rounded-xl text-xs font-bold flex items-center justify-center gap-2 transition ${
            activeTab === 'my_id'
              ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shadow-sm'
              : 'text-slate-400 hover:text-white hover:bg-white/5'
          }`}
        >
          <Wallet className="w-3.5 h-3.5" />
          <span>My ID Net-30 Payouts</span>
          <span className="px-1.5 py-0.5 rounded-full text-[10px] font-mono bg-emerald-500/25 text-emerald-300">
            {queueCounts.processing}
          </span>
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('users')}
          className={`flex-1 sm:flex-none px-4 py-2 rounded-xl text-xs font-bold flex items-center justify-center gap-2 transition ${
            activeTab === 'users'
              ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shadow-sm'
              : 'text-slate-400 hover:text-white hover:bg-white/5'
          }`}
        >
          <span>User Cashouts</span>
          <span className="px-1.5 py-0.5 rounded-full text-[10px] font-mono bg-white/10 text-slate-300">
            {withdrawals.length}
          </span>
        </button>
      </div>

      {/* Status Messages */}
      {msg && (
        <div
          className={`p-3 rounded-xl border text-xs flex items-center gap-2 ${
            msg.type === 'success'
              ? 'bg-brand-500/10 border-brand-500/30 text-brand-400'
              : 'bg-rose-500/10 border-rose-500/30 text-rose-400'
          }`}
        >
          {msg.type === 'success' ? <CheckCircle2 className="w-4 h-4 shrink-0" /> : <AlertCircle className="w-4 h-4 shrink-0" />}
          <span>{msg.text}</span>
        </div>
      )}

      {activeTab === 'my_id' ? (
        <div className="space-y-4">
          {/* KPI Summary Strip */}
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div className="p-3.5 rounded-2xl glass-card border border-emerald-500/20">
              <div className="text-[11px] text-slate-400">Ready to Pay (Processing)</div>
              <div className="text-lg font-bold text-emerald-400 font-mono mt-0.5">{queueCounts.processing}</div>
            </div>
            <div className="p-3.5 rounded-2xl glass-card border border-white/10">
              <div className="text-[11px] text-slate-400">Processing Due Total</div>
              <div className="text-lg font-bold text-white font-mono mt-0.5">
                ${Number(queueCounts.processing_due_usd || 0).toFixed(2)}
                <span className="text-xs text-emerald-400 ml-1.5">৳{Number(queueCounts.processing_due_bdt || 0).toLocaleString()}</span>
              </div>
            </div>
            <div className="p-3.5 rounded-2xl glass-card border border-amber-500/20">
              <div className="text-[11px] text-slate-400">On Hold Cycles</div>
              <div className="text-lg font-bold text-amber-400 font-mono mt-0.5">{queueCounts.on_hold}</div>
            </div>
            <div className="p-3.5 rounded-2xl glass-card border border-white/10">
              <div className="text-[11px] text-slate-400">Paid / Settled</div>
              <div className="text-lg font-bold text-green-400 font-mono mt-0.5">{queueCounts.completed}</div>
            </div>
          </div>

          {/* Filter Bar */}
          <div className="p-3 rounded-2xl glass-card border border-white/10 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div className="flex flex-wrap items-center gap-1.5">
              {[
                { key: 'processing', label: 'Processing', count: queueCounts.processing },
                { key: 'on_hold', label: 'On Hold', count: queueCounts.on_hold },
                { key: 'completed', label: 'Paid', count: queueCounts.completed },
                { key: 'all', label: 'All', count: queueCounts.all },
              ].map((pill) => (
                <button
                  key={pill.key}
                  type="button"
                  onClick={() => setQueueStatus(pill.key)}
                  className={`px-3 py-1.5 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition ${
                    queueStatus === pill.key
                      ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40'
                      : 'bg-white/[0.04] text-slate-400 hover:text-white border border-white/5'
                  }`}
                >
                  <span>{pill.label}</span>
                  <span className="text-[10px] font-mono opacity-80">({pill.count})</span>
                </button>
              ))}
            </div>

            <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
              <select
                value={queueMonth}
                onChange={(e) => setQueueMonth(e.target.value)}
                className="px-3 py-2 rounded-xl bg-[#0b1017] border border-white/10 text-xs text-white focus:outline-none focus:border-emerald-500/50"
              >
                <option value="all">All Months</option>
                {queueMonths.map((m) => (
                  <option key={m} value={m}>
                    {formatMonthLabel(m)}
                  </option>
                ))}
              </select>

              <div className="flex items-center gap-2 px-3 py-2 rounded-xl bg-[#0b1017] border border-white/10 min-w-[220px]">
                <Search className="w-3.5 h-3.5 text-slate-500 shrink-0" />
                <input
                  type="text"
                  value={queueSearch}
                  onChange={(e) => setQueueSearch(e.target.value)}
                  placeholder="My ID, Name, Account..."
                  className="w-full bg-transparent border-0 text-xs text-white placeholder-slate-500 focus:outline-none"
                />
              </div>
            </div>
          </div>

          {/* Serial-by-Serial My ID Queue Table */}
          <div className="rounded-2xl glass-card border border-white/10 overflow-hidden shadow-2xl">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs border-collapse">
                <thead>
                  <tr className="bg-white/[0.04] text-slate-300 font-semibold border-b border-white/10 whitespace-nowrap">
                    <th className="py-2.5 px-3 border-r border-white/5">SL</th>
                    <th className="py-2.5 px-3 border-r border-white/5">My ID &amp; Name</th>
                    <th className="py-2.5 px-3 border-r border-white/5">Month</th>
                    <th className="py-2.5 px-3 border-r border-white/5">Payment Method &amp; Account</th>
                    <th className="py-2.5 px-3 border-r border-white/5 text-right">Due Amount (USD / BDT)</th>
                    <th className="py-2.5 px-3 border-r border-white/5">Status</th>
                    <th className="py-2.5 px-3 text-center">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-white/5 font-mono text-[11px]">
                  {queueRows.length === 0 ? (
                    <tr>
                      <td colSpan={7} className="py-8 text-center text-slate-500 font-sans">
                        {queueLoading ? 'Syncing Net-30 payout queue...' : 'No My ID payouts found for this filter.'}
                      </td>
                    </tr>
                  ) : (
                    queueRows.map((row) => {
                      const pm = formatPaymentSummary(row.payment_method, row.payment_details);
                      return (
                        <tr key={row.id} className="hover:bg-white/[0.03] text-slate-300 whitespace-nowrap">
                          <td className="py-2.5 px-3 border-r border-white/5 font-bold text-slate-400">
                            #{row.serial_no}
                          </td>
                          <td className="py-2.5 px-3 border-r border-white/5 font-sans">
                            <div className="font-bold text-white">#{String(row.my_id_code).replace(/^#/, '')}</div>
                            <div className="text-[11px] text-slate-400">{row.friendly_name || row.label || '—'}</div>
                          </td>
                          <td className="py-2.5 px-3 border-r border-white/5">
                            <div className="text-white font-semibold">{row.payout_month}</div>
                            {row.net30_release_date && (
                              <div className="text-[10px] text-slate-500">Rel: {row.net30_release_date}</div>
                            )}
                          </td>
                          <td className="py-2.5 px-3 border-r border-white/5 font-sans">
                            {row.payment_method_missing || !pm ? (
                              <div className="flex items-center gap-2">
                                <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-400 border border-amber-500/30">
                                  Not Set
                                </span>
                                <button
                                  type="button"
                                  onClick={() => openEditModal(row)}
                                  className="text-[10px] text-emerald-400 hover:underline font-semibold"
                                >
                                  + Add
                                </button>
                              </div>
                            ) : (
                              <div>
                                <div className="font-bold text-emerald-400">{pm.label}</div>
                                <div className="text-[11px] text-slate-200 font-mono">{pm.primary || 'Details saved'}</div>
                                {pm.secondary && <div className="text-[10px] text-slate-400">{pm.secondary}</div>}
                              </div>
                            )}
                          </td>
                          <td className="py-2.5 px-3 border-r border-white/5 text-right">
                            <div className="font-bold text-white">
                              ${Number(row.due_usd || 0).toFixed(2)}
                              <span className="text-emerald-400 ml-1.5">৳{Number(row.due_bdt || 0).toLocaleString()}</span>
                            </div>
                            <div className="text-[10px] text-slate-500 font-sans">
                              {row.extra_usd !== 0 && <span className="mr-2">Extra: ${Number(row.extra_usd).toFixed(2)}</span>}
                              {row.held_usd > 0 && <span className="text-amber-400 mr-2">Hold: ${Number(row.held_usd).toFixed(2)}</span>}
                              {row.paid_usd > 0 && <span className="text-green-400">Paid: ${Number(row.paid_usd).toFixed(2)}</span>}
                            </div>
                          </td>
                          <td className="py-2.5 px-3 border-r border-white/5 font-sans">
                            <StatusBadge status={row.status} />
                            {row.admin_notes && (
                              <div className="text-[10px] text-slate-400 max-w-[160px] truncate mt-0.5" title={row.admin_notes}>
                                {row.admin_notes}
                              </div>
                            )}
                          </td>
                          <td className="py-2 px-3 text-center font-sans">
                            <div className="flex items-center justify-center gap-1.5">
                              <button
                                type="button"
                                onClick={() => openEditModal(row)}
                                className="px-2.5 py-1.5 rounded-lg bg-white/5 hover:bg-white/10 text-slate-200 border border-white/10 font-semibold text-[11px] flex items-center gap-1"
                              >
                                <Edit3 className="w-3 h-3" /> Edit
                              </button>
                              {row.status !== 'completed' && Number(row.due_usd || 0) > 0 && (
                                <button
                                  type="button"
                                  onClick={() => openPayModal(row)}
                                  className="px-2.5 py-1.5 rounded-lg bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 border border-emerald-500/30 font-semibold text-[11px] flex items-center gap-1"
                                >
                                  <Check className="w-3 h-3" /> Mark Paid
                                </button>
                              )}
                            </div>
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      ) : (
        <div className="space-y-4">
          {/* Filter */}
          <div className="p-3 rounded-2xl glass-card border border-white/10 flex items-center gap-2">
            <Search className="w-4 h-4 text-slate-500 shrink-0" />
            <input
              type="text"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search by User ID, Email, Address..."
              className="w-full bg-transparent border-0 text-xs text-white placeholder-slate-500 focus:outline-none"
            />
          </div>

          {/* Regular User Withdrawals Table */}
          <div className="rounded-2xl glass-card border border-white/10 overflow-hidden shadow-2xl">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs border-collapse">
                <thead>
                  <tr className="bg-white/[0.04] text-slate-300 font-semibold border-b border-white/10 whitespace-nowrap">
                    <th className="py-2.5 px-3 border-r border-white/5">ID</th>
                    <th className="py-2.5 px-3 border-r border-white/5">User</th>
                    <th className="py-2.5 px-3 border-r border-white/5">Email</th>
                    <th className="py-2.5 px-3 border-r border-white/5">Method</th>
                    <th className="py-2.5 px-3 border-r border-white/5 text-right">Amount ($)</th>
                    <th className="py-2.5 px-3 border-r border-white/5">Destination Account</th>
                    <th className="py-2.5 px-3 border-r border-white/5">Date Requested</th>
                    <th className="py-2.5 px-3 text-center">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-white/5 font-mono text-[11px]">
                  {filteredUsers.length === 0 ? (
                    <tr>
                      <td colSpan={8} className="py-8 text-center text-slate-500 font-sans">
                        {usersLoading ? 'Loading requests...' : 'No pending withdrawals found.'}
                      </td>
                    </tr>
                  ) : (
                    filteredUsers.map((w) => (
                      <tr key={w.id} className="hover:bg-white/[0.03] text-slate-300 whitespace-nowrap">
                        <td className="py-2.5 px-3 border-r border-white/5 font-bold text-white">#{w.id}</td>
                        <td className="py-2.5 px-3 border-r border-white/5 font-sans font-medium text-slate-200">
                          {w.user_name || `User #${w.user_id}`}
                        </td>
                        <td className="py-2.5 px-3 border-r border-white/5 font-sans text-slate-400">{w.user_email || '—'}</td>
                        <td className="py-2.5 px-3 border-r border-white/5 font-sans font-medium text-brand-400">
                          {w.method_name || 'Crypto'}
                        </td>
                        <td className="py-2.5 px-3 border-r border-white/5 text-right font-bold text-white">
                          ${Number(w.amount).toFixed(2)}
                        </td>
                        <td className="py-2.5 px-3 border-r border-white/5 max-w-[200px] truncate text-slate-300" title={w.account}>
                          {w.account}
                        </td>
                        <td className="py-2.5 px-3 border-r border-white/5 font-sans text-slate-400">{w.created_at}</td>
                        <td className="py-2 px-3 text-center">
                          <div className="flex items-center justify-center gap-1.5 font-sans">
                            <button
                              onClick={() => handleAction(w.id, 'approve')}
                              disabled={actionLoading === w.id}
                              className="px-2.5 py-1 rounded bg-emerald-500/20 text-emerald-400 hover:bg-emerald-500/30 font-semibold text-[10px] flex items-center gap-1"
                            >
                              <Check className="w-3 h-3" /> Approve
                            </button>
                            <button
                              onClick={() => handleAction(w.id, 'refund')}
                              disabled={actionLoading === w.id}
                              className="px-2.5 py-1 rounded bg-amber-500/20 text-amber-400 hover:bg-amber-500/30 font-semibold text-[10px] flex items-center gap-1"
                            >
                              <RotateCcw className="w-3 h-3" /> Refund
                            </button>
                            <button
                              onClick={() => handleAction(w.id, 'reject')}
                              disabled={actionLoading === w.id}
                              className="px-2.5 py-1 rounded bg-rose-500/20 text-rose-400 hover:bg-rose-500/30 font-semibold text-[10px] flex items-center gap-1"
                            >
                              <X className="w-3 h-3" /> Reject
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

      {/* Edit Queue Row Modal */}
      {editRow && (
        <div className="fixed inset-0 z-[60] bg-black/75 backdrop-blur-sm flex items-center justify-center p-3">
          <div className="w-full max-w-lg max-h-[90dvh] overflow-y-auto rounded-2xl bg-[#0d131c] border border-white/10 shadow-2xl p-5 space-y-4">
            <div className="flex items-center justify-between">
              <div>
                <h2 className="text-base font-bold text-white">
                  Edit Payout #{String(editRow.my_id_code).replace(/^#/, '')} ({editRow.payout_month})
                </h2>
                <p className="text-xs text-slate-400">{editRow.friendly_name || 'Moderator Payout'}</p>
              </div>
              <button
                type="button"
                onClick={() => setEditRow(null)}
                className="p-1.5 rounded-lg bg-white/5 text-slate-400 hover:text-white"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleSaveEdit} className="space-y-3.5 text-xs">
              {editRow.status !== 'completed' && (
                <div>
                  <label className="block text-slate-300 font-semibold mb-1.5">Queue Status</label>
                  <div className="grid grid-cols-2 gap-2">
                    <button
                      type="button"
                      onClick={() => setEditStatus('processing')}
                      className={`py-2 px-3 rounded-xl border font-semibold flex items-center justify-center gap-1.5 ${
                        editStatus === 'processing'
                          ? 'bg-emerald-500/20 border-emerald-500/50 text-emerald-300'
                          : 'bg-white/5 border-white/10 text-slate-400'
                      }`}
                    >
                      <PlayCircle className="w-3.5 h-3.5" /> Processing
                    </button>
                    <button
                      type="button"
                      onClick={() => setEditStatus('on_hold')}
                      className={`py-2 px-3 rounded-xl border font-semibold flex items-center justify-center gap-1.5 ${
                        editStatus === 'on_hold'
                          ? 'bg-amber-500/20 border-amber-500/50 text-amber-300'
                          : 'bg-white/5 border-white/10 text-slate-400'
                      }`}
                    >
                      <PauseCircle className="w-3.5 h-3.5" /> On Hold
                    </button>
                  </div>
                </div>
              )}

              <div>
                <label className="block text-slate-300 font-semibold mb-1.5">Payment Method</label>
                <select
                  value={editMethod}
                  onChange={(e) => setEditMethod(e.target.value)}
                  className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white focus:outline-none focus:border-emerald-500/50"
                >
                  <option value="bkash">bKash</option>
                  <option value="nagad">Nagad</option>
                  <option value="bank">Bank Transfer</option>
                  <option value="binance">Binance / USDT</option>
                </select>
              </div>

              {(editMethod === 'bkash' || editMethod === 'nagad') && (
                <div>
                  <label className="block text-slate-300 font-semibold mb-1.5">Mobile Number</label>
                  <input
                    type="text"
                    value={editMobile}
                    onChange={(e) => setEditMobile(e.target.value)}
                    placeholder="e.g. 017XXXXXXXX"
                    className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white focus:outline-none focus:border-emerald-500/50"
                  />
                </div>
              )}

              {editMethod === 'bank' && (
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                  <div>
                    <label className="block text-slate-300 font-semibold mb-1">Account Holder</label>
                    <input
                      type="text"
                      value={editAccountHolder}
                      onChange={(e) => setEditAccountHolder(e.target.value)}
                      className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white"
                    />
                  </div>
                  <div>
                    <label className="block text-slate-300 font-semibold mb-1">Account Number</label>
                    <input
                      type="text"
                      value={editAccountNumber}
                      onChange={(e) => setEditAccountNumber(e.target.value)}
                      className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white"
                    />
                  </div>
                  <div>
                    <label className="block text-slate-300 font-semibold mb-1">Bank Name</label>
                    <input
                      type="text"
                      value={editBankName}
                      onChange={(e) => setEditBankName(e.target.value)}
                      className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white"
                    />
                  </div>
                  <div>
                    <label className="block text-slate-300 font-semibold mb-1">Branch Name</label>
                    <input
                      type="text"
                      value={editBranchName}
                      onChange={(e) => setEditBranchName(e.target.value)}
                      className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white"
                    />
                  </div>
                </div>
              )}

              {editMethod === 'binance' && (
                <div>
                  <label className="block text-slate-300 font-semibold mb-1.5">Binance ID / USDT TRC20 Address</label>
                  <input
                    type="text"
                    value={editBinanceId}
                    onChange={(e) => setEditBinanceId(e.target.value)}
                    placeholder="Binance Pay ID or Wallet"
                    className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white focus:outline-none focus:border-emerald-500/50"
                  />
                </div>
              )}

              <label className="flex items-center gap-2 text-slate-300 cursor-pointer">
                <input
                  type="checkbox"
                  checked={editSaveToMyId}
                  onChange={(e) => setEditSaveToMyId(e.target.checked)}
                  className="rounded border-white/20 bg-[#070a0e] text-emerald-500"
                />
                <span>Also save as default payout method on My ID profile</span>
              </label>

              <div>
                <label className="block text-slate-300 font-semibold mb-1.5">Payment Reference / Txn ID</label>
                <input
                  type="text"
                  value={editReference}
                  onChange={(e) => setEditReference(e.target.value)}
                  placeholder="Optional transaction reference"
                  className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white"
                />
              </div>

              <div>
                <label className="block text-slate-300 font-semibold mb-1.5">Admin Notes / Hold Reason</label>
                <textarea
                  rows={2}
                  value={editNotes}
                  onChange={(e) => setEditNotes(e.target.value)}
                  placeholder="Optional hold reason or settlement note"
                  className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white"
                />
              </div>

              <div className="flex items-center justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setEditRow(null)}
                  className="px-4 py-2 rounded-xl bg-white/5 text-slate-300 hover:text-white font-semibold"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={editSaving}
                  className="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold disabled:opacity-50"
                >
                  {editSaving ? 'Saving...' : 'Save Changes'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Mark Paid Modal */}
      {payRow && (
        <div className="fixed inset-0 z-[60] bg-black/75 backdrop-blur-sm flex items-center justify-center p-3">
          <div className="w-full max-w-md max-h-[90dvh] overflow-y-auto rounded-2xl bg-[#0d131c] border border-emerald-500/30 shadow-2xl p-5 space-y-4">
            <div className="flex items-center justify-between">
              <div>
                <h2 className="text-base font-bold text-white">
                  Mark Paid — #{String(payRow.my_id_code).replace(/^#/, '')} ({payRow.payout_month})
                </h2>
                <p className="text-xs text-emerald-400 font-mono mt-0.5">
                  Due: ${Number(payRow.due_usd || 0).toFixed(2)} (৳{Number(payRow.due_bdt || 0).toLocaleString()})
                </p>
              </div>
              <button
                type="button"
                onClick={() => setPayRow(null)}
                className="p-1.5 rounded-lg bg-white/5 text-slate-400 hover:text-white"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleConfirmMarkPaid} className="space-y-3 text-xs">
              <div>
                <label className="block text-slate-300 font-semibold mb-1.5">Transaction ID / Reference (Optional)</label>
                <input
                  type="text"
                  value={payReference}
                  onChange={(e) => setPayReference(e.target.value)}
                  placeholder="e.g. TXN-987654"
                  className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white focus:outline-none focus:border-emerald-500/50"
                />
              </div>
              <div>
                <label className="block text-slate-300 font-semibold mb-1.5">Admin Note (Optional)</label>
                <textarea
                  rows={2}
                  value={payNotes}
                  onChange={(e) => setPayNotes(e.target.value)}
                  placeholder="Optional settlement note"
                  className="w-full px-3 py-2 rounded-xl bg-[#070a0e] border border-white/10 text-white focus:outline-none focus:border-emerald-500/50"
                />
              </div>
              <div className="flex items-center justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setPayRow(null)}
                  className="px-4 py-2 rounded-xl bg-white/5 text-slate-300 hover:text-white font-semibold"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={paySaving}
                  className="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold disabled:opacity-50"
                >
                  {paySaving ? 'Settling...' : 'Confirm Mark Paid'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
