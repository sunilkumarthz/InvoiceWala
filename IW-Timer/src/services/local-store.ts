import { invoke } from "@tauri-apps/api/core";
import type {
  ApplyOp,
  LegacyImport,
  OutboxDiscard,
  OutboxFix,
  OutboxItem,
  OutboxMove,
  StoreCommit,
  StoreSnapshot,
} from "../types/records";

/** The SQLite store of the desktop app (src-tauri/src/store.rs). Every call is one transaction. */
export const LocalStore = {
  snapshot(): Promise<StoreSnapshot> {
    return invoke<StoreSnapshot>("store_snapshot");
  },

  /** Saves one timer step and returns the new state. */
  commit(change: StoreCommit): Promise<StoreSnapshot> {
    return invoke<StoreSnapshot>("store_commit", {
      change: {
        tasks: change.tasks ?? [],
        sessions: change.sessions ?? [],
        outbox: change.outbox ?? [],
        active: change.active ?? { action: "keep" },
        expect: change.expect ?? null,
      },
    });
  },

  /** Moves the old localStorage data in. Resolves false when that was done before. */
  importLegacy(data: LegacyImport): Promise<boolean> {
    return invoke<boolean>("store_import_legacy", { data });
  },

  outboxTake(limit: number): Promise<OutboxItem[]> {
    return invoke<OutboxItem[]>("outbox_take", { limit });
  },

  outboxApply(ops: ApplyOp[]): Promise<void> {
    return invoke<void>("outbox_apply", { ops });
  },

  outboxMarkFailed(ids: number[], error: string): Promise<void> {
    return invoke<void>("outbox_mark_failed", { ids, error });
  },

  /** Replaces an outbox entry with its corrected or split parts and returns the new state. */
  outboxFix(fix: OutboxFix): Promise<StoreSnapshot> {
    return invoke<StoreSnapshot>("outbox_fix", { fix });
  },

  /** Moves an outbox entry to another project and returns the new state. */
  outboxMove(change: OutboxMove): Promise<StoreSnapshot> {
    return invoke<StoreSnapshot>("outbox_move", { change });
  },

  /** Throws away a rejected outbox entry (it is never sent) and returns the new state. */
  outboxDiscard(change: OutboxDiscard): Promise<StoreSnapshot> {
    return invoke<StoreSnapshot>("outbox_discard", { change });
  },
};
