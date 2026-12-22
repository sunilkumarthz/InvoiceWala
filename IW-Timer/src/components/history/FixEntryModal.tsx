import React, { useState } from "react";
import { AlertCircle, CalendarRange, Info, Scissors, Trash2, Wrench, X } from "lucide-react";
import type { OutboxFix, OutboxItem } from "../../types/records";
import {
  buildOutboxFix,
  canSplit,
  crossesMidnight,
  editFromItem,
  editProblems,
  fromLocalInput,
  MAX_ENTRY_SECONDS,
  partProblem,
  splitByDay,
  splitInHalf,
  toLocalInput,
  totalSeconds,
  type EditPart,
  type EntryEdit,
} from "../../services/entry-fix.ts";
import { sessionEnd } from "../../services/sync-engine.ts";
import { formatShortDuration } from "../../services/timer-calculator.ts";

interface FixEntryModalProps {
  item: OutboxItem;
  onClose: () => void;
  /** Saves the corrected entry; rejects with the reason when it was not saved. */
  onSave: (fix: OutboxFix) => Promise<void>;
}

const fieldBase =
  "px-3 py-2 bg-[#070B14] hover:bg-[#0A1224] border border-white/10 hover:border-white/20 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 focus:outline-none rounded-xl text-xs text-white placeholder:text-slate-500 transition-all shadow-inner";
const fieldClass = `w-full ${fieldBase}`;

function partEnd(part: EditPart): string {
  if (!part.started_at || Number.isNaN(new Date(part.started_at).getTime())) return "–";
  return new Date(sessionEnd(part.started_at, part.duration_seconds)).toLocaleString([], {
    day: "numeric",
    month: "short",
    hour: "2-digit",
    minute: "2-digit",
  });
}

function wholeNumber(value: string): number {
  const parsed = Math.floor(Number(value));
  return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
}

/** Corrects or splits an entry the server rejected (e.g. a run over 24 hours), then it is sent again. */
export const FixEntryModal: React.FC<FixEntryModalProps> = ({ item, onClose, onSave }) => {
  const [edit, setEdit] = useState<EntryEdit>(() => editFromItem(item));
  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState<string | null>(null);

  const splittable = canSplit(item);
  const now = new Date();
  const problems = editProblems(edit, now);
  const tooLong = edit.parts.some((part) => part.duration_seconds > MAX_ENTRY_SECONDS);
  const total = totalSeconds(edit.parts);
  const originalTotal = Math.max(0, Math.floor(item.payload.duration_seconds ?? 0));

  const setParts = (parts: EditPart[]) => setEdit((current) => ({ ...current, parts }));
  const updatePart = (index: number, patch: Partial<EditPart>) =>
    setParts(edit.parts.map((part, i) => (i === index ? { ...part, ...patch } : part)));
  const replacePart = (index: number, parts: EditPart[]) =>
    setParts([...edit.parts.slice(0, index), ...parts, ...edit.parts.slice(index + 1)]);

  const handleSave = async () => {
    if (problems.length > 0 || saving) return;
    setSaving(true);
    setSaveError(null);
    try {
      await onSave(buildOutboxFix(item, edit, () => crypto.randomUUID()));
    } catch (err) {
      setSaveError(err instanceof Error ? err.message : String(err));
      setSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 overflow-hidden bg-black/70 backdrop-blur-xs flex items-center justify-center p-4">
      <div className="w-full max-w-lg max-h-full flex flex-col bg-[#0D1424] border border-white/10 rounded-2xl shadow-2xl overflow-hidden animate-in zoom-in-95 duration-200">
        {/* Header */}
        <div className="p-4 border-b border-white/[0.08] flex items-center justify-between bg-[#090E1A]">
          <div className="flex items-center gap-2">
            <div className="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-500/20 flex items-center justify-center text-rose-400">
              <Wrench className="w-4 h-4" />
            </div>
            <div>
              <h2 className="text-sm font-bold text-white tracking-tight">Fix Rejected Entry</h2>
              <p className="text-[11px] text-slate-400">Correct the times or split the entry, then it is sent again</p>
            </div>
          </div>
          <button
            onClick={onClose}
            className="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-white/5 transition-colors"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        <div className="p-5 space-y-4 overflow-y-auto">
          {/* Why the server refused it */}
          <div className="p-3 rounded-xl bg-rose-950/40 border border-rose-500/30 flex items-start gap-2.5">
            <AlertCircle className="w-4 h-4 text-rose-400 shrink-0 mt-0.5" />
            <div className="text-xs text-rose-200 space-y-1">
              <p>
                <span className="font-semibold">Server said:</span> {item.last_error || "Rejected by the server."}
              </p>
              {tooLong && (
                <p className="text-[11px] text-rose-300/80">
                  {splittable
                    ? "Shorten it to the time you really worked, or split it by day."
                    : "Shorten it to the time you really worked."}
                </p>
              )}
            </div>
          </div>

          {/* Task and notes, the same for every part */}
          <div className="space-y-3">
            <label className="block">
              <span className="block text-xs font-semibold text-slate-300 mb-1.5">Task</span>
              <input value={edit.task} onChange={(e) => setEdit({ ...edit, task: e.target.value })} className={fieldClass} />
            </label>
            <label className="block">
              <span className="block text-xs font-semibold text-slate-300 mb-1.5">Notes</span>
              <textarea
                rows={2}
                value={edit.notes}
                onChange={(e) => setEdit({ ...edit, notes: e.target.value })}
                className={`${fieldClass} resize-none`}
              />
            </label>
          </div>

          {/* Parts */}
          <div className="space-y-2">
            <div className="flex items-center justify-between">
              <span className="text-xs font-semibold text-slate-300">
                {edit.parts.length === 1 ? "Time" : `Parts (${edit.parts.length})`}
              </span>
              {splittable && (
                <button
                  type="button"
                  onClick={() => setParts(edit.parts.flatMap(splitByDay))}
                  disabled={!crossesMidnight(edit.parts)}
                  title="One part per calendar day"
                  className={`px-2.5 py-1 rounded-lg text-[11px] font-semibold flex items-center gap-1.5 transition-colors border disabled:opacity-40 disabled:cursor-not-allowed ${
                    tooLong
                      ? "bg-amber-500 hover:bg-amber-400 text-slate-950 border-amber-400"
                      : "bg-[#070B14] hover:border-emerald-500/40 text-slate-200 border-white/10"
                  }`}
                >
                  <CalendarRange className="w-3.5 h-3.5" />
                  Split by day
                </button>
              )}
            </div>

            {edit.parts.map((part, index) => {
              const problem = partProblem(part, now);
              const hours = Math.floor(part.duration_seconds / 3600);
              const minutes = Math.floor((part.duration_seconds % 3600) / 60);
              const setWorked = (h: number, m: number) => updatePart(index, { duration_seconds: h * 3600 + m * 60 });

              return (
                <div
                  key={index}
                  className={`p-3 rounded-xl bg-[#070B14] border space-y-2 ${problem ? "border-rose-500/50" : "border-white/[0.06]"}`}
                >
                  {(edit.parts.length > 1 || splittable) && (
                    <div className="flex items-center justify-between">
                      <span className="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">
                        {edit.parts.length > 1 ? `Part ${index + 1}` : "Whole entry"}
                      </span>
                      <div className="flex items-center gap-1">
                        {splittable && (
                          <button
                            type="button"
                            onClick={() => replacePart(index, splitInHalf(part))}
                            title="Split this part in two"
                            className="p-1 rounded-md text-slate-400 hover:text-white hover:bg-white/5 transition-colors"
                          >
                            <Scissors className="w-3.5 h-3.5" />
                          </button>
                        )}
                        {edit.parts.length > 1 && (
                          <button
                            type="button"
                            onClick={() => replacePart(index, [])}
                            title="Remove this part (its time is not sent)"
                            className="p-1 rounded-md text-slate-400 hover:text-rose-400 hover:bg-white/5 transition-colors"
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
                        )}
                      </div>
                    </div>
                  )}

                  <div className="grid grid-cols-[1fr_auto] gap-2">
                    <label className="block">
                      <span className="block text-[10px] text-slate-500 mb-1">Start</span>
                      <input
                        type="datetime-local"
                        value={toLocalInput(part.started_at)}
                        onChange={(e) => updatePart(index, { started_at: fromLocalInput(e.target.value) })}
                        className={`${fieldClass} scheme-dark font-mono`}
                      />
                    </label>
                    <div>
                      <span className="block text-[10px] text-slate-500 mb-1">Worked</span>
                      <div className="flex items-center gap-1 text-[11px] text-slate-400">
                        <input
                          type="number"
                          min={0}
                          value={hours}
                          onChange={(e) => setWorked(wholeNumber(e.target.value), minutes)}
                          aria-label="Hours worked"
                          className={`${fieldBase} w-16 font-mono text-right`}
                        />
                        h
                        <input
                          type="number"
                          min={0}
                          max={59}
                          value={minutes}
                          onChange={(e) => setWorked(hours, wholeNumber(e.target.value))}
                          aria-label="Minutes worked"
                          className={`${fieldBase} w-14 font-mono text-right`}
                        />
                        m
                      </div>
                    </div>
                  </div>

                  <p className="text-[10px] text-slate-500 font-mono">Ends {partEnd(part)}</p>
                </div>
              );
            })}

            {!splittable && (
              <p className="text-[11px] text-slate-400 flex items-start gap-1.5">
                <Info className="w-3.5 h-3.5 shrink-0 mt-0.5" />
                This entry comes from the old timer. It can be corrected, but not split.
              </p>
            )}
          </div>

          {(problems.length > 0 || saveError) && (
            <ul className="text-[11px] text-rose-400 space-y-0.5 list-disc pl-4">
              {problems.map((problem) => (
                <li key={problem}>{problem}</li>
              ))}
              {saveError && <li>Not saved: {saveError}</li>}
            </ul>
          )}
        </div>

        {/* Footer */}
        <div className="p-4 bg-[#090E1A] border-t border-white/[0.08] flex items-center justify-between gap-3">
          <span className="text-[11px] text-slate-400 font-mono">
            Total {formatShortDuration(total)}
            {total !== originalTotal && <span className="text-slate-500"> · was {formatShortDuration(originalTotal)}</span>}
          </span>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={onClose}
              className="py-2 px-3.5 rounded-xl text-xs font-semibold text-slate-300 hover:text-white hover:bg-white/5 border border-white/10 transition-colors"
            >
              Cancel
            </button>
            <button
              type="button"
              onClick={handleSave}
              disabled={problems.length > 0 || saving}
              className="py-2 px-3.5 bg-emerald-500 hover:bg-emerald-400 disabled:opacity-40 disabled:cursor-not-allowed text-slate-950 font-bold rounded-xl text-xs transition-colors shadow-sm"
            >
              {saving ? "Saving…" : "Save & Sync"}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};
