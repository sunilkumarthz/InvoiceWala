import type { InvoiceRecord } from "../types/records";

/** What the invoice slide-over edits. Client and business are ids from the server lists; null = not chosen. */
export interface InvoiceForm {
  invoice_number: string;
  client_id: number | null;
  profile_id: number | null;
  total_amount: number;
  status: InvoiceRecord["status"];
  due_date: string;
}

/** Body of POST/PUT /api/v1/invoices. The client and business are only ever sent as ids. */
export interface InvoicePayload {
  invoice_number: string;
  client_id?: number;
  profile_id?: number;
  total_amount: number;
  status: InvoiceRecord["status"];
  due_date: string;
}

/**
 * The request body for the form.
 * New invoice: client_id and profile_id (left out = the server's first business).
 * Edit: client_id only when another client was picked (same client keeps the invoice's frozen buyer details);
 * never profile_id, because the API cannot move an invoice to another business.
 */
export function buildInvoicePayload(form: InvoiceForm, editing?: Pick<InvoiceRecord, "client_id"> | null): InvoicePayload {
  const payload: InvoicePayload = {
    invoice_number: form.invoice_number,
    total_amount: form.total_amount,
    status: form.status,
    due_date: form.due_date,
  };
  if (form.client_id !== null && (!editing || form.client_id !== editing.client_id)) {
    payload.client_id = form.client_id;
  }
  if (!editing && form.profile_id !== null) {
    payload.profile_id = form.profile_id;
  }
  return payload;
}

/** Problems to show before sending, keyed like the server's 422 errors. A new invoice needs a client. */
export function invoiceFormErrors(form: InvoiceForm, editing?: Pick<InvoiceRecord, "client_id"> | null): Record<string, string[]> {
  if (!editing && form.client_id === null) {
    return { client_id: ["Choose a client."] };
  }
  return {};
}

/** The message for the Client field: the server may report it on client_id or client_name. */
export function clientError(errors: Record<string, string[]>): string | undefined {
  return errors.client_id?.[0] ?? errors.client_name?.[0];
}
