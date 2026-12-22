import { LazyStore } from "@tauri-apps/plugin-store";
import { DEFAULT_SERVER_URL, normalizeServerUrl } from "./server-check";

const TOKEN_KEY = "api_token";
const BASE_URL_KEY = "server_url";

// No token ships with the app: each install saves its own from the Account page (Settings).
const DEFAULT_TOKEN = "";

const store = new LazyStore(".invoicewala-auth.dat");

export const AuthService = {
  async getToken(): Promise<string> {
    try {
      const token = await store.get<string>(TOKEN_KEY);
      if (token) return token;
    } catch {
      // In dev browser preview fallback
      const local = localStorage.getItem(TOKEN_KEY);
      if (local) return local;
    }
    return DEFAULT_TOKEN;
  },

  async setToken(token: string): Promise<void> {
    try {
      await store.set(TOKEN_KEY, token);
      await store.save();
    } catch {
      localStorage.setItem(TOKEN_KEY, token);
    }
  },

  async clearToken(): Promise<void> {
    try {
      await store.delete(TOKEN_KEY);
      await store.save();
    } catch {
      localStorage.removeItem(TOKEN_KEY);
    }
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
