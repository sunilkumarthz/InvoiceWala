import React, { useState, useEffect } from "react";
import { CheckCircle2, Clock, X, MessageSquare, AlertCircle } from "lucide-react";
import { TaskItem } from "../../types/records";

interface TaskCompletionModalProps {
  isOpen: boolean;
  task: TaskItem | null;
  sessionSeconds: number;
  onClose: () => void;
  onConfirm: (data: {
    status: "completed" | "in_progress";
    remark: string;
  }) => void;
}

export const TaskCompletionModal: React.FC<TaskCompletionModalProps> = ({
  isOpen,
  task,
  sessionSeconds,
  onClose,
  onConfirm,
}) => {
  const [remark, setRemark] = useState("");

  useEffect(() => {
    if (task) {
      setRemark(task.currentRemark || "");
    }
  }, [task, isOpen]);

  if (!isOpen || !task) return null;

  const formatSeconds = (secs: number) => {
    const h = Math.floor(secs / 3600);
    const m = Math.floor((secs % 3600) / 60);
    const s = secs % 60;
    if (h > 0) return `${h}h ${m}m ${s}s`;
    if (m > 0) return `${m}m ${s}s`;
    return `${s}s`;
  };

  const calculatedTotal = task.totalSeconds + sessionSeconds;

  return (
    <div className="fixed inset-0 z-50 overflow-hidden bg-black/70 backdrop-blur-xs flex items-center justify-center p-4">
      <div className="w-full max-w-md bg-[#0D1424] border border-white/10 rounded-2xl shadow-2xl overflow-hidden animate-in zoom-in-95 duration-200">
        {/* Header */}
        <div className="p-4 border-b border-white/[0.08] flex items-center justify-between bg-[#090E1A]">
          <div className="flex items-center gap-2">
            <div className="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400">
              <Clock className="w-4 h-4" />
            </div>
            <div>
              <h2 className="text-sm font-bold text-white tracking-tight">Work Session Finished</h2>
              <p className="text-[11px] text-slate-400">Review session time and task status</p>
            </div>
          </div>

          <button
            onClick={onClose}
            className="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-white/5 transition-colors"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Content Body */}
        <div className="p-5 space-y-4">
          {/* Task Info Pill */}
          <div className="p-3.5 rounded-xl bg-[#070B14] border border-white/[0.06] space-y-2">
            <div className="flex items-center justify-between text-xs">
              <span className="text-slate-400">Task Title:</span>
              <span className="font-semibold text-white truncate max-w-[240px]">{task.title}</span>
            </div>

            {task.totalSeconds > 0 && sessionSeconds > 0 ? (
              <>
                <div className="flex items-center justify-between text-xs pt-1 border-t border-white/[0.04]">
                  <span className="text-slate-400">Prior Intervals (Before Pause):</span>
                  <span className="font-mono text-slate-300">{formatSeconds(task.totalSeconds)}</span>
                </div>
                <div className="flex items-center justify-between text-xs">
                  <span className="text-slate-400">Resumed Interval:</span>
                  <span className="font-mono text-slate-300">{formatSeconds(sessionSeconds)}</span>
                </div>
              </>
            ) : null}

            <div className="flex items-center justify-between text-xs pt-1 border-t border-white/[0.04]">
              <span className="text-emerald-400 font-semibold">Combined Total Time:</span>
              <span className="font-mono font-bold text-emerald-400 text-sm">{formatSeconds(calculatedTotal)}</span>
            </div>
          </div>

          {/* Session Remark / Work Note */}
          <div>
            <label className="block text-xs font-semibold text-slate-300 mb-1.5 flex items-center justify-between">
              <span className="flex items-center gap-1.5">
                <MessageSquare className="w-3.5 h-3.5 text-slate-400" />
                Session Remark / Work Summary
              </span>
              {remark && (
                <button
                  type="button"
                  onClick={() => setRemark("")}
                  className="text-[10px] text-slate-500 hover:text-white transition-colors cursor-pointer"
                >
                  Clear
                </button>
              )}
            </label>
            <textarea
              rows={3}
              value={remark}
              onChange={(e) => setRemark(e.target.value)}
              placeholder="Aaj is session me kya kaam kiya? (e.g. Completed API integration, bug fixes...)"
              className="w-full px-3.5 py-2.5 bg-[#070B14] hover:bg-[#080E1B] border border-white/10 hover:border-white/20 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 rounded-xl text-xs text-white placeholder:text-slate-500 transition-all resize-none shadow-inner"
            />
          </div>

          {/* Question Prompt */}
          <div className="p-3 rounded-xl bg-slate-900/60 border border-white/5 flex items-start gap-2.5">
            <AlertCircle className="w-4 h-4 text-emerald-400 shrink-0 mt-0.5" />
            <p className="text-xs text-slate-300">
              <strong>Kya yeh task complete ho gaya hai</strong> ya abhi aage aur work hona baki hai?
            </p>
          </div>
        </div>

        {/* Decision Action Buttons */}
        <div className="p-4 bg-[#090E1A] border-t border-white/[0.08] grid grid-cols-2 gap-2.5">
          {/* In Progress button */}
          <button
            onClick={() =>
              onConfirm({
                status: "in_progress",
                remark: remark.trim() || "Work in progress",
              })
            }
            className="py-2.5 px-3 bg-amber-500/10 hover:bg-amber-500/20 text-amber-300 border border-amber-500/30 rounded-xl text-xs font-semibold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
          >
            <Clock className="w-3.5 h-3.5" />
            Abhi Aur Work Hona Hai
          </button>

          {/* Completed button */}
          <button
            onClick={() =>
              onConfirm({
                status: "completed",
                remark: remark.trim() || "Task completed",
              })
            }
            className="py-2.5 px-3 bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold rounded-xl text-xs flex items-center justify-center gap-1.5 transition-colors cursor-pointer shadow-sm"
          >
            <CheckCircle2 className="w-3.5 h-3.5 stroke-[2.5]" />
            Task Complete Ho Gaya
          </button>
        </div>
      </div>
    </div>
  );
};
