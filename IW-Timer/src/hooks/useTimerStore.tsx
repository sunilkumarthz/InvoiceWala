import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { apiClient } from "../services/api-client";
import { LocalStore } from "../services/local-store";
import { buildLegacyImport, hasLegacyData, LEGACY_KEYS, type LegacyRaw } from "../services/legacy-import";
import { runSync, SYNC_INTERVAL_MS, type SyncDeps, type SyncSummary } from "../services/sync-engine";
import type { OutboxDiscard, OutboxFix, OutboxMove, StoreCommit, StoreSnapshot, SyncResultRow } from "../types/records";
import { useServerHealth } from "./useServerHealth";

export interface LastSync {
  at: string;
  summary: SyncSummary;
}

interface TimerStoreValue {
  snapshot: StoreSnapshot;
  ready: boolean;
  /** Set when the local database cannot be read or written. */
  error: string | null;
  /** Saves one timer step. Resolves false (and sets error) when it was not saved. */
  commit(change: StoreCommit): Promise<boolean>;
  /** Saves an outbox entry corrected or split in History. Rejects with the reason when it was not saved. */
  fixEntry(fix: OutboxFix): Promise<void>;
  /** Moves an outbox entry to another project. Rejects with the reason when it was not saved. */
  moveEntry(change: OutboxMove): Promise<void>;
  /** Throws away a rejected outbox entry. Rejects with the reason when it was not saved. */
  discardEntry(change: OutboxDiscard): Promise<void>;
  /** Sends the outbox now. Resolves null when the sync could not run at all. */
  syncNow(): Promise<SyncSummary | null>;
  syncing: boolean;
  lastSync: LastSync | null;
}

const EMPTY: StoreSnapshot = { tasks: [], active: null, outbox: [] };

const TimerStoreContext = createContext<TimerStoreValue | null>(null);

const syncDeps: SyncDeps = {
  take: (limit) => LocalStore.outboxTake(limit),
  send: async (entries) => {
    const res = await apiClient<{ data: SyncResultRow[] }>("/api/v1/time-entries/sync", {
      method: "POST",
      body: JSON.stringify({ entries }),
    });
    if (!Array.isArray(res?.data)) {
      throw new Error("Unexpected answer from the server.");
    }
    return res.data;
  },
  apply: (ops) => LocalStore.outboxApply(ops),
  markFailed: (ids, error) => LocalStore.outboxMarkFailed(ids, error),
};

function errorText(err: unknown): string {
  if (err instanceof Error) return err.message;
  return typeof err === "string" ? err : "Unknown error";
}

/** Moves the old localStorage data into SQLite once, then reads the store. */
async function loadStore(): Promise<StoreSnapshot> {
  const raw: LegacyRaw = {};
  for (const key of LEGACY_KEYS) raw[key] = localStorage.getItem(key);

  if (hasLegacyData(raw)) {
    const imported = await LocalStore.importLegacy(buildLegacyImport(raw, () => crypto.randomUUID()));
    // Removed only after SQLite committed them (the original text is kept there as a backup).
    if (imported) {
      for (const key of LEGACY_KEYS) localStorage.removeItem(key);
    }
  }

  return LocalStore.snapshot();
}

/**
 * Offline-first timer data for the whole app: tasks, sessions and the running timer live in SQLite,
 * and the outbox is sent at startup, every 5 minutes, when the server comes back, and on demand.
 */
export function TimerStoreProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient();
  const { data: health } = useServerHealth();
  const [snapshot, setSnapshot] = useState<StoreSnapshot>(EMPTY);
  const [ready, setReady] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [syncing, setSyncing] = useState(false);
  const [lastSync, setLastSync] = useState<LastSync | null>(null);

  const inFlight = useRef<Promise<SyncSummary | null> | null>(null);
  const runAgain = useRef(false);
  const wasOnline = useRef<boolean | null>(null);

  useEffect(() => {
    let cancelled = false;
    loadStore()
      .then((snap) => {
        if (cancelled) return;
        setSnapshot(snap);
        setReady(true);
      })
      .catch((err) => {
        if (!cancelled) setError(`Local database unavailable: ${errorText(err)}`);
      });
    return () => {
      cancelled = true;
    };
  }, []);

  const commit = useCallback(async (change: StoreCommit) => {
    try {
      setSnapshot(await LocalStore.commit(change));
      setError(null);
      return true;
    } catch (err) {
      setError(`Not saved on this computer: ${errorText(err)}`);
      // Show what is really stored (e.g. after a step made from an outdated timer was refused).
      LocalStore.snapshot().then(setSnapshot, () => undefined);
      return false;
    }
  }, []);

  /** Saves a change made in History (fix, move, discard). Rejects with the reason when it was not saved. */
  const saveHistoryChange = useCallback(async (save: () => Promise<StoreSnapshot>) => {
    try {
      setSnapshot(await save());
    } catch (err) {
      // Show what is really stored (e.g. the entry was sent or replaced in the meantime).
      LocalStore.snapshot().then(setSnapshot, () => undefined);
      throw new Error(errorText(err));
    }
  }, []);

  const fixEntry = useCallback(
    (fix: OutboxFix) => saveHistoryChange(() => LocalStore.outboxFix(fix)),
    [saveHistoryChange]
  );
  const moveEntry = useCallback(
    (change: OutboxMove) => saveHistoryChange(() => LocalStore.outboxMove(change)),
    [saveHistoryChange]
  );
  const discardEntry = useCallback(
    (change: OutboxDiscard) => saveHistoryChange(() => LocalStore.outboxDiscard(change)),
    [saveHistoryChange]
  );

  const syncNow = useCallback((): Promise<SyncSummary | null> => {
    if (inFlight.current) {
      // Something new may have been queued after this round took its batch: run once more.
      runAgain.current = true;
      return inFlight.current;
    }

    const run = (async () => {
      setSyncing(true);
      let summary: SyncSummary | null = null;
      try {
        do {
          runAgain.current = false;
          summary = await runSync(syncDeps);
        } while (runAgain.current && !summary.error);

        setLastSync({ at: new Date().toISOString(), summary });
        setSnapshot(await LocalStore.snapshot());
        if (summary.saved + summary.locked + summary.deleted > 0) {
          queryClient.invalidateQueries({ queryKey: ["time-entries"] });
        }
      } catch (err) {
        setError(`Sync stopped: ${errorText(err)}`);
        summary = null;
      } finally {
        inFlight.current = null;
        setSyncing(false);
      }
      return summary;
    })();

    inFlight.current = run;
    return run;
  }, [queryClient]);

  // At startup, then every 5 minutes. Failed and rejected entries are sent again each round.
  useEffect(() => {
    if (!ready) return;
    void syncNow();
    const timer = setInterval(() => void syncNow(), SYNC_INTERVAL_MS);
    return () => clearInterval(timer);
  }, [ready, syncNow]);

  // When the server comes back after being unreachable.
  const online = health?.ok;
  useEffect(() => {
    if (online === undefined) return;
    if (online && wasOnline.current === false && ready) {
      void syncNow();
    }
    wasOnline.current = online;
  }, [online, ready, syncNow]);

  return (
    <TimerStoreContext.Provider
      value={{ snapshot, ready, error, commit, fixEntry, moveEntry, discardEntry, syncNow, syncing, lastSync }}
    >
      {children}
    </TimerStoreContext.Provider>
  );
}

export function useTimerStore(): TimerStoreValue {
  const value = useContext(TimerStoreContext);
  if (!value) {
    throw new Error("useTimerStore must be used inside TimerStoreProvider.");
  }
  return value;
}
