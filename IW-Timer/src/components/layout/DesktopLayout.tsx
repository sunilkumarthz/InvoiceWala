import React, { useState } from "react";
import {
  Timer,
  History,
  FileText,
  FolderKanban,
  Settings,
  ChevronLeft,
  ChevronRight,
  Sun,
  Moon,
} from "lucide-react";
import { TitleBar } from "./TitleBar";
import { ServerHealth } from "../../hooks/useServerHealth";

export type TabType = "timer" | "history" | "invoices" | "projects" | "settings";

interface DesktopLayoutProps {
  children: React.ReactNode;
  activeTab: TabType;
  onTabChange: (tab: TabType) => void;
  serverStatus?: ServerHealth;
}

export const DesktopLayout: React.FC<DesktopLayoutProps> = ({
  children,
  activeTab,
  onTabChange,
  serverStatus,
}) => {
  const [collapsed, setCollapsed] = useState(false);
  const [theme, setTheme] = useState<"dark" | "light">("dark");

  const toggleTheme = () => {
    const next = theme === "dark" ? "light" : "dark";
    setTheme(next);
    document.documentElement.classList.toggle("dark", next === "dark");
  };

  const navItems = [
    { id: "timer" as const, label: "Time Tracker", icon: Timer },
    { id: "history" as const, label: "Work Logs / History", icon: History },
    { id: "invoices" as const, label: "Invoices", icon: FileText },
    { id: "projects" as const, label: "Projects & Clients", icon: FolderKanban },
    { id: "settings" as const, label: "App Settings", icon: Settings },
  ];

  return (
    <div className={`h-screen flex flex-col ${theme === "dark" ? "dark bg-[#070B14] text-slate-100" : "bg-slate-50 text-slate-900"}`}>
      <TitleBar serverStatus={serverStatus} />

      {/* Main Desktop Container (Offset 40px for frameless titlebar) */}
      <div className="flex flex-1 pt-10 overflow-hidden">
        {/* Collapsible Sidebar */}
        <aside
          className={`border-r border-white/[0.08] dark:border-white/[0.08] bg-[#0A0F1D] dark:bg-[#0A0F1D] flex flex-col justify-between transition-all duration-200 select-none ${
            collapsed ? "w-16" : "w-60"
          }`}
        >
          <div>
            {/* Collapse toggle */}
            <div className="p-3 border-b border-white/[0.06] flex justify-end">
              <button
                onClick={() => setCollapsed(!collapsed)}
                className="p-1 rounded-md text-slate-400 hover:text-white hover:bg-white/5 transition-colors cursor-pointer"
                title={collapsed ? "Expand sidebar" : "Collapse sidebar"}
              >
                {collapsed ? <ChevronRight className="w-4 h-4" /> : <ChevronLeft className="w-4 h-4" />}
              </button>
            </div>

            {/* Navigation links */}
            <nav className="p-2 space-y-1">
              {navItems.map((item) => {
                const isActive = activeTab === item.id;
                return (
                  <button
                    key={item.id}
                    onClick={() => onTabChange(item.id)}
                    className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-xs font-semibold tracking-wide transition-all cursor-pointer ${
                      isActive
                        ? "bg-emerald-500/10 text-emerald-400 border border-emerald-500/30 shadow-sm"
                        : "text-slate-400 hover:text-slate-200 hover:bg-white/5"
                    }`}
                  >
                    <item.icon className="w-4 h-4 shrink-0" />
                    {!collapsed && <span className="truncate">{item.label}</span>}
                  </button>
                );
              })}
            </nav>
          </div>

          {/* Bottom actions */}
          <div className="p-2 border-t border-white/[0.06] space-y-1">
            <button
              onClick={toggleTheme}
              className="w-full flex items-center gap-3 px-3 py-2 rounded-lg text-xs text-slate-400 hover:text-white hover:bg-white/5 transition-colors cursor-pointer"
            >
              {theme === "dark" ? <Sun className="w-4 h-4" /> : <Moon className="w-4 h-4" />}
              {!collapsed && <span>{theme === "dark" ? "Light Mode" : "Dark Mode"}</span>}
            </button>
          </div>
        </aside>

        {/* Workspace View */}
        <main className="flex-1 overflow-y-auto bg-[#070B14] p-6">
          {children}
        </main>
      </div>
    </div>
  );
};
