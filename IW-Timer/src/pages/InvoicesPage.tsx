import React, { useState } from "react";
import {
  Search,
  Plus,
  Edit3,
  ChevronLeft,
  ChevronRight,
  Inbox,
  RefreshCw,
} from "lucide-react";
import { useInvoices } from "../hooks/useInvoices";
import { InvoiceRecord } from "../types/records";
import { InvoiceSlideOver } from "../components/invoices/InvoiceSlideOver";
import { CustomDropdown } from "../components/ui/CustomDropdown";
import { ModernInput } from "../components/ui/ModernInput";

export const InvoicesPage: React.FC = () => {
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("all");

  const [slideOverOpen, setSlideOverOpen] = useState(false);
  const [selectedRecord, setSelectedRecord] = useState<InvoiceRecord | null>(null);

  const { data, isLoading, isError, error, refetch, isFetching } = useInvoices({
    page,
    search,
    status,
  });
  const pager = data?.meta;

  const getStatusBadge = (invoiceStatus: InvoiceRecord["status"]) => {
    const map = {
      paid: "bg-emerald-500/10 text-emerald-400 border-emerald-500/30",
      sent: "bg-blue-500/10 text-blue-400 border-blue-500/30",
      overdue: "bg-rose-500/10 text-rose-400 border-rose-500/30",
      draft: "bg-slate-800 text-slate-300 border-white/10",
      cancelled: "bg-zinc-800 text-zinc-400 border-zinc-700",
    };
    return (
      <span className={`px-2 py-0.5 text-[11px] font-semibold rounded-md border capitalize ${map[invoiceStatus] || map.draft}`}>
        {invoiceStatus}
      </span>
    );
  };

  return (
    <div className="space-y-5">
      {/* Top Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-white">
            Invoices
          </h1>
          <p className="text-xs text-slate-400">
            Real-time synchronization with Laravel REST API
          </p>
        </div>

        <div className="flex items-center gap-2">
          <button
            onClick={() => refetch()}
            disabled={isFetching}
            className="p-2 border border-white/10 rounded-lg hover:bg-white/5 text-slate-400 hover:text-white transition-colors"
            title="Refresh table"
          >
            <RefreshCw className={`w-3.5 h-3.5 ${isFetching ? "animate-spin" : ""}`} />
          </button>

          <button
            onClick={() => {
              setSelectedRecord(null);
              setSlideOverOpen(true);
            }}
            className="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-emerald-500 hover:bg-emerald-400 text-slate-950 rounded-lg text-xs font-bold shadow-sm transition-colors"
          >
            <Plus className="w-3.5 h-3.5 stroke-[2.5]" />
            New Invoice
          </button>
        </div>
      </div>

      {/* Filter and Search Bar */}
      <div className="flex flex-col sm:flex-row sm:items-center gap-3">
        <div className="flex-1 max-w-sm">
          <ModernInput
            icon={<Search className="w-3.5 h-3.5" />}
            placeholder="Search by invoice number or client..."
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            clearable
            onClear={() => {
              setSearch("");
              setPage(1);
            }}
          />
        </div>

        <div className="w-48">
          <CustomDropdown
            value={status}
            onChange={(val) => {
              setStatus(val);
              setPage(1);
            }}
            options={[
              { value: "all", label: "All Statuses" },
              { value: "draft", label: "Draft", badge: "draft" },
              { value: "sent", label: "Sent", badge: "sent" },
              { value: "paid", label: "Paid", badge: "paid" },
              { value: "overdue", label: "Overdue", badge: "overdue" },
              { value: "cancelled", label: "Cancelled", badge: "cancelled" },
            ]}
          />
        </div>
      </div>

      {/* Table Container */}
      <div className="rounded-xl border border-white/[0.08] bg-[#0D1424] overflow-hidden shadow-sm">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs text-slate-300">
            <thead className="bg-[#090E1A] border-b border-white/[0.08] text-[11px] uppercase tracking-wider font-semibold text-slate-400">
              <tr>
                <th className="px-5 py-3">Invoice #</th>
                <th className="px-5 py-3">Client</th>
                <th className="px-5 py-3">Total Amount</th>
                <th className="px-5 py-3">Status</th>
                <th className="px-5 py-3">Due Date</th>
                <th className="px-5 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-white/[0.06]">
              {isLoading ? (
                Array.from({ length: 5 }).map((_, idx) => (
                  <tr key={idx} className="animate-pulse">
                    <td className="px-5 py-3.5"><div className="h-3.5 bg-white/10 rounded w-20" /></td>
                    <td className="px-5 py-3.5"><div className="h-3.5 bg-white/10 rounded w-32" /></td>
                    <td className="px-5 py-3.5"><div className="h-3.5 bg-white/10 rounded w-16" /></td>
                    <td className="px-5 py-3.5"><div className="h-4 bg-white/10 rounded-full w-14" /></td>
                    <td className="px-5 py-3.5"><div className="h-3.5 bg-white/10 rounded w-20" /></td>
                    <td className="px-5 py-3.5 text-right"><div className="h-3.5 bg-white/10 rounded w-10 ml-auto" /></td>
                  </tr>
                ))
              ) : isError ? (
                <tr>
                  <td colSpan={6} className="px-5 py-10 text-center text-rose-400">
                    Failed to load records: {(error as Error)?.message}
                  </td>
                </tr>
              ) : data?.data && data.data.length > 0 ? (
                data.data.map((inv) => (
                  <tr
                    key={inv.id}
                    className="hover:bg-white/[0.02] transition-colors"
                  >
                    <td className="px-5 py-3.5 font-mono font-bold text-white">
                      {inv.invoice_number}
                    </td>
                    <td className="px-5 py-3.5 text-slate-300 font-medium">
                      {inv.client_name}
                    </td>
                    <td className="px-5 py-3.5 font-mono font-medium text-emerald-400">
                      ₹{Number(inv.total_amount).toLocaleString("en-IN", { minimumFractionDigits: 2 })}
                    </td>
                    <td className="px-5 py-3.5">{getStatusBadge(inv.status)}</td>
                    <td className="px-5 py-3.5 text-slate-400 font-mono">
                      {inv.due_date || "—"}
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      <button
                        onClick={() => {
                          setSelectedRecord(inv);
                          setSlideOverOpen(true);
                        }}
                        className="inline-flex items-center gap-1 text-[11px] text-emerald-400 hover:text-emerald-300 font-medium"
                      >
                        <Edit3 className="w-3 h-3" />
                        Edit
                      </button>
                    </td>
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={6} className="px-5 py-14 text-center">
                    <div className="flex flex-col items-center justify-center space-y-2">
                      <Inbox className="w-8 h-8 text-slate-500" />
                      <p className="text-sm font-semibold text-slate-300">
                        No invoices found
                      </p>
                      <p className="text-xs text-slate-500">
                        Try modifying search or add your first invoice.
                      </p>
                      <button
                        onClick={() => {
                          setSelectedRecord(null);
                          setSlideOverOpen(true);
                        }}
                        className="mt-2 text-xs font-semibold text-emerald-400 hover:underline"
                      >
                        + Create your first invoice
                      </button>
                    </div>
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        {/* Pagination Controls */}
        {pager && pager.total > 0 && (
          <div className="px-5 py-3 border-t border-white/[0.08] flex items-center justify-between text-xs text-slate-400">
            <span>
              Showing <strong className="text-white">{pager.from}</strong> to{" "}
              <strong className="text-white">{pager.to}</strong> of{" "}
              <strong className="text-white">{pager.total}</strong> results
            </span>

            <div className="flex items-center gap-2">
              <button
                disabled={page <= 1}
                onClick={() => setPage((p) => Math.max(1, p - 1))}
                className="px-2.5 py-1 border border-white/10 rounded-md hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed flex items-center gap-1 text-slate-300"
              >
                <ChevronLeft className="w-3.5 h-3.5" />
                Prev
              </button>

              <span className="px-1 text-slate-300 font-mono">
                {pager.current_page} / {pager.last_page}
              </span>

              <button
                disabled={page >= pager.last_page}
                onClick={() => setPage((p) => p + 1)}
                className="px-2.5 py-1 border border-white/10 rounded-md hover:bg-white/5 disabled:opacity-30 disabled:cursor-not-allowed flex items-center gap-1 text-slate-300"
              >
                Next
                <ChevronRight className="w-3.5 h-3.5" />
              </button>
            </div>
          </div>
        )}
      </div>

      {/* Slide-Over Drawer */}
      <InvoiceSlideOver
        isOpen={slideOverOpen}
        onClose={() => setSlideOverOpen(false)}
        record={selectedRecord}
        onSuccess={() => refetch()}
      />
    </div>
  );
};
