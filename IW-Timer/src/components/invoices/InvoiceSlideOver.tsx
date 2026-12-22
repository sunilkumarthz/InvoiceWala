import React, { useState, useEffect } from "react";
import { X, Loader2, Save } from "lucide-react";
import { InvoiceRecord } from "../../types/records";
import { useBusinesses, useClients, useSaveInvoice } from "../../hooks/useInvoices";
import { buildInvoicePayload, clientError, invoiceFormErrors, type InvoiceForm } from "../../services/invoice-form";
import { ModernInput } from "../ui/ModernInput";
import { CustomDropdown } from "../ui/CustomDropdown";

interface SlideOverProps {
  isOpen: boolean;
  onClose: () => void;
  record: InvoiceRecord | null;
  onSuccess: () => void;
}

export const InvoiceSlideOver: React.FC<SlideOverProps> = ({
  isOpen,
  onClose,
  record,
  onSuccess,
}) => {
  const saveMutation = useSaveInvoice();
  const clients = useClients(isOpen);
  const businesses = useBusinesses(isOpen);
  const [formData, setFormData] = useState<InvoiceForm>({
    invoice_number: "",
    client_id: null,
    profile_id: null,
    total_amount: 0,
    status: "draft",
    due_date: new Date().toISOString().split("T")[0],
  });

  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [generalError, setGeneralError] = useState<string | null>(null);

  useEffect(() => {
    if (record) {
      setFormData({
        invoice_number: record.invoice_number,
        client_id: record.client_id ?? null,
        profile_id: record.profile_id ?? null,
        total_amount: record.total_amount,
        status: record.status,
        due_date: record.due_date || new Date().toISOString().split("T")[0],
      });
    } else {
      setFormData({
        invoice_number: `INV-${Date.now().toString().slice(-5)}`,
        client_id: null,
        profile_id: null,
        total_amount: 0,
        status: "draft",
        due_date: new Date().toISOString().split("T")[0],
      });
    }
    setFieldErrors({});
    setGeneralError(null);
  }, [record, isOpen]);

  if (!isOpen) return null;

  // A new invoice starts on the first business (the server's default) until another is picked.
  const profileId = formData.profile_id ?? (record ? null : businesses.data?.[0]?.id ?? null);
  const clientOptions = (clients.data ?? []).map((c) => ({ value: c.id, label: c.name }));
  // An invoice whose client was deleted on the website still shows its old name.
  if (record?.client_id && !clientOptions.some((o) => o.value === record.client_id)) {
    clientOptions.unshift({ value: record.client_id, label: record.client_name });
  }
  const businessOptions = (businesses.data ?? []).map((b) => ({ value: b.id, label: b.name }));
  const listPlaceholder = (list: typeof clients, noun: string, choose: string, empty: string) =>
    list.isLoading ? `Loading ${noun}…` : list.isError ? `Could not load ${noun}` : list.data?.length ? choose : empty;

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setFieldErrors({});
    setGeneralError(null);

    const form = { ...formData, profile_id: profileId };
    const problems = invoiceFormErrors(form, record);
    if (Object.keys(problems).length > 0) {
      setFieldErrors(problems);
      return;
    }

    try {
      await saveMutation.mutateAsync({
        id: record?.id,
        data: buildInvoicePayload(form, record),
      });
      onSuccess();
      onClose();
    } catch (err: any) {
      if (err.validationErrors) {
        setFieldErrors(err.validationErrors);
      } else {
        setGeneralError(err.message || "Failed to save invoice");
      }
    }
  };

  return (
    <div className="fixed inset-0 z-50 overflow-hidden bg-black/60 backdrop-blur-xs flex justify-end">
      <div className="w-full max-w-md bg-[#0D1424] border-l border-white/[0.08] shadow-2xl flex flex-col h-full animate-in slide-in-from-right duration-200">
        {/* Header */}
        <div className="p-4 border-b border-white/[0.08] flex items-center justify-between">
          <div>
            <h2 className="text-sm font-bold text-white tracking-tight">
              {record ? `Edit ${record.invoice_number}` : "Create New Invoice"}
            </h2>
            <p className="text-[11px] text-slate-400">
              Save changes to sync with your Laravel database
            </p>
          </div>
          <button
            onClick={onClose}
            className="p-1 rounded-md text-slate-400 hover:text-white hover:bg-white/5 transition-colors"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Form Body */}
        <form onSubmit={handleSubmit} className="flex-1 overflow-y-auto p-5 space-y-4">
          {generalError && (
            <div className="p-3 bg-rose-950/40 border border-rose-800/60 rounded-lg text-xs text-rose-300">
              {generalError}
            </div>
          )}

          <ModernInput
            label="Invoice Number"
            required
            value={formData.invoice_number}
            onChange={(e) => setFormData({ ...formData, invoice_number: e.target.value })}
            error={fieldErrors.invoice_number?.[0]}
            className="font-mono"
          />

          <div className="space-y-1.5">
            <label className="block text-xs font-semibold text-slate-300">
              Business
            </label>
            <CustomDropdown
              value={profileId ?? ""}
              onChange={(val) => setFormData({ ...formData, profile_id: Number(val) })}
              options={businessOptions}
              placeholder={listPlaceholder(businesses, "businesses", "Choose a business", "No business yet: add one on the website")}
              disabled={!!record || businesses.isLoading}
            />
            {record ? (
              <p className="text-[11px] text-slate-500">The business of an invoice can only be changed on the website.</p>
            ) : null}
            {(fieldErrors.profile_id?.[0] || businesses.error) && (
              <p className="text-[11px] text-rose-400">{fieldErrors.profile_id?.[0] ?? businesses.error?.message}</p>
            )}
          </div>

          <div className="space-y-1.5">
            <label className="block text-xs font-semibold text-slate-300">
              Client <span className="text-rose-400">*</span>
            </label>
            <CustomDropdown
              value={formData.client_id ?? ""}
              onChange={(val) => setFormData({ ...formData, client_id: Number(val) })}
              options={clientOptions}
              placeholder={
                record && !record.client_id
                  ? `${record.client_name} (choose a client)`
                  : listPlaceholder(clients, "clients", "Choose a client", "No clients yet: add one on the website")
              }
              disabled={clients.isLoading}
            />
            {(clientError(fieldErrors) || clients.error) && (
              <p className="text-[11px] text-rose-400">{clientError(fieldErrors) ?? clients.error?.message}</p>
            )}
            <p className="text-[11px] text-slate-500">New clients are added on the website, with their address and GSTIN.</p>
          </div>

          <ModernInput
            label="Total Amount (₹)"
            type="number"
            step="0.01"
            required
            value={formData.total_amount}
            onChange={(e) => setFormData({ ...formData, total_amount: parseFloat(e.target.value) || 0 })}
            error={fieldErrors.total_amount?.[0]}
            className="font-mono"
          />

          <div className="space-y-1.5">
            <label className="block text-xs font-semibold text-slate-300">
              Status
            </label>
            <CustomDropdown
              value={formData.status}
              onChange={(val) => setFormData({ ...formData, status: val })}
              options={[
                { value: "draft", label: "Draft" },
                { value: "sent", label: "Sent" },
                { value: "paid", label: "Paid" },
                { value: "overdue", label: "Overdue" },
                { value: "cancelled", label: "Cancelled" },
              ]}
            />
          </div>

          <ModernInput
            label="Due Date"
            type="date"
            value={formData.due_date}
            onChange={(e) => setFormData({ ...formData, due_date: e.target.value })}
          />

          {/* Action buttons */}
          <div className="pt-4 border-t border-white/[0.08] flex items-center justify-end gap-2">
            <button
              type="button"
              onClick={onClose}
              className="px-3.5 py-1.5 rounded-lg text-xs text-slate-400 hover:text-white hover:bg-white/5 transition-colors"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={saveMutation.isPending}
              className="px-4 py-1.5 bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold rounded-lg text-xs flex items-center gap-1.5 transition-colors disabled:opacity-50 shadow-sm"
            >
              {saveMutation.isPending ? (
                <Loader2 className="w-3.5 h-3.5 animate-spin" />
              ) : (
                <Save className="w-3.5 h-3.5" />
              )}
              {record ? "Update Invoice" : "Save Invoice"}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};
