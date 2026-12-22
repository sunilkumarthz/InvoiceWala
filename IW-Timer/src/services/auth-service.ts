import { invoke } from "@tauri-apps/api/core";
import { LazyStore } from "@tauri-apps/plugin-store";
import { DEFAULT_SERVER_URL, normalizeServerUrl } from "./server-check";
import { moveTokenToVault, type TokenSlot } from "./token-vault";

const TOKEN_KEY = "api_token";
const BASE_URL_KEY = "server_url";

// No token ships with the app: each install saves its own from the Account page (Settings).
const DEFAULT_TOKEN = "";

// Settings file (server address). It also held the token before the token moved to the vault.
const store = new LazyStore(".invoicewala-auth.dat");

/** The token in the Windows Credential Manager (src-tauri/src/token.rs). */
const vault: TokenSlot = {
  get: () => invoke<string | null>("token_get"),
  set: (token) => invoke<void>("token_set", { token }),
  clear: () => invoke<void>("token_clear"),
};

/** The token in the plain settings file: the old place, and the fallback where there is no vault. */
const tokenFile: TokenSlot = {
  async get() {
    try {
      return await store.get<string>(TOKEN_KEY);
    } catch {
      // In dev browser preview fallback
      return localStorage.getItem(TOKEN_KEY);
    }
  },
  async set(token) {
    try {
      await store.set(TOKEN_KEY, token);
      await store.save();
    } catch {
      localStorage.setItem(TOKEN_KEY, token);
    }
  },
  async clear() {
    try {
      await store.delete(TOKEN_KEY);
      await store.save();
    } catch {
      localStorage.removeItem(TOKEN_KEY);
    }
  },
};

let vaultReady: Promise<boolean> | null = null;

/** True when the token lives in the vault. The first call of each app start moves an old file token there. */
function useVault(): Promise<boolean> {
  vaultReady ??= moveTokenToVault(vault, tokenFile);
  return vaultReady;
}

export const AuthService = {
  async getToken(): Promise<string> {
    if (await useVault()) {
      try {
        return (await vault.get()) || DEFAULT_TOKEN;
      } catch {
        // Fall back to the file below.
      }
    }
    return (await tokenFile.get()) || DEFAULT_TOKEN;
  },

  async setToken(token: string): Promise<void> {
    if (await useVault()) {
      try {
        await vault.set(token);
        return;
      } catch {
        // Keep it in the file instead.
      }
    }
    await tokenFile.set(token);
  },

  async clearToken(): Promise<void> {
    await vault.clear().catch(() => undefined);
    await tokenFile.clear();
  },

  /** The saved server address, tidied (no trailing slash or /api part) when it is valid. */
  async getBaseUrl(): Promise<string> {
    let saved: string | null | undefined;
    try {
      saved = await store.get<string>(BASE_URL_KEY);
    } catch {
      saved = localStorage.getItem(BASE_URL_KEY);
    }
    if (!saved) return DEFAULT_SERVER_URL;
    const check = normalizeServerUrl(saved);
    return check.ok ? check.url : saved.trim();
  },

  async setBaseUrl(url: string): Promise<void> {
    try {
      await store.set(BASE_URL_KEY, url);
      await store.save();
    } catch {
      localStorage.setItem(BASE_URL_KEY, url);
    }
  },
};
