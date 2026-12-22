import React, { useState } from "react";
import { useProjects } from "../hooks/useProjects";
import { CustomDropdown } from "../components/ui/CustomDropdown";
import { ModernInput } from "../components/ui/ModernInput";
import { Search, FolderKanban, Clock, Filter } from "lucide-react";

export const ProjectsPage: React.FC = () => {
  const [search, setSearch] = useState("");
  const [billingFilter, setBillingFilter] = useState("all");
  const { data: projects = [], isLoading, isError, error } = useProjects();

  const filtered = projects.filter((p) => {
    const matchesSearch =
      p.name.toLowerCase().includes(search.toLowerCase()) ||
      p.client?.name?.toLowerCase().includes(search.toLowerCase()) ||
      p.code?.toLowerCase().includes(search.toLowerCase());

    const matchesBilling =
      billingFilter === "all" || p.billing_type === billingFilter;

    return matchesSearch && matchesBilling;
  });

  const billingOptions = [
    { value: "all", label: "All Billing Types" },
    { value: "hourly", label: "Hourly Rate", badge: "Hourly" },
    { value: "fixed", label: "Fixed Price", badge: "Fixed" },
    { value: "retainer", label: "Retainer", badge: "Retainer" },
  ];

  return (
    <div className="space-y-5">
      {/* Header and Filter Controls */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl font-bold text-white tracking-tight">Projects &amp; Clients</h1>
          <p className="text-xs text-slate-400">Synced directly with InvoiceWala backend</p>
        </div>

        <div className="flex items-center gap-3">
          {/* Search Input */}
          <div className="w-64">
            <ModernInput
              icon={<Search className="w-3.5 h-3.5 text-slate-500" />}
              placeholder="Search projects or clients..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              clearable
              onClear={() => setSearch("")}
            />
          </div>

          {/* Billing Type Filter Custom Dropdown */}
          <div className="w-48">
            <CustomDropdown
              value={billingFilter}
              onChange={setBillingFilter}
              options={billingOptions}
              icon={<Filter className="w-3.5 h-3.5 text-slate-500" />}
            />
          </div>
        </div>
      </div>

      {/* Projects Grid */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5">
        {isLoading ? (
          Array.from({ length: 6 }).map((_, i) => (
            <div
              key={i}
              className="h-28 rounded-2xl bg-[#0D1424]/60 border border-white/5 animate-pulse p-4"
            />
          ))
        ) : isError ? (
          <div className="col-span-full p-6 text-center text-rose-400 bg-rose-950/20 rounded-2xl border border-rose-900/30">
            Error loading projects: {(error as Error).message}
          </div>
        ) : filtered.length > 0 ? (
          filtered.map((project) => (
            <div
              key={project.id}
              className="p-4 rounded-2xl bg-[#0D1424] border border-white/[0.08] hover:border-emerald-500/40 transition-all group flex flex-col justify-between shadow-sm"
            >
              <div>
                <div className="flex items-center justify-between mb-1.5">
                  <span className="text-xs font-mono font-bold text-emerald-400 bg-emerald-950/50 border border-emerald-800/40 px-2 py-0.5 rounded-lg">
                    {project.code || "PROJ"}
                  </span>
                  <span className="text-[11px] text-slate-400 capitalize">
                    {project.billing_type?.replace("_", " ")}
                  </span>
                </div>
                <h3 className="text-sm font-semibold text-white group-hover:text-emerald-300 transition-colors">
                  {project.name}
                </h3>
                <p className="text-xs text-slate-400 truncate mt-0.5">
                  {project.client?.name || "Independent"}
                </p>
              </div>

              <div className="mt-4 pt-3 border-t border-white/[0.06] flex items-center justify-between text-xs text-slate-300">
                <span className="font-mono text-emerald-400 font-medium">
                  {project.hourly_rate ? `₹${project.hourly_rate}/hr` : "Fixed / Retainer"}
                </span>
                <span className="text-[11px] text-emerald-400/80 flex items-center gap-1 font-medium">
                  <Clock className="w-3 h-3" /> Ready
                </span>
              </div>
            </div>
          ))
        ) : (
          <div className="col-span-full py-12 text-center text-slate-400">
            <FolderKanban className="w-8 h-8 mx-auto mb-2 opacity-40" />
            <p className="text-sm">No projects matching your search or filter</p>
          </div>
        )}
      </div>
    </div>
  );
};
