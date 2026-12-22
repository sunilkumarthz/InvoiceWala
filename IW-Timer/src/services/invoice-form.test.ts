import test from "node:test";
import assert from "node:assert/strict";
import { buildInvoicePayload, clientError, invoiceFormErrors, type InvoiceForm } from "./invoice-form.ts";

const form = (changes: Partial<InvoiceForm> = {}): InvoiceForm => ({
  invoice_number: "INV-1",
  client_id: 7,
  profile_id: 2,
  total_amount: 500,
  status: "draft",
  due_date: "2026-12-31",
  ...changes,
});

test("a new invoice sends the chosen client and business as ids, never a client name", () => {
  assert.deepEqual(buildInvoicePayload(form()), {
    invoice_number: "INV-1",
    client_id: 7,
    profile_id: 2,
    total_amount: 500,
    status: "draft",
    due_date: "2026-12-31",
  });
});

test("a new invoice without a business choice leaves profile_id out (server default)", () => {
  assert.equal("profile_id" in buildInvoicePayload(form({ profile_id: null })), false);
});

test("an edit never sends profile_id and sends client_id only when another client was picked", () => {
  const same = buildInvoicePayload(form(), { client_id: 7 });
  const other = buildInvoicePayload(form({ client_id: 9 }), { client_id: 7 });
  const unknownClientLeftAlone = buildInvoicePayload(form({ client_id: null }), {});

  assert.equal("profile_id" in same, false);
  assert.equal("client_id" in same, false);
  assert.equal(other.client_id, 9);
  assert.equal("client_id" in unknownClientLeftAlone, false);
});

test("a new invoice needs a client; an edit does not", () => {
  assert.deepEqual(invoiceFormErrors(form({ client_id: null })), { client_id: ["Choose a client."] });
  assert.deepEqual(invoiceFormErrors(form({ client_id: null }), { client_id: 7 }), {});
  assert.deepEqual(invoiceFormErrors(form()), {});
});

test("the client field shows a server error given on client_id or client_name", () => {
  assert.equal(clientError({ client_name: ["Enter the client name (or send client_id)."] }), "Enter the client name (or send client_id).");
  assert.equal(clientError({ client_id: ["The selected client id is invalid."] }), "The selected client id is invalid.");
  assert.equal(clientError({}), undefined);
});
