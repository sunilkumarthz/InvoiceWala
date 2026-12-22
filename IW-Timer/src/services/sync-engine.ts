import type {
  ApplyOp,
  EntryPayload,
  OutboxInput,
  OutboxItem,
  SyncResultRow,
  SyncStatus,
  TaskItem,
  WorkSession,
} from "../types/records.ts";

/**
 * Sends the outbox to POST /api/v1/time-entries/sync and turns the per-entry answers into store updates.
 * Kept free of Tauri and fetch so it runs under `node --test`.
 */

/** Most entries the server accepts in one sync call. */
export const SYNC_BATCH_LIMIT = 500;

/** Time between automatic sync rounds. */
export const SYNC_INTERVAL_MS = 5 * 60 * 1000;

const KNOWN_STATUSES: SyncStatus[] = ["saved", "locked", "deleted", "rejected"];

/** End of a session: its start plus the seconds worked (idle time already taken off). */
export function sessionEnd(startedAt: string, seconds: number): string {
  return new Date(new Date(startedAt).getTime() + Math.max(0, Math.floor(seconds)) * 1000).toISOString();
}

export interface EntryBase {
  project_id: number;
  task: string;
  billable: boolean;
}

type SessionTimes = Pick<WorkSession, "uuid" | "started_at" | "duration_seconds" | "remark">;

/**
 * One entry per work session, with the session's own uuid and real start.
 * The server works the duration out from start and end, so the end is start + seconds worked.
 */
export function entryForSession(base: EntryBase, session: SessionTimes): EntryPayload {
  return {
    uuid: session.uuid,
    project_id: base.project_id,
    task: base.task.trim() || "General Task",
    notes: session.remark?.trim() || null,
    started_at: session.started_at,
    ended_at: sessionEnd(session.started_at, session.duration_seconds),
    duration_seconds: Math.max(0, Math.floor(session.duration_seconds)),
    billable: base.billable,
  };
}

export function outboxForSession(
  task: Pick<TaskItem, "id" | "projectId" | "title" | "billable">,
  session: SessionTimes
): OutboxInput {
  return {
    entry_uuid: session.uuid,
    kind: "session",
    task_id: task.id,
    payload: entryForSession({ project_id: task.projectId, task: task.title, billable: task.billable }, session),
  };
}

/**
 * Sessions of an old per-task entry that the server copy does not hold:
 * those that started at or after the end of that copy (time tracked after its last upload).
 */
export function uncoveredSessions(sessions: WorkSession[], serverEndedAt: string | null | undefined): WorkSession[] {
  if (!serverEndedAt) return [];
  const end = new Date(serverEndedAt).getTime();
  if (Number.isNaN(end)) return [];
  return sessions.filter((s) => new Date(s.started_at).getTime() >= end);
}

/** The validation messages of a rejected entry, as one line. */
export function describeErrors(errors: Record<string, string[]> | undefined): string {
  const messages = Object.values(errors ?? {}).flat().filter(Boolean);
  return messages.length > 0 ? messages.join(" ") : "Rejected by the server.";
}

export interface SyncPlan {
  ops: ApplyOp[];
  /** Outbox ids the server sent no usable answer for: counted as a failed attempt. */
  unanswered: number[];
}

/** Matches each sent outbox row with its answer. The server answers in the order the entries were sent. */
export function planResults(items: OutboxItem[], results: SyncResultRow[]): SyncPlan {
  const byUuid = new Map<string, SyncResultRow>();
  for (const row of results) {
    if (row && typeof row.uuid === "string") byUuid.set(row.uuid.toLowerCase(), row);
  }

  const ops: ApplyOp[] = [];
  const unanswered: number[] = [];

  items.forEach((item, index) => {
    const uuid = item.entry_uuid.toLowerCase();
    const inOrder = results[index];
    const row =
      inOrder && (inOrder.uuid === null || inOrder.uuid?.toLowerCase() === uuid) ? inOrder : byUuid.get(uuid);

    if (!row || !KNOWN_STATUSES.includes(row.status)) {
      unanswered.push(item.id);
      return;
    }

    let requeue: OutboxInput[] = [];
    if (item.kind === "legacy_task" && (row.status === "locked" || row.status === "deleted")) {
      const base: EntryBase = {
        project_id: item.payload.project_id,
        task: item.payload.task,
        billable: item.payload.billable,
      };
      requeue = uncoveredSessions(item.sessions, row.entry?.ended_at).map((session) => ({
        entry_uuid: session.uuid,
        kind: "session",
        task_id: item.task_id,
        payload: entryForSession(base, session),
      }));
    }

    ops.push({
      outbox_id: item.id,
      status: row.status,
      error: row.status === "rejected" ? describeErrors(row.errors) : null,
      server_id: typeof row.entry?.id === "number" ? row.entry.id : null,
      requeue,
    });
  });

  return { ops, unanswered };
}

export interface SyncDeps {
  take(limit: number): Promise<OutboxItem[]>;
  send(entries: EntryPayload[]): Promise<SyncResultRow[]>;
  apply(ops: ApplyOp[]): Promise<void>;
  markFailed(ids: number[], error: string): Promise<void>;
}

export interface SyncSummary {
  sent: number;
  saved: number;
  locked: number;
  deleted: number;
  rejected: number;
  requeued: number;
  failed: number;
  /** Set when the server could not be reached or refused the whole batch. */
  error: string | null;
}

export function emptySummary(): SyncSummary {
  return { sent: 0, saved: 0, locked: 0, deleted: 0, rejected: 0, requeued: 0, failed: 0, error: null };
}

function errorMessage(err: unknown): string {
  if (err instanceof Error && err.message) return err.message;
  return typeof err === "string" && err ? err : "Sync failed.";
}

/**
 * One sync round. Nothing leaves the outbox unless the server answered saved, locked or deleted for it.
 * Another pass runs only for entries added by this round (old sessions to send on their own) or a full batch.
 */
export async function runSync(deps: SyncDeps, maxPasses = 5): Promise<SyncSummary> {
  const summary = emptySummary();

  for (let pass = 0; pass < maxPasses; pass++) {
    const items = await deps.take(SYNC_BATCH_LIMIT);
    if (items.length === 0) break;

    let results: SyncResultRow[];
    try {
      results = await deps.send(items.map((item) => item.payload));
    } catch (err) {
      summary.error = errorMessage(err);
      summary.failed += items.length;
      await deps.markFailed(
        items.map((item) => item.id),
        summary.error
      );
      break;
    }

    summary.sent += items.length;
    const plan = planResults(items, Array.isArray(results) ? results : []);
    await deps.apply(plan.ops);
    if (plan.unanswered.length > 0) {
      summary.failed += plan.unanswered.length;
      await deps.markFailed(plan.unanswered, "The server sent no answer for this entry.");
    }

    let requeued = 0;
    for (const op of plan.ops) {
      summary[op.status] += 1;
      requeued += op.requeue.length;
    }
    summary.requeued += requeued;

    if (requeued === 0 && items.length < SYNC_BATCH_LIMIT) break;
  }

  return summary;
}

/** A short line for the user about the last sync. */
export function describeSync(summary: SyncSummary | null): string {
  if (!summary) return "Sync could not run. See the message above.";
  if (summary.error) {
    return `Server not reachable (${summary.error}). ${summary.failed} entr${
      summary.failed === 1 ? "y is" : "ies are"
    } kept on this computer and sent again in the next round.`;
  }
  if (summary.sent === 0) return "All entries are up to date!";

  const parts: string[] = [];
  if (summary.saved) parts.push(`${summary.saved} synced`);
  if (summary.locked) parts.push(`${summary.locked} already invoiced`);
  if (summary.deleted) parts.push(`${summary.deleted} deleted on the website`);
  if (summary.requeued) parts.push(`${summary.requeued} later session${summary.requeued === 1 ? "" : "s"} sent on their own`);
  if (summary.rejected) parts.push(`${summary.rejected} rejected (kept, see below)`);
  if (summary.failed) parts.push(`${summary.failed} not answered (sent again next round)`);
  return `${summary.rejected || summary.failed ? "" : "✓ "}${parts.join(", ")}.`;
}
