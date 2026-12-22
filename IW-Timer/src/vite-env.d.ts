/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** Website address the app starts with until one is saved in Settings (IW-Timer/.env). */
  readonly VITE_DEFAULT_SERVER_URL?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
