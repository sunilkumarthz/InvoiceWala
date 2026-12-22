import React, { type ReactNode } from "react";
import { AlertCircle, X } from "lucide-react";
import type { OutboxItem } from "../../types/records";
import { formatShortDuration } from "../../services/timer-calculator.ts";

interface EntryDialogProps {
  icon: ReactNode;
  title: string;
  subtitle: string;
  onClose: () => void;
  footer: ReactNode;
  children: ReactNode;
}

/**
 * Dialog frame of the History actions on a rejected entry (Move, Discard). Its body does not scroll,
 * so the project list can open past its lower edge.
 */
export const EntryDialog: React.FC<EntryDialogProps> = ({ icon, title, subtitle, onClose, footer, children }) => (
  <div className="fixed inset-0 z-50 overflow-hidden bg-black/70 backdrop-blur-xs flex items-center justify-center p-4">
    <div
      role="dialog"
      aria-label={title}
      className="w-full max-w-lg flex flex-col bg-[#0D1424] border border-white/10 rounded-2xl shadow-2xl animate-in zoom-in-95 duration-200"
    >
      <div className="p-4 border-b border-white/[0.08] flex items-center justify-between bg-[#090E1A] rounded-t-2xl">
        <div className="flex items-center gap-2">
          <div className="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-500/20 flex items-center justify-center text-rose-400">
            {icon}
          </div>
          <div>
            <h2 className="text-sm font-bold text-white tracking-tight">{title}</h2>
            <p className="text-[11px] text-slate-400">{subtitle}</p>
          </div>
        </div>
        <button
          type="button"
          onClick={onClose}
          aria-label="Close"
          className="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-white/5 transition-colors"
        >
          <X className="w-4 h-4" />
        </button>
      </div>

      <div className="p-5 space-y-4">{children}</div>

      <div className="p-4 bg-[#090E1A] border-t border-white/[0.08] flex items-center justify-end gap-2 rounded-b-2xl">
        {footer}
      </div>
    </div>
  </div>
);

/** Why the server refused the entry, and the entry itself (task, start, time worked). */
export const RejectedEntrySummary: React.FC<{ item: OutboxItem }> = ({ item }) => {
  const start = new Date(item.payload.started_at);
  const startText = Number.isNaN(start.getTime())
    ? "No start time"
    : start.toLocaleString([], { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" });

  return (
    <>
      <div className="p-3 rounded-xl bg-rose-950/40 border border-rose-500/30 flex items-start gap-2.5">
        <AlertCircle className="w-4 h-4 text-rose-400 shrink-0 mt-0.5" />
        <p className="text-xs text-rose-200">
          <span className="font-semibold">Server said:</span> {item.last_error || "Rejected by the server."}
        </p>
      </div>

      <div className="p-3 rounded-xl bg-[#070B14] border border-white/[0.06] flex items-center justify-between gap-3">
        <div className="min-w-0 space-y-0.5">
          <p className="text-xs font-semibold text-white truncate">{item.payload.task || "General Task"}</p>
          <p className="text-[11px] text-slate-400 font-mono">{startText}</p>
          {item.payload.notes && <p className="text-[11px] text-slate-500 truncate">{item.payload.notes}</p>}
        </div>
        <span className="font-mono text-sm font-bold text-white shrink-0">
          {formatShortDuration(Math.max(0, Math.floor(item.payload.duration_seconds ?? 0)))}
        </span>
      </div>
    </>
  );
};

export const cancelButtonClass =
  "py-2 px-3.5 rounded-xl text-xs font-semibold text-slate-300 hover:text-white hover:bg-white/5 border border-white/10 transition-colors";
