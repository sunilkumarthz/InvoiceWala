import { Activity, AlertTriangle } from "lucide-react";
import { useIdleAutoPause } from "../../hooks/useIdleAutoPause";

/** Auto-pause and welcome-back banners, shown above every tab. */
export const IdleBanner = () => {
  const { isAutoPaused, idleSeconds, resumeNow, resumedNotice } = useIdleAutoPause();

  if (isAutoPaused) {
    return (
      <div className="mb-6 p-4 bg-amber-950/80 border border-amber-500/50 rounded-2xl text-xs text-amber-200 flex items-center justify-between gap-3 animate-in fade-in slide-in-from-top-2 duration-300 shadow-xl">
        <div className="flex items-center gap-3">
          <div className="w-8 h-8 rounded-xl bg-amber-500/20 border border-amber-500/30 flex items-center justify-center text-amber-400 shrink-0">
            <AlertTriangle className="w-4 h-4" />
          </div>
          <div>
            <h4 className="font-bold text-white text-xs">Auto-Paused (No Keyboard/Mouse Activity Detected)</h4>
            <p className="text-[11px] text-amber-300/80 mt-0.5">
              Tracker has paused due to inactivity ({Math.floor(idleSeconds / 60)}m idle). Move your mouse or
              press any key to resume automatically.
            </p>
          </div>
        </div>
        <button
          onClick={resumeNow}
          className="px-3.5 py-1.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl text-xs transition-colors shrink-0 cursor-pointer shadow-sm"
        >
          Resume Now
        </button>
      </div>
    );
  }

  if (resumedNotice) {
    return (
      <div className="mb-6 p-3.5 bg-[#0D1424] border border-emerald-500/30 rounded-xl text-xs text-emerald-300 flex items-center gap-2 animate-in fade-in duration-200 shadow-md">
        <Activity className="w-4 h-4 text-emerald-400 shrink-0 animate-pulse" />
        <span>{resumedNotice}</span>
      </div>
    );
  }

  return null;
};
