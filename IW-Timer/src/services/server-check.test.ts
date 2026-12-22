import test from "node:test";
import assert from "node:assert/strict";
import { checkServer, defaultServerUrl, FALLBACK_SERVER_URL, normalizeServerUrl } from "./server-check.ts";

function answer(status: number, body: unknown): typeof fetch {
  return (async () =>
    new Response(body === undefined ? "" : JSON.stringify(body), {
      status,
      headers: { "Content-Type": "application/json" },
    })) as typeof fetch;
}

test("local http and live https addresses are tidied and accepted", () => {
  assert.deepEqual(normalizeServerUrl("  http://billing.test/ "), {
    ok: true,
    url: "http://billing.test",
    warning: null,
  });
  assert.deepEqual(normalizeServerUrl("https://Billing.Example.com/app/api/v1/me"), {
    ok: true,
    url: "https://billing.example.com/app",
    warning: null,
  });
  assert.deepEqual(normalizeServerUrl("http://192.168.1.20:8000/api"), {
    ok: true,
    url: "http://192.168.1.20:8000",
    warning: null,
  });
});

test("the start address comes from the build setting, else localhost:8000", () => {
  assert.equal(defaultServerUrl(" https://billing.example.com/api/v1/ "), "https://billing.example.com");
  assert.equal(defaultServerUrl(undefined), FALLBACK_SERVER_URL);
  assert.equal(defaultServerUrl(""), FALLBACK_SERVER_URL);
  assert.equal(defaultServerUrl("billing.example.com"), FALLBACK_SERVER_URL);
  assert.equal(FALLBACK_SERVER_URL, "http://localhost:8000");
});

test("plain http to a live host is allowed with a warning", () => {
  const check = normalizeServerUrl("http://billing.example.com");
  assert.equal(check.ok, true);
  assert.match(check.ok ? (check.warning ?? "") : "", /unencrypted/);
});

test("bad addresses are refused with a reason", () => {
  for (const [input, reason] of [
    ["", /Enter the server address/],
    ["billing.test", /Start the address with http:\/\//],
    ["ftp://billing.test", /Only http:\/\/ and https:\/\//],
    ["https://", /not a valid web address/],
    ["https://me:secret@example.com", /user name and password/],
    ["https://example.com/?x=1", /\?… or #…/],
  ] as const) {
    const check = normalizeServerUrl(input);
    assert.equal(check.ok, false, input);
    assert.match(check.ok ? "" : check.error, reason, input);
  }
});

test("200 from /me with the token connects and names the user", async () => {
  let requested = "";
  let authorization = "";
  const fetchImpl = (async (url: string, init: RequestInit) => {
    requested = url;
    authorization = new Headers(init.headers).get("Authorization") ?? "";
    return new Response(JSON.stringify({ data: { user: { id: 1, name: "Test User" } } }), { status: 200 });
  }) as typeof fetch;

  const health = await checkServer("http://billing.test/", " iwt_abc ", { fetchImpl });

  assert.equal(requested, "http://billing.test/api/v1/me");
  assert.equal(authorization, "Bearer iwt_abc");
  assert.equal(health.ok, true);
  assert.equal(health.kind, "ok");
  assert.equal(health.message, "Connected as Test User.");
});

test("each failure gets its own kind and message", async () => {
  const cases: Array<[number, unknown, string, RegExp]> = [
    [401, { message: "The API token is missing, wrong or revoked." }, "unauthorized", /rejected the API token \(401\)/],
    [404, { message: "Not Found" }, "not_found", /No InvoiceWala API at .*\(404\)/],
    [429, { message: "Too many requests with a wrong API token." }, "rate_limited", /wrong API token.*\(429\)/],
    [500, { message: "Server Error" }, "server_error", /server had an error \(500\)/],
    [503, undefined, "server_error", /\(503\)/],
    [403, { message: "Forbidden." }, "http_error", /HTTP 403\): Forbidden\./],
    [200, { hello: "world" }, "bad_response", /not like the InvoiceWala API/],
  ];

  for (const [status, body, kind, message] of cases) {
    const health = await checkServer("https://billing.example.com", "iwt_abc", { fetchImpl: answer(status, body) });
    assert.equal(health.ok, false, `${status}`);
    assert.equal(health.kind, kind, `${status}`);
    assert.equal(health.status_code, status);
    assert.match(health.message, message, `${status}`);
  }
});

test("a server that cannot be reached is reported, with an https hint for plain http live hosts", async () => {
  const refused = (async () => {
    throw new TypeError("Failed to fetch");
  }) as typeof fetch;

  const local = await checkServer("http://billing.test", "iwt_abc", { fetchImpl: refused });
  assert.equal(local.kind, "unreachable");
  assert.equal(local.status_code, 0);
  assert.doesNotMatch(local.message, /https/);

  const live = await checkServer("http://billing.example.com", "iwt_abc", { fetchImpl: refused });
  assert.match(live.message, /change http:\/\/ to https:\/\//);
});

test("a server that does not answer in time is a timeout", async () => {
  const hangs = ((_url: string, init: RequestInit) =>
    new Promise((_resolve, reject) => {
      init.signal?.addEventListener("abort", () => reject(new DOMException("Aborted", "AbortError")));
    })) as typeof fetch;

  const health = await checkServer("https://billing.example.com", "iwt_abc", { fetchImpl: hangs, timeoutMs: 20 });

  assert.equal(health.kind, "timeout");
  assert.match(health.message, /No answer from https:\/\/billing\.example\.com/);
});

test("a bad address or a missing token is reported without a request", async () => {
  const neverCalled = (async () => {
    throw new Error("fetch must not run");
  }) as typeof fetch;

  const badUrl = await checkServer("billing.test", "iwt_abc", { fetchImpl: neverCalled });
  assert.equal(badUrl.kind, "invalid_url");
  assert.match(badUrl.message, /^Server address: Start the address/);

  const noToken = await checkServer("http://billing.test", "  ", { fetchImpl: neverCalled });
  assert.equal(noToken.kind, "no_token");
});
