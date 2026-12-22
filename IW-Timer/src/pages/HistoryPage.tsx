import { useState } from "react";
import { useTimeEntries } from "../hooks/useTimeEntries";
import { useTimerStore } from "../hooks/useTimerStore";
import { describeSync } from "../services/sync-engine.ts";
import { DiscardEntryModal } from "../components/history/DiscardEntryModal";
import { FixEntryModal } from "../components/history/FixEntryModal";
import { MoveEntryModal } from "../components/history/MoveEntryModal";
import {
  History,
  RefreshCw,
  CheckCircle2,
  Clock,
  Calendar,
  Check,
  AlertCircle,
  Wrench,
  FolderInput,
  Trash2,
} from "lucide-react";
import type { OutboxDiscard, OutboxFix, OutboxItem, OutboxMove, TimeEntryRecord } from "../types/records";

type HistoryEntry = TimeEntryRecord & { sync_error?: string | null; rejected?: boolean; outbox?: OutboxItem };

/** What can be done with an entry the server rejected. */
type EntryAction = "fix" | "move" | "discard";

const actionButton =
  "px-2 py-0.5 rounded-md border text-[10px] font-semibold flex items-center gap-1 transition-colors cursor-pointer";

/** Fix, Move and Discard on a rejected entry. */
const RejectedEntryActions = ({
  item,
  onOpen,
}: {
  item: OutboxItem;
  onOpen: (action: EntryAction, item: OutboxItem) => void;
}) => (
  <div className="mt-1.5 flex items-center justify-end gap-1">
    <button
      onClick={() => onOpen("fix", item)}
      title="Correct the times or split the entry, then send it again"
      className={`${actionButton} border-rose-500/40 hover:bg-rose-500/10 text-rose-300`}
    >
      <Wrench className="w-3 h-3" />
      Fix
    </button>
    <button
      onClick={() => onOpen("move", item)}
      title="Book it under another project, then send it again"
      className={`${actionButton} border-rose-500/40 hover:bg-rose-500/10 text-rose-300`}
    >
      <FolderInput className="w-3 h-3" />
      Move
    </button>
    <button
      onClick={() => onOpen("discard", item)}
      title="Do not send this entry"
      className={`${actionButton} border-white/10 hover:border-rose-500/40 hover:bg-rose-500/10 text-slate-400 hover:text-rose-300`}
    >
      <Trash2 className="w-3 h-3" />
      Discard
    </button>
  </div>
);

export const HistoryPage = () => {
  const { data: entries = [], isLoading, isError, error, refetch, isFetching } = useTimeEntries();
  const { snapshot, fixEntry, moveEntry, discardEntry, syncNow, syncing, lastSync } = useTimerStore();
  const [syncFeedback, setSyncFeedback] = useState<{ text: string; ok: boolean } | null>(null);
  /** The rejected entry open in the Fix, Move or Discard dialog. */
  const [opened, setOpened] = useState<{ action: EntryAction; item: OutboxItem } | null>(null);
  const openAction = (action: EntryAction, item: OutboxItem) => setOpened({ action, item });
  const closeAction = () => setOpened(null);

  // Entries not confirmed by the server yet, from the desktop store's outbox
  const localEntries: HistoryEntry[] = snapshot.outbox.map((item) => ({
    ...item.payload,
    is_synced: false,
    sync_error: item.last_error,
    rejected: item.rejected,
    outbox: item,
  }));
  const pendingUuids = new Set(localEntries.map((e) => e.uuid.toLowerCase()));

  const formatDuration = (secs: number) => {
    const h = Math.floor(secs / 3600);
    const m = Math.floor((secs % 3600) / 60);
    const s = secs % 60;
    if (h > 0) return `${h}h ${m}m`;
    return `${m}m ${s}s`;
  };

  const showFeedback = (feedback: { text: string; ok: boolean }) => {
    setSyncFeedback(feedback);
    setTimeout(() => setSyncFeedback(null), 6000);
  };

  const handleManualSync = async () => {
    const summary = await syncNow();
    void refetch();
    showFeedback({
      text: describeSync(summary),
      ok: summary !== null && !summary.error && summary.rejected === 0 && summary.failed === 0,
    });
  };

  // A corrected or moved entry is saved on this computer first, then sent right away.
  const handleFixSave = async (fix: OutboxFix) => {
    await fixEntry(fix);
    closeAction();
    await handleManualSync();
  };

  const handleMoveSave = async (change: OutboxMove) => {
    await moveEntry(change);
    closeAction();
    await handleManualSync();
  };

  // A discarded entry is never sent, so there is nothing to sync.
  const handleDiscard = async (change: OutboxDiscard) => {
    await discardEntry(change);
    closeAction();
    showFeedback({ text: "Entry discarded. It will not be sent.", ok: true });
  };

  // Combine local and remote entries (a local copy waiting to be re-sent replaces the server one)
  const allEntries: HistoryEntry[] = [
    ...localEntries,
    ...entries.filter((e) => !pendingUuids.has(e.uuid.toLowerCase())),
  ];

  const totalSecondsToday = allEntries
    .filter((e) => {
      const entryDate = new Date(e.started_at).toDateString();
      const todayDate = new Date().toDateString();
      return entryDate === todayDate;
    })
    .reduce((acc, curr) => acc + (curr.duration_seconds || 0), 0);

  const lastError = lastSync?.summary.error ?? null;

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-xl font-bold text-white tracking-tight">Time Tracking History</h1>
          <p className="text-xs text-slate-400">
            Recorded work logs synchronized with InvoiceWala
          </p>
        </div>

        <div className="flex items-center gap-2">
          {syncFeedback && (
            <span
              className={`text-xs font-medium mr-2 animate-in fade-in ${
                syncFeedback.ok ? "text-emerald-400" : "text-amber-400"
              }`}
            >
              {syncFeedback.text}
            </span>
          )}

          <button
            onClick={handleManualSync}
            disabled={isFetching || syncing}
            className="px-3.5 py-1.5 bg-[#0D1424] border border-white/10 hover:border-emerald-500/40 rounded-lg text-xs font-semibold text-white flex items-center gap-1.5 transition-colors"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${isFetching || syncing ? "animate-spin text-emerald-400" : ""}`} />
            Sync Now {localEntries.length > 0 && `(${localEntries.length} pending)`}
          </button>
        </div>
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="p-4 rounded-xl bg-[#0D1424] border border-white/[0.08]">
          <span className="text-[11px] font-semibold text-slate-400 uppercase">Today's Total</span>
          <p className="text-2xl font-mono font-bold text-white mt-1">
            {formatDuration(totalSecondsToday)}
          </p>
        </div>
        <div className="p-4 rounded-xl bg-[#0D1424] border border-white/[0.08]">
          <span className="text-[11px] font-semibold text-slate-400 uppercase">Total Logged Sessions</span>
          <p className="text-2xl font-mono font-bold text-emerald-400 mt-1">
            {allEntries.length}
          </p>
        </div>
        <div className="p-4 rounded-xl bg-[#0D1424] border border-white/[0.08]">
          <span className="text-[11px] font-semibold text-slate-400 uppercase">Cloud Sync Status</span>
          <p className="text-sm font-semibold text-white mt-2 flex items-center gap-1.5">
            {localEntries.length === 0 ? (
              <span className="text-emerald-400 flex items-center gap-1">
                <Check className="w-4 h-4" /> 100% Synced
              </span>
            ) : (
              <span className="text-amber-400 flex items-center gap-1">
                <AlertCircle className="w-4 h-4" /> {localEntries.length} Offline
              </span>
            )}
          </p>
          <p className="text-[10px] text-slate-500 mt-1" title={lastError ?? undefined}>
            {lastSync
              ? `Last sync ${new Date(lastSync.at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })}${
                  lastError ? " · server not reachable" : ""
                } · retried every 5 min`
              : "Sync runs at startup and every 5 min"}
          </p>
        </div>
      </div>

      {/* Entries List */}
      <div className="rounded-xl border border-white/[0.08] bg-[#0D1424] overflow-hidden">
        <div className="p-4 border-b border-white/[0.08] flex items-center justify-between">
          <h2 className="text-xs font-bold uppercase tracking-wider text-slate-300">
            Recent Work Entries
          </h2>
        </div>

        <div className="divide-y divide-white/[0.06]">
          {isLoading ? (
            Array.from({ length: 4 }).map((_, i) => (
              <div key={i} className="p-4 animate-pulse flex items-center justify-between">
                <div className="space-y-2">
                  <div className="h-4 bg-white/10 rounded w-48" />
                  <div className="h-3 bg-white/10 rounded w-24" />
                </div>
                <div className="h-5 bg-white/10 rounded w-16" />
              </div>
            ))
          ) : isError ? (
            <div className="p-8 text-center text-xs text-rose-400">
              Error fetching time entries: {(error as Error).message}
            </div>
          ) : allEntries.length > 0 ? (
            allEntries.map((entry, idx) => (
              <div
                key={entry.uuid || idx}
                className="p-4 flex items-center justify-between hover:bg-white/[0.02] transition-colors"
              >
                <div className="space-y-1">
                  <div className="flex items-center gap-2">
                    <span className="text-xs font-mono font-bold text-emerald-400 bg-emerald-950/60 border border-emerald-500/20 px-2 py-0.5 rounded">
                      {entry.project?.code || "TASK"}
                    </span>
                    <span className="text-xs font-semibold text-white">
                      {entry.task || entry.notes || "General Task"}
                    </span>
                    {entry.billable && (
                      <span className="text-[10px] text-emerald-400/80 font-medium px-1.5 py-0.2 rounded bg-emerald-950/40">
                        Billable
                      </span>
                    )}
                  </div>

                  <div className="text-[11px] text-slate-400 flex items-center gap-3">
                    <span className="flex items-center gap-1 font-mono">
                      <Calendar className="w-3 h-3 text-slate-500" />
                      {new Date(entry.started_at).toLocaleDateString()}
                    </span>
                    <span className="flex items-center gap-1 font-mono">
                      <Clock className="w-3 h-3 text-slate-500" />
                      {new Date(entry.started_at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" })}
                    </span>
                  </div>

                  {entry.sync_error && (
                    <p className={`text-[11px] ${entry.rejected ? "text-rose-400" : "text-amber-400/80"}`}>
                      {entry.rejected ? "Rejected: " : "Not sent: "}
                      {entry.sync_error}
                    </p>
                  )}
                </div>

                <div className="text-right">
                  <span className="font-mono text-sm font-bold text-white block">
                    {formatDuration(entry.duration_seconds)}
                  </span>
                  <span className="text-[10px] text-slate-500 flex items-center justify-end gap-1 mt-0.5">
                    {entry.is_synced !== false ? (
                      <CheckCircle2 className="w-3 h-3 text-emerald-400" />
                    ) : entry.rejected ? (
                      <span className="text-rose-400">● Rejected</span>
                    ) : (
                      <span className="text-amber-400">● Local</span>
                    )}
                  </span>
                  {entry.rejected && entry.outbox && <RejectedEntryActions item={entry.outbox} onOpen={openAction} />}
                </div>
              </div>
            ))
          ) : (
            <div className="p-12 text-center text-slate-500">
              <History className="w-8 h-8 mx-auto mb-2 opacity-40" />
              <p className="text-xs">No time tracking sessions recorded yet.</p>
              <p className="text-[11px] text-slate-600 mt-0.5">Use the Timer tab to start tracking!</p>
            </div>
          )}
        </div>
      </div>

      {opened?.action === "fix" && (
        <FixEntryModal key={opened.item.id} item={opened.item} onClose={closeAction} onSave={handleFixSave} />
      )}
      {opened?.action === "move" && (
        <MoveEntryModal
          key={opened.item.id}
          item={opened.item}
          tasks={snapshot.tasks}
          onClose={closeAction}
          onSave={handleMoveSave}
        />
      )}
      {opened?.action === "discard" && (
        <DiscardEntryModal key={opened.item.id} item={opened.item} onClose={closeAction} onDiscard={handleDiscard} />
      )}
    </div>
  );
};
