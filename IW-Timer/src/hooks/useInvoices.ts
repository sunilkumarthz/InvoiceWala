import { useQuery, useMutation, useQueryClient, keepPreviousData } from "@tanstack/react-query";
import { apiClient } from "../services/api-client";
import { InvoiceRecord, LaravelPaginatedResponse, NamedRecord } from "../types/records";
import type { InvoicePayload } from "../services/invoice-form";

interface FetchParams {
  page: number;
  search: string;
  status: string;
}

export function useInvoices({ page, search, status }: FetchParams) {
  return useQuery({
    queryKey: ["invoices", { page, search, status }],
    queryFn: async () => {
      const query = new URLSearchParams({
        page: page.toString(),
        search,
        ...(status && status !== "all" ? { status } : {}),
      });
      return apiClient<LaravelPaginatedResponse<InvoiceRecord>>(`/api/v1/invoices?${query.toString()}`);
    },
    placeholderData: keepPreviousData,
    staleTime: 1000 * 60,
  });
}

export function useSaveInvoice() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ id, data }: { id?: number; data: InvoicePayload }) => {
      const endpoint = id ? `/api/v1/invoices/${id}` : "/api/v1/invoices";
      const method = id ? "PUT" : "POST";

      return apiClient<InvoiceRecord>(endpoint, {
        method,
        body: JSON.stringify(data),
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["invoices"] });
    },
  });
}

/** Clients to pick on an invoice (sorted by name). Clients are added on the website. */
export function useClients(enabled = true) {
  return useQuery({
    queryKey: ["clients"],
    queryFn: async () => (await apiClient<{ data: NamedRecord[] }>("/api/v1/clients")).data,
    enabled,
    staleTime: 1000 * 60,
  });
}

/** Businesses to bill from, oldest first: the first is the server's default. */
export function useBusinesses(enabled = true) {
  return useQuery({
    queryKey: ["businesses"],
    queryFn: async () => (await apiClient<{ data: NamedRecord[] }>("/api/v1/businesses")).data,
    enabled,
    staleTime: 1000 * 60 * 5,
  });
}
