import React, { useState, useEffect } from 'react';
import { X, Smartphone, Building2, Coins, CheckCircle2, AlertCircle, Wallet } from 'lucide-react';
import { api } from '../services/api';

export default function ModeratorPaymentMethodModal({
  isOpen,
  onClose,
  initialMethod = null,
  initialDetails = null,
  onSaved,
}) {
  const [paymentMethod, setPaymentMethod] = useState('bkash');
  const [mobileNumber, setMobileNumber] = useState('');
  const [accountHolderName, setAccountHolderName] = useState('');
  const [accountNumber, setAccountNumber] = useState('');
  const [bankName, setBankName] = useState('');
  const [branchName, setBranchName] = useState('');
  const [binanceId, setBinanceId] = useState('');
  const [walletAddress, setWalletAddress] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);

  useEffect(() => {
    if (!isOpen) return;
    setError(null);
    const m = (initialMethod || 'bkash').toLowerCase();
    setPaymentMethod(['bkash', 'nagad', 'bank', 'binance'].includes(m) ? m : 'bkash');
    const d = initialDetails || {};
    setMobileNumber(d.mobile_number || '');
    setAccountHolderName(d.account_holder_name || '');
    setAccountNumber(d.account_number || '');
    setBankName(d.bank_name || '');
    setBranchName(d.branch_name || '');
    setBinanceId(d.binance_id || '');
    setWalletAddress(d.wallet_address || '');
  }, [isOpen, initialMethod, initialDetails]);

  if (!isOpen) return null;

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError(null);

    const payload = { payment_method: paymentMethod };

    if (paymentMethod === 'bkash' || paymentMethod === 'nagad') {
      const clean = mobileNumber.trim();
      if (!clean || clean.length < 10) {
        setError(`Please enter a valid ${paymentMethod === 'bkash' ? 'bKash' : 'Nagad'} mobile number.`);
        return;
      }
      payload.mobile_number = clean;
    } else if (paymentMethod === 'bank') {
      if (!accountHolderName.trim() || !accountNumber.trim() || !bankName.trim()) {
        setError('Account holder name, account number, and bank name are required.');
        return;
      }
      payload.account_holder_name = accountHolderName.trim();
      payload.account_number = accountNumber.trim();
      payload.bank_name = bankName.trim();
      if (branchName.trim()) payload.branch_name = branchName.trim();
    } else {
      if (!binanceId.trim() && !walletAddress.trim()) {
        setError('Please enter your Binance Pay ID or USDT (TRC20) address.');
        return;
      }
      if (binanceId.trim()) payload.binance_id = binanceId.trim();
      if (walletAddress.trim()) payload.wallet_address = walletAddress.trim();
    }

    setSaving(true);
    try {
      const res = await api.saveModeratorPaymentMethod(payload);
      if (res && (res.status === 'success' || res.data)) {
        if (onSaved) onSaved(res.data || payload);
        onClose();
      } else {
        setError(res?.message || 'Failed to save payment method.');
      }
    } catch (err) {
      setError(err?.message || 'Error saving payment method.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-[60] flex items-center justify-center p-3 sm:p-4 bg-black/80 backdrop-blur-sm animate-fade-in">
      <div className="relative w-full max-w-md max-h-[90dvh] overflow-y-auto rounded-3xl bg-[#0c1118] border border-white/10 shadow-2xl p-5 sm:p-6 space-y-5">
        <div className="flex items-start justify-between gap-3 border-b border-white/10 pb-3">
          <div className="flex items-center gap-2.5">
            <div className="w-10 h-10 rounded-2xl bg-brand-500/15 border border-brand-500/30 text-brand-400 flex items-center justify-center shrink-0">
              <Wallet className="w-5 h-5" />
            </div>
            <div>
              <h3 className="text-base font-extrabold text-white">
                {initialMethod ? 'Edit Payout Method' : 'Add Your Payout Method'}
              </h3>
              <p className="text-[11px] text-slate-400 mt-0.5">
                Automated monthly Net-30/60 payouts are sent directly to this account.
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="min-w-[40px] min-h-[40px] -mr-1 flex items-center justify-center rounded-xl text-slate-400 hover:text-white hover:bg-white/10"
            aria-label="Close modal"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {error && (
          <div className="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs flex items-center gap-2">
            <AlertCircle className="w-4 h-4 text-rose-400 shrink-0" />
            <span>{error}</span>
          </div>
        )}

        <form onSubmit={handleSubmit} className="space-y-4">
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
            {[
              { id: 'bkash', label: 'bKash', icon: Smartphone },
              { id: 'nagad', label: 'Nagad', icon: Smartphone },
              { id: 'bank', label: 'Bank', icon: Building2 },
              { id: 'binance', label: 'Binance', icon: Coins },
            ].map((m) => {
              const Icon = m.icon;
              const active = paymentMethod === m.id;
              return (
                <button
                  key={m.id}
                  type="button"
                  onClick={() => setPaymentMethod(m.id)}
                  className={`min-h-[44px] flex flex-col items-center justify-center gap-1 p-2 rounded-xl border text-xs font-bold transition-all ${
                    active
                      ? 'bg-brand-500/20 border-brand-400 text-brand-300 shadow-sm'
                      : 'bg-white/5 border-white/10 text-slate-400 hover:text-white'
                  }`}
                >
                  <Icon className="w-4 h-4" />
                  <span>{m.label}</span>
                </button>
              );
            })}
          </div>

          {(paymentMethod === 'bkash' || paymentMethod === 'nagad') && (
            <div>
              <label className="block text-xs font-semibold text-slate-300 mb-1.5">
                {paymentMethod === 'bkash' ? 'bKash' : 'Nagad'} Mobile Number *
              </label>
              <input
                type="text"
                value={mobileNumber}
                onChange={(e) => setMobileNumber(e.target.value)}
                placeholder="e.g. 01712345678"
                className="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl glass-input text-sm font-mono"
              />
            </div>
          )}

          {paymentMethod === 'bank' && (
            <div className="space-y-3">
              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">Account Holder Name *</label>
                <input
                  type="text"
                  value={accountHolderName}
                  onChange={(e) => setAccountHolderName(e.target.value)}
                  placeholder="Full Name"
                  className="w-full min-h-[44px] px-3.5 py-2 rounded-xl glass-input text-sm"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">Account Number *</label>
                <input
                  type="text"
                  value={accountNumber}
                  onChange={(e) => setAccountNumber(e.target.value)}
                  placeholder="Bank Account Number"
                  className="w-full min-h-[44px] px-3.5 py-2 rounded-xl glass-input text-sm font-mono"
                />
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-300 mb-1">Bank Name *</label>
                  <input
                    type="text"
                    value={bankName}
                    onChange={(e) => setBankName(e.target.value)}
                    placeholder="e.g. Dutch-Bangla Bank"
                    className="w-full min-h-[44px] px-3.5 py-2 rounded-xl glass-input text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-300 mb-1">Branch Name</label>
                  <input
                    type="text"
                    value={branchName}
                    onChange={(e) => setBranchName(e.target.value)}
                    placeholder="Optional"
                    className="w-full min-h-[44px] px-3.5 py-2 rounded-xl glass-input text-sm"
                  />
                </div>
              </div>
            </div>
          )}

          {paymentMethod === 'binance' && (
            <div className="space-y-3">
              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">Binance Pay ID</label>
                <input
                  type="text"
                  value={binanceId}
                  onChange={(e) => setBinanceId(e.target.value)}
                  placeholder="e.g. 123456789"
                  className="w-full min-h-[44px] px-3.5 py-2 rounded-xl glass-input text-sm font-mono"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-300 mb-1">USDT (TRC20) Address (Optional)</label>
                <input
                  type="text"
                  value={walletAddress}
                  onChange={(e) => setWalletAddress(e.target.value)}
                  placeholder="T..."
                  className="w-full min-h-[44px] px-3.5 py-2 rounded-xl glass-input text-xs font-mono"
                />
              </div>
            </div>
          )}

          <div className="pt-2 flex items-center justify-end gap-2">
            <button
              type="button"
              onClick={onClose}
              className="min-h-[44px] px-4 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-xs font-semibold text-slate-300"
            >
              Later
            </button>
            <button
              type="submit"
              disabled={saving}
              className="min-h-[44px] px-5 py-2 rounded-xl bg-gradient-to-r from-brand-400 to-cyan-400 text-slate-950 font-extrabold text-xs flex items-center gap-1.5 shadow-glow-emerald disabled:opacity-50"
            >
              <CheckCircle2 className="w-4 h-4" />
              <span>{saving ? 'Saving...' : 'Save Payment Method'}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
