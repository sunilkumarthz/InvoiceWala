import React, { useEffect, useState } from "react";
import { getCurrentWindow } from "@tauri-apps/api/window";
import { invoke } from "@tauri-apps/api/core";
import { Minus, Square, Copy, X, Pin, Clock } from "lucide-react";
import { ServerHealth } from "../../hooks/useServerHealth";

interface TitleBarProps {
  serverStatus?: ServerHealth;
}

export const TitleBar: React.FC<TitleBarProps> = ({ serverStatus }) => {
  const [isMaximized, setIsMaximized] = useState(false);
  const [isPinned, setIsPinned] = useState(false);

  useEffect(() => {
    let unlisten: (() => void) | undefined;
    const checkState = async () => {
      try {
        const appWindow = getCurrentWindow();
        if (appWindow) {
          setIsMaximized(await appWindow.isMaximized());
          unlisten = await appWindow.onResized(async () => {
            setIsMaximized(await appWindow.isMaximized());
          });
        }
      } catch {
        // Dev fallback
      }
    };
    checkState();
    return () => {
      if (unlisten) unlisten();
    };
  }, []);

  const handleMinimize = async () => {
    try {
      await getCurrentWindow().minimize();
    } catch (err) {
      console.warn("Minimize unavailable outside Tauri", err);
    }
  };

  const handleToggleMaximize = async () => {
    try {
      const win = getCurrentWindow();
      await win.toggleMaximize();
      setIsMaximized(await win.isMaximized());
    } catch (err) {
      console.warn("Maximize unavailable outside Tauri", err);
    }
  };

  const handleClose = async () => {
    try {
      await getCurrentWindow().close();
    } catch (err) {
      console.warn("Close unavailable outside Tauri", err);
    }
  };

  const handleTogglePin = async () => {
    const nextState = !isPinned;
    try {
      await invoke("set_always_on_top", { enabled: nextState });
      setIsPinned(nextState);
    } catch {
      setIsPinned(nextState);
    }
  };

  return (
    <header
      data-tauri-drag-region
      className="h-10 w-full flex items-center justify-between bg-[#070B14] border-b border-white/[0.08] select-none text-xs fixed top-0 left-0 right-0 z-50 px-2"
    >
      {/* Brand & Connection State */}
      <div data-tauri-drag-region className="flex items-center gap-2.5 px-2 h-full flex-1">
        <div className="w-5 h-5 rounded-md bg-gradient-to-br from-emerald-400 to-teal-600 flex items-center justify-center text-slate-950 font-bold shadow-sm">
          <Clock className="w-3.5 h-3.5 stroke-[2.4]" />
        </div>
        <span className="font-bold text-white tracking-tight">InvoiceWala</span>

        {serverStatus && (
          <div
            title={serverStatus.message}
            className="flex items-center gap-1.5 ml-4 px-2 py-0.5 rounded-full bg-slate-900 border border-white/10 text-[11px]"
          >
            <span
              className={`w-1.5 h-1.5 rounded-full ${
                serverStatus.ok ? "bg-emerald-400 animate-pulse" : "bg-rose-500"
              }`}
            />
            <span className="text-slate-400 font-mono">
              {serverStatus.label}
            </span>
          </div>
        )}
      </div>

      {/* Windows Controls */}
      <div className="flex items-center h-full">
        {/* Pin to top */}
        <button
          onClick={handleTogglePin}
          title={isPinned ? "Unpin window" : "Always on top"}
          className={`h-full w-9 flex items-center justify-center transition-colors ${
            isPinned ? "text-emerald-400 bg-white/5" : "text-slate-400 hover:text-white hover:bg-white/5"
          }`}
        >
          <Pin className={`w-3.5 h-3.5 ${isPinned ? "rotate-45" : ""}`} />
        </button>

        {/* Minimize */}
        <button
          onClick={handleMinimize}
          aria-label="Minimize"
          className="h-full w-10 flex items-center justify-center text-slate-400 hover:text-white hover:bg-white/5 transition-colors"
        >
          <Minus className="w-3.5 h-3.5" />
        </button>

        {/* Maximize */}
        <button
          onClick={handleToggleMaximize}
          aria-label={isMaximized ? "Restore" : "Maximize"}
          className="h-full w-10 flex items-center justify-center text-slate-400 hover:text-white hover:bg-white/5 transition-colors"
        >
          {isMaximized ? <Copy className="w-3 h-3 rotate-180" /> : <Square className="w-3 h-3" />}
        </button>

        {/* Close */}
        <button
          onClick={handleClose}
          aria-label="Close to tray"
          title="Close to tray (InvoiceWala keeps running)"
          className="h-full w-11 flex items-center justify-center text-slate-400 hover:text-white hover:bg-rose-600 transition-colors"
        >
          <X className="w-4 h-4" />
        </button>
      </div>
    </header>
  );
};
