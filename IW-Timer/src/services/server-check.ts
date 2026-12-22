/**
 * Server address checks for the desktop app: validates the base URL typed in Settings
 * and asks GET /api/v1/me with the saved token, so a wrong address, a stopped server,
 * a rejected token and a server error each get their own clear message.
 *
 * Runs through the WebView's fetch (the server sends CORS headers on api/*).
 */

export type ServerCheckKind =
  | "ok"
  | "invalid_url"
  | "no_token"
  | "unreachable"
  | "timeout"
  | "unauthorized"
  | "not_found"
  | "rate_limited"
  | "server_error"
  | "http_error"
  | "bad_response";

export interface ServerHealth {
  ok: boolean;
  kind: ServerCheckKind;
  /** HTTP status, 0 when no answer came back. */
  status_code: number;
  latency_ms: number;
  /** Full sentence for Settings. */
  message: string;
  /** A few words for the title bar. */
  label: string;
}

export type ServerUrlCheck =
  | { ok: true; url: string; warning: string | null }
  | { ok: false; error: string };

export interface CheckServerOptions {
  fetchImpl?: typeof fetch;
  timeoutMs?: number;
  now?: () => number;
}

export const SERVER_CHECK_TIMEOUT_MS = 8000;
export const API_ME_PATH = "/api/v1/me";
/** Used when IW-Timer/.env sets no valid VITE_DEFAULT_SERVER_URL (the address of `php artisan serve`). */
export const FALLBACK_SERVER_URL = "http://localhost:8000";

const SCHEME = /^[a-z][a-z0-9+.-]*:\/\//i;
/** A pasted API address ("…/api", "…/api/v1", "…/api/v1/me") is cut back to the site address. */
const API_SUFFIX = /\/api(\/v1(\/me)?)?$/i;

/** Hosts where plain http:// is expected: this computer, WAMP-style .test domains and private networks. */
export function isLocalHost(hostname: string): boolean {
  const host = hostname.toLowerCase().replace(/^\[|\]$/g, "");
  if (host === "localhost" || host === "::1") {
    return true;
  }
  if ([".localhost", ".test", ".local"].some((suffix) => host.endsWith(suffix))) {
    return true;
  }
  const octets = host.split(".").map(Number);
  if (octets.length !== 4 || octets.some((part) => !Number.isInteger(part) || part < 0 || part > 255)) {
    return false;
  }
  const [a, b] = octets;
  return a === 127 || a === 10 || (a === 192 && b === 168) || (a === 172 && b >= 16 && b <= 31);
}

/** Checks and tidies the server address: http(s) only, no trailing slash, no /api part. */
export function normalizeServerUrl(input: string): ServerUrlCheck {
  const raw = input.trim();
  if (raw === "") {
    return { ok: false, error: "Enter the server address, e.g. http://localhost:8000 or https://your-domain.com." };
  }
  if (!SCHEME.test(raw)) {
    return {
      ok: false,
      error: "Start the address with http:// for a local server (http://localhost:8000) or https:// for a live one.",
    };
  }

  let parsed: URL;
  try {
    parsed = new URL(raw);
  } catch {
    return { ok: false, error: "This is not a valid web address. Example: https://your-domain.com" };
  }

  if (parsed.protocol !== "http:" && parsed.protocol !== "https:") {
    return { ok: false, error: "Only http:// and https:// addresses work." };
  }
  if (parsed.username !== "" || parsed.password !== "") {
    return { ok: false, error: "Remove the user name and password from the address. The app signs in with the API token." };
  }
  if (parsed.search !== "" || parsed.hash !== "") {
    return { ok: false, error: "Remove the ?… or #… part from the address." };
  }

  const path = parsed.pathname.replace(/\/+$/, "").replace(API_SUFFIX, "");
  const url = `${parsed.protocol}//${parsed.host}${path}`;
  const warning =
    parsed.protocol === "http:" && !isLocalHost(parsed.hostname)
      ? "Plain http:// sends your API token unencrypted. Use https:// for a live server."
      : null;

  return { ok: true, url, warning };
}

/** The configured start address, tidied; the fallback when it is missing or not a valid address. */
export function defaultServerUrl(configured: string | undefined): string {
  const check = normalizeServerUrl(configured ?? "");
  return check.ok ? check.url : FALLBACK_SERVER_URL;
}

/**
 * Address the app starts with until one is saved in Settings: VITE_DEFAULT_SERVER_URL
 * from IW-Timer/.env, fixed at build time. `import.meta.env` is undefined under `node --test`.
 */
export const DEFAULT_SERVER_URL = defaultServerUrl(import.meta.env?.VITE_DEFAULT_SERVER_URL);

function result(
  kind: ServerCheckKind,
  status: number,
  latency: number,
  message: string,
  label: string,
): ServerHealth {
  return { ok: kind === "ok", kind, status_code: status, latency_ms: latency, message, label };
}

async function readJson(response: Response): Promise<unknown> {
  try {
    return await response.json();
  } catch {
    return null;
  }
}

function serverMessage(body: unknown): string | null {
  if (body && typeof body === "object" && "message" in body) {
    const message = (body as { message: unknown }).message;
    if (typeof message === "string" && message.trim() !== "") {
      return message.trim();
    }
  }
  return null;
}

function signedInName(body: unknown): string | null {
  const user = (body as { data?: { user?: { name?: unknown } } } | null)?.data?.user;
  if (!user || typeof user !== "object") {
    return null;
  }
  return typeof user.name === "string" ? user.name : "";
}

/** Asks GET /api/v1/me with the token and sorts the answer into one ServerHealth. */
export async function checkServer(
  baseUrl: string,
  token: string,
  options: CheckServerOptions = {},
): Promise<ServerHealth> {
  const fetchImpl = options.fetchImpl ?? fetch;
  const timeoutMs = options.timeoutMs ?? SERVER_CHECK_TIMEOUT_MS;
  const now = options.now ?? (() => Date.now());

  const address = normalizeServerUrl(baseUrl);
  if (!address.ok) {
    return result("invalid_url", 0, 0, `Server address: ${address.error}`, "Bad server URL");
  }
  const apiToken = token.trim();
  if (apiToken === "") {
    return result(
      "no_token",
      0,
      0,
      "No API token saved. Create one on the Account page of InvoiceWala and paste it in Settings.",
      "No token",
    );
  }

  const { url } = address;
  const isPlainHttpLive = url.startsWith("http://") && !isLocalHost(new URL(url).hostname);
  const controller = new AbortController();
  let timedOut = false;
  const timer = setTimeout(() => {
    timedOut = true;
    controller.abort();
  }, timeoutMs);
  const start = now();

  let response: Response;
  try {
    response = await fetchImpl(`${url}${API_ME_PATH}`, {
      method: "GET",
      headers: { Accept: "application/json", Authorization: `Bearer ${apiToken}` },
      cache: "no-store",
      signal: controller.signal,
    });
  } catch {
    const latency = Math.round(now() - start);
    if (timedOut) {
      return result(
        "timeout",
        0,
        latency,
        `No answer from ${url} within ${Math.round(timeoutMs / 1000)} s. The server may be down or very slow.`,
        "Timeout",
      );
    }
    const httpsHint = isPlainHttpLive ? " If the live site uses https, change http:// to https://." : "";
    return result(
      "unreachable",
      0,
      latency,
      `Cannot reach ${url}. Check the address, that the server is running and that this computer is online.${httpsHint}`,
      "Offline",
    );
  } finally {
    clearTimeout(timer);
  }

  const status = response.status;
  const body = await readJson(response);
  const latency = Math.round(now() - start);
  const fromServer = serverMessage(body);

  if (status === 200) {
    const name = signedInName(body);
    if (name === null) {
      return result(
        "bad_response",
        status,
        latency,
        `${url} answered, but not like the InvoiceWala API. Use the site's main address, e.g. https://your-domain.com.`,
        "Not InvoiceWala",
      );
    }
    return result("ok", status, latency, name ? `Connected as ${name}.` : "Connected.", `${latency}ms`);
  }
  if (status === 401) {
    return result(
      "unauthorized",
      status,
      latency,
      "The server rejected the API token (401). Create a new token on the Account page and paste it in Settings.",
      "Token rejected",
    );
  }
  if (status === 404) {
    return result(
      "not_found",
      status,
      latency,
      `No InvoiceWala API at ${url}${API_ME_PATH} (404). Check the address: use the site's main address, without /api.`,
      "API not found",
    );
  }
  if (status === 429) {
    return result(
      "rate_limited",
      status,
      latency,
      `${fromServer ?? "Too many requests."} (429) Wait a minute, then check again.`,
      "Rate limited",
    );
  }
  if (status >= 500) {
    return result(
      "server_error",
      status,
      latency,
      `The server had an error (${status}). Try again later; if it keeps happening, check the server's log.`,
      `Server error ${status}`,
    );
  }
  return result(
    "http_error",
    status,
    latency,
    `Unexpected answer from the server (HTTP ${status})${fromServer ? `: ${fromServer}` : "."}`,
    `HTTP ${status}`,
  );
}
