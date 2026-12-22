import React, { useState, useEffect } from "react";
import { AuthService } from "../services/auth-service";
import { useServerHealth } from "../hooks/useServerHealth";
import { NotificationService } from "../services/notification-service";
import { DEFAULT_SERVER_URL, normalizeServerUrl } from "../services/server-check";
import { CustomDropdown } from "../components/ui/CustomDropdown";
import { ModernInput } from "../components/ui/ModernInput";
import {
  Key,
  Globe,
  CheckCircle2,
  XCircle,
  RefreshCw,
  Clock,
  Bell,
  Volume2,
} from "lucide-react";

export const SettingsPage: React.FC = () => {
  const [url, setUrl] = useState("");
  const [token, setToken] = useState("");
  const [saved, setSaved] = useState(false);
  const [urlError, setUrlError] = useState<string | null>(null);
  const [tokenError, setTokenError] = useState<string | null>(null);

  // Inactivity settings
  const [idleTimeout, setIdleTimeout] = useState("10");
  const [deductIdle, setDeductIdle] = useState(true);
  const [notifyTestSent, setNotifyTestSent] = useState(false);

  const { data: health, refetch, isFetching } = useServerHealth();

  useEffect(() => {
    const load = async () => {
      setUrl(await AuthService.getBaseUrl());
      setToken(await AuthService.getToken());
      setIdleTimeout(localStorage.getItem("idle_timeout_minutes") || "10");
      setDeductIdle(localStorage.getItem("deduct_idle_time") !== "false");
    };
    load();
  }, []);

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    const address = normalizeServerUrl(url);
    const apiToken = token.trim();
    setUrlError(address.ok ? null : address.error);
    setTokenError(apiToken ? null : "Paste the API token from the Account page of InvoiceWala.");
    if (!address.ok || !apiToken) return;

    setUrl(address.url);
    setToken(apiToken);
    await AuthService.setBaseUrl(address.url);
    await AuthService.setToken(apiToken);
    localStorage.setItem("idle_timeout_minutes", idleTimeout);
    localStorage.setItem("deduct_idle_time", deductIdle ? "true" : "false");

    setSaved(true);
    refetch();
    setTimeout(() => setSaved(false), 3000);
  };

  const handleTestNotification = async () => {
    await NotificationService.notify(
      "InvoiceWala Test",
      "Desktop notification & sound are working properly!"
    );
    setNotifyTestSent(true);
    setTimeout(() => setNotifyTestSent(false), 3000);
  };

  const urlCheck = normalizeServerUrl(url);
  const urlWarning = urlCheck.ok ? urlCheck.warning : null;

  const idleOptions = [
    { value: "10", label: "10 Minutes (Recommended)", badge: "Default" },
    { value: "5", label: "5 Minutes" },
    { value: "15", label: "15 Minutes" },
    { value: "20", label: "20 Minutes" },
    { value: "30", label: "30 Minutes" },
    { value: "0", label: "Disabled (Never Auto-Pause)" },
  ];

  return (
    <div className="max-w-2xl space-y-6">
      <div>
        <h1 className="text-xl font-bold text-white tracking-tight">Desktop Settings</h1>
        <p className="text-xs text-slate-400">Configure connection, idle auto-pause, and preferences</p>
      </div>

      {/* Server Status Banner */}
      <div className="p-4 rounded-2xl bg-[#0D1424] border border-white/[0.08] flex items-center justify-between shadow-sm">
        <div className="flex items-center gap-3">
          {health?.ok ? (
            <div className="w-9 h-9 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400">
              <CheckCircle2 className="w-5 h-5" />
            </div>
          ) : (
            <div className="w-9 h-9 rounded-xl bg-rose-500/10 border border-rose-500/20 flex items-center justify-center text-rose-400">
              <XCircle className="w-5 h-5" />
            </div>
          )}
          <div>
            <p className="text-xs font-bold text-white">
              API Status: {!health ? "Checking…" : health.ok ? "Connected & Authorized" : health.label}
            </p>
            <p className="text-[11px] text-slate-400">
              {health?.ok ? `Latency: ${health.latency_ms}ms · ${health.message}` : health?.message ?? "Checking the server…"}
            </p>
          </div>
        </div>

        <button
          onClick={() => refetch()}
          disabled={isFetching}
          className="p-2 border border-white/10 rounded-xl hover:bg-white/5 text-slate-400 hover:text-white transition-colors cursor-pointer"
          title="Re-check connection"
        >
          <RefreshCw className={`w-4 h-4 ${isFetching ? "animate-spin text-emerald-400" : ""}`} />
        </button>
      </div>

      {/* Settings Form */}
      <form onSubmit={handleSave} noValidate className="space-y-6">
        {/* Connection Credentials */}
        <div className="p-5 rounded-2xl bg-[#0D1424] border border-white/[0.08] space-y-4 shadow-sm">
          <h2 className="text-xs font-bold text-white uppercase tracking-wider flex items-center gap-2">
            <Globe className="w-4 h-4 text-emerald-400" />
            API Connection
          </h2>

          <div className="space-y-4">
            <ModernInput
              label="Server Base URL"
              icon={<Globe className="w-3.5 h-3.5" />}
              type="url"
              required
              value={url}
              onChange={(e) => {
                setUrl(e.target.value);
                setUrlError(null);
              }}
              placeholder={DEFAULT_SERVER_URL}
              clearable
              onClear={() => {
                setUrl("");
                setUrlError(null);
              }}
              error={urlError ?? undefined}
              hint="Local: http://localhost:8000 · Live: https://your-domain.com"
              className="font-mono"
            />
            {urlWarning && !urlError && (
              <p className="text-[11px] text-amber-400 -mt-2">{urlWarning}</p>
            )}

            <ModernInput
              label="Personal Access Token (Bearer)"
              icon={<Key className="w-3.5 h-3.5" />}
              type="password"
              required
              value={token}
              onChange={(e) => {
                setToken(e.target.value);
                setTokenError(null);
              }}
              placeholder="iwt_..."
              error={tokenError ?? undefined}
              hint="Obtain token from your InvoiceWala web app (Account Settings > API Access)."
              className="font-mono"
            />
          </div>
        </div>

        {/* Inactivity & Auto-Pause Settings */}
        <div className="p-5 rounded-2xl bg-[#0D1424] border border-white/[0.08] space-y-4 shadow-sm">
          <div className="flex items-center justify-between">
            <h2 className="text-xs font-bold text-white uppercase tracking-wider flex items-center gap-2">
              <Clock className="w-4 h-4 text-amber-400" />
              Inactivity &amp; Auto-Pause (Keyboard / Mouse)
            </h2>
            <span className="text-[10px] font-mono text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 px-2 py-0.5 rounded-full">
              System-Wide Detection
            </span>
          </div>

          <p className="text-xs text-slate-400">
            Agar specified time tak computer par koi keyboard ya mouse activity nahi hoti hai, to time tracker automatically pause ho jayega aur notification bhejega. Wapas keyboard ya mouse use karte hi tracker resume ho jayega.
          </p>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
            {/* Custom Dropdown for Idle Timeout */}
            <div>
              <label className="block text-xs font-semibold text-slate-300 mb-1.5 flex items-center justify-between">
                <span>Inactivity Threshold</span>
                <span className="text-[10px] text-slate-500">Custom Dropdown</span>
              </label>
              <CustomDropdown
                value={idleTimeout}
                onChange={setIdleTimeout}
                options={idleOptions}
                icon={<Clock className="w-3.5 h-3.5 text-amber-400" />}
              />
            </div>

            {/* Test Notification Action */}
            <div>
              <label className="block text-xs font-semibold text-slate-300 mb-1.5">
                Notification &amp; Chime Test
              </label>
              <button
                type="button"
                onClick={handleTestNotification}
                className="w-full px-3.5 py-2.5 bg-[#070B14] hover:bg-[#0A1224] border border-white/10 hover:border-emerald-500/30 rounded-xl text-xs font-semibold text-slate-200 flex items-center justify-center gap-2 transition-all cursor-pointer shadow-inner"
              >
                <Bell className="w-3.5 h-3.5 text-emerald-400" />
                <span>{notifyTestSent ? "Notification Sent! ✓" : "Test Windows Toast & Sound"}</span>
              </button>
            </div>
          </div>

          {/* Deduct Idle Time Checkbox */}
          <div className="pt-2 border-t border-white/[0.06] flex items-center justify-between">
            <div className="flex items-start gap-2.5">
              <input
                id="deduct-idle"
                type="checkbox"
                checked={deductIdle}
                onChange={(e) => setDeductIdle(e.target.checked)}
                className="mt-0.5 rounded bg-[#070B14] border-white/20 text-emerald-500 focus:ring-emerald-500/20 cursor-pointer"
              />
              <label htmlFor="deduct-idle" className="text-xs text-slate-300 cursor-pointer select-none">
                <span className="font-semibold block text-white">Deduct Inactive Period on Auto-Pause</span>
                <span className="text-[11px] text-slate-400">
                  Jab 10 min inactivity par pause hoga, to wo idle 10 minutes session duration se deduct ho jayenge taaki inaccurate time bill na ho.
                </span>
              </label>
            </div>
          </div>
        </div>

        {/* Form Actions */}
        <div className="flex items-center justify-between pt-2">
          {saved ? (
            <span className="text-xs text-emerald-400 font-semibold flex items-center gap-1.5 animate-in fade-in">
              <CheckCircle2 className="w-4 h-4" /> Settings saved successfully!
            </span>
          ) : (
            <span className="text-xs text-slate-500 flex items-center gap-1.5">
              <Volume2 className="w-3.5 h-3.5" /> Changes take effect immediately
            </span>
          )}

          <button
            type="submit"
            className="px-5 py-2.5 bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold rounded-xl text-xs transition-colors cursor-pointer shadow-sm hover:shadow-emerald-500/20"
          >
            Save All Settings
          </button>
        </div>
      </form>
    </div>
  );
};
