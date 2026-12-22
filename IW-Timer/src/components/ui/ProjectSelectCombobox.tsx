import React, { useState, useRef, useEffect } from "react";
import { Briefcase, ChevronDown, Check, Search, X, DollarSign } from "lucide-react";
import { ProjectRecord } from "../../types/records";

interface ProjectSelectComboboxProps {
  projects: ProjectRecord[];
  selectedProjectId: number | "";
  onSelect: (projectId: number) => void;
  isLoading?: boolean;
}

export const ProjectSelectCombobox: React.FC<ProjectSelectComboboxProps> = ({
  projects,
  selectedProjectId,
  onSelect,
  isLoading = false,
}) => {
  const [isOpen, setIsOpen] = useState(false);
  const [search, setSearch] = useState("");
  const containerRef = useRef<HTMLDivElement>(null);
  const searchInputRef = useRef<HTMLInputElement>(null);

  const selectedProject = projects.find((p) => p.id === Number(selectedProjectId));

  // Focus search input when dropdown opens
  useEffect(() => {
    if (isOpen) {
      setTimeout(() => {
        searchInputRef.current?.focus();
      }, 50);
    } else {
      setSearch("");
    }
  }, [isOpen]);

  // Click outside to close
  useEffect(() => {
    const handleClickOutside = (e: MouseEvent) => {
      if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
        setIsOpen(false);
      }
    };
    if (isOpen) {
      document.addEventListener("mousedown", handleClickOutside);
    }
    return () => {
      document.removeEventListener("mousedown", handleClickOutside);
    };
  }, [isOpen]);

  // Escape to close
  useEffect(() => {
    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === "Escape" && isOpen) {
        setIsOpen(false);
      }
    };
    window.addEventListener("keydown", handleKeyDown);
    return () => window.removeEventListener("keydown", handleKeyDown);
  }, [isOpen]);

  const filteredProjects = projects.filter((p) => {
    const term = search.toLowerCase();
    return (
      p.name.toLowerCase().includes(term) ||
      p.code?.toLowerCase().includes(term) ||
      p.client?.name?.toLowerCase().includes(term)
    );
  });

  return (
    <div ref={containerRef} className="relative w-full">
      {/* Trigger Button */}
      <button
        type="button"
        disabled={isLoading}
        onClick={() => setIsOpen(!isOpen)}
        className={`w-full flex items-center justify-between gap-3 px-4 py-3 bg-[#070B14] hover:bg-[#0A1224] border rounded-2xl text-xs transition-all text-left cursor-pointer shadow-inner ${
          isOpen
            ? "border-emerald-500 ring-2 ring-emerald-500/20 bg-[#0A1224]"
            : "border-white/10 hover:border-white/20"
        }`}
      >
        <div className="flex items-center gap-3 truncate min-w-0">
          <div className="w-8 h-8 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400 shrink-0">
            <Briefcase className="w-4 h-4" />
          </div>

          {selectedProject ? (
            <div className="truncate min-w-0">
              <div className="flex items-center gap-2">
                {selectedProject.code && (
                  <span className="font-mono text-[10px] font-bold text-emerald-400 bg-emerald-950/60 border border-emerald-500/20 px-1.5 py-0.5 rounded">
                    {selectedProject.code}
                  </span>
                )}
                <span className="font-bold text-white text-xs truncate">
                  {selectedProject.name}
                </span>
                <span className="text-[11px] text-slate-400 truncate">
                  · {selectedProject.client?.name || "Independent"}
                </span>
              </div>
              <p className="text-[11px] text-slate-400 capitalize mt-0.5 flex items-center gap-2">
                <span>{selectedProject.billing_type_label || selectedProject.billing_type}</span>
                {selectedProject.hourly_rate ? (
                  <span className="text-emerald-400/80 font-mono font-medium">
                    (₹{selectedProject.hourly_rate}/hr)
                  </span>
                ) : null}
              </p>
            </div>
          ) : (
            <span className="text-slate-400 text-xs">
              {isLoading ? "Loading projects from API..." : "Select Active Project..."}
            </span>
          )}
        </div>

        <ChevronDown
          className={`w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200 ${
            isOpen ? "rotate-180 text-emerald-400" : ""
          }`}
        />
      </button>

      {/* Floating Combobox Popover */}
      {isOpen && (
        <div className="absolute left-0 right-0 z-50 mt-2 bg-[#090E1A]/98 backdrop-blur-2xl border border-white/15 rounded-2xl shadow-2xl p-2.5 space-y-2 animate-in fade-in zoom-in-95 duration-150">
          {/* Search Bar inside Popover */}
          <div className="relative">
            <Search className="w-3.5 h-3.5 absolute left-3 top-3 text-slate-400 pointer-events-none" />
            <input
              ref={searchInputRef}
              type="text"
              placeholder="Search by project name, code, or client..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="w-full pl-9 pr-8 py-2 bg-[#070B14] border border-white/10 rounded-xl text-xs text-white placeholder:text-slate-500 focus:outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500/30 transition-all"
            />
            {search && (
              <button
                type="button"
                onClick={() => setSearch("")}
                className="absolute right-2.5 top-2.5 text-slate-400 hover:text-white transition-colors cursor-pointer"
              >
                <X className="w-3.5 h-3.5" />
              </button>
            )}
          </div>

          {/* Project List */}
          <div className="max-h-64 overflow-y-auto space-y-1 pr-1">
            {filteredProjects.length > 0 ? (
              filteredProjects.map((p) => {
                const isSelected = p.id === Number(selectedProjectId);
                return (
                  <button
                    key={p.id}
                    type="button"
                    onClick={() => {
                      onSelect(p.id);
                      setIsOpen(false);
                    }}
                    className={`w-full flex items-center justify-between gap-3 p-2.5 rounded-xl text-left transition-all cursor-pointer ${
                      isSelected
                        ? "bg-emerald-500/15 border border-emerald-500/40 text-emerald-200"
                        : "hover:bg-white/[0.06] text-slate-300 hover:text-white border border-transparent"
                    }`}
                  >
                    <div className="truncate min-w-0">
                      <div className="flex items-center gap-2">
                        {p.code && (
                          <span className="font-mono text-[10px] font-bold text-emerald-400 bg-emerald-950/60 border border-emerald-500/20 px-1.5 py-0.2 rounded shrink-0">
                            {p.code}
                          </span>
                        )}
                        <span className="font-semibold text-xs text-white truncate">{p.name}</span>
                        <span className="text-[11px] text-slate-400 truncate">
                          ({p.client?.name || "Independent"})
                        </span>
                      </div>

                      <div className="flex items-center gap-3 text-[11px] text-slate-400 mt-1">
                        <span className="capitalize">{p.billing_type_label || p.billing_type}</span>
                        {p.hourly_rate ? (
                          <span className="text-emerald-400 font-mono flex items-center gap-0.5">
                            <DollarSign className="w-3 h-3" />
                            ₹{p.hourly_rate}/hr
                          </span>
                        ) : null}
                      </div>
                    </div>

                    {isSelected && (
                      <div className="w-6 h-6 rounded-lg bg-emerald-500/20 flex items-center justify-center text-emerald-400 shrink-0">
                        <Check className="w-3.5 h-3.5 stroke-[3]" />
                      </div>
                    )}
                  </button>
                );
              })
            ) : (
              <div className="py-6 text-center text-xs text-slate-500">
                No projects matching "{search}"
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
};
