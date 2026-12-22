import type {
  ActiveTimer,
  EntryPayload,
  LegacyImport,
  OutboxInput,
  SessionInput,
  TaskInput,
  TaskItem,
  TimeEntryRecord,
  WorkSession,
} from "../types/records.ts";
import { outboxForSession, sessionEnd } from "./sync-engine.ts";

/**
 * Turns the localStorage data of the old timer into one import for the desktop store.
 *
 * The old timer sent one entry per task (uuid = task id) when the task was stopped. Each old task with time
 * gets one `legacy_task` outbox row with that uuid, so the server updates its copy instead of adding a second one.
 * When that copy is already invoiced, the sync sends the sessions it does not hold as entries of their own.
 */

export const LEGACY_KEYS = ["project_tasks_v2", "active_timer_session_v2", "local_time_entries"] as const;

export type LegacyKey = (typeof LEGACY_KEYS)[number];
export type LegacyRaw = Partial<Record<LegacyKey, string | null>>;

interface LegacyActiveState {
  activeTaskId?: string | null;
  isRunning?: boolean;
  sessionSeconds?: number;
  baseSeconds?: number;
  sessionStartedAt?: string | null;
  currentRemark?: string;
}

function parseJson<T>(value: string | null | undefined): T | null {
  if (!value) return null;
  try {
    return JSON.parse(value) as T;
  } catch {
    return null;
  }
}

function validDate(value: unknown): string | null {
  if (typeof value !== "string" || value === "") return null;
  return Number.isNaN(new Date(value).getTime()) ? null : value;
}

function seconds(value: unknown): number {
  return typeof value === "number" && Number.isFinite(value) ? Math.max(0, Math.floor(value)) : 0;
}

export function hasLegacyData(raw: LegacyRaw): boolean {
  return LEGACY_KEYS.some((key) => typeof raw[key] === "string" && raw[key] !== "");
}

export function buildLegacyImport(raw: LegacyRaw, newUuid: () => string, now: Date = new Date()): LegacyImport {
  const nowIso = now.toISOString();
  const seenUuids = new Set<string>();
  const uniqueUuid = (candidate: unknown): string => {
    let uuid = typeof candidate === "string" && candidate.trim() !== "" ? candidate.trim() : newUuid();
    while (seenUuids.has(uuid.toLowerCase())) uuid = newUuid();
    seenUuids.add(uuid.toLowerCase());
    return uuid;
  };

  const tasks: TaskInput[] = [];
  const sessions: SessionInput[] = [];
  const outbox: OutboxInput[] = [];
  const taskById = new Map<string, TaskInput>();

  const oldTasks = parseJson<Partial<TaskItem>[]>(raw.project_tasks_v2);
  for (const old of Array.isArray(oldTasks) ? oldTasks : []) {
    if (!old || typeof old.id !== "string" || typeof old.projectId !== "number" || typeof old.title !== "string") {
      continue;
    }
    if (taskById.has(old.id)) continue;

    const updatedAt = validDate(old.updatedAt) ?? nowIso;
    const task: TaskInput = {
      id: old.id,
      projectId: old.projectId,
      projectName: typeof old.projectName === "string" ? old.projectName : undefined,
      title: old.title,
      status: old.status === "completed" ? "completed" : "in_progress",
      billable: old.billable !== false,
      currentRemark: typeof old.currentRemark === "string" ? old.currentRemark : "",
      createdAt: validDate(old.createdAt) ?? updatedAt,
      updatedAt,
    };
    tasks.push(task);
    taskById.set(task.id, task);
    seenUuids.add(task.id.toLowerCase());

    const taskSessions: SessionInput[] = [];
    for (const s of Array.isArray(old.sessions) ? (old.sessions as Partial<WorkSession>[]) : []) {
      const startedAt = validDate(s?.started_at);
      const duration = seconds(s?.duration_seconds);
      if (!startedAt || duration === 0) continue;
      taskSessions.push({
        uuid: uniqueUuid(s.uuid),
        task_id: task.id,
        started_at: startedAt,
        ended_at: validDate(s.ended_at) ?? sessionEnd(startedAt, duration),
        duration_seconds: duration,
        remark: typeof s.remark === "string" ? s.remark : "",
        sync_status: "legacy",
      });
    }

    // Time in the old total without a session record still counts: keep it as one earlier session.
    const recorded = taskSessions.reduce((sum, s) => sum + s.duration_seconds, 0);
    const missing = seconds(old.totalSeconds) - recorded;
    if (missing > 0) {
      const endMs = new Date(updatedAt).getTime();
      taskSessions.push({
        uuid: uniqueUuid(null),
        task_id: task.id,
        started_at: new Date(endMs - missing * 1000).toISOString(),
        ended_at: updatedAt,
        duration_seconds: missing,
        remark: "Earlier time (old timer)",
        sync_status: "legacy",
      });
    }
    sessions.push(...taskSessions);

    const total = recorded + Math.max(0, missing);
    if (total > 0) {
      const lastEndMs = Math.max(...taskSessions.map((s) => new Date(s.ended_at).getTime()));
      const endedAt = new Date(lastEndMs).toISOString();
      const payload: EntryPayload = {
        uuid: task.id,
        project_id: task.projectId,
        task: task.title.trim() || "General Task",
        notes: task.currentRemark?.trim() || null,
        started_at: new Date(lastEndMs - total * 1000).toISOString(),
        ended_at: endedAt,
        duration_seconds: total,
        billable: task.billable,
      };
      outbox.push({ entry_uuid: task.id, kind: "legacy_task", task_id: task.id, payload });
    }
  }

  // Unsent entries of the old timer. One for a known task is covered by that task's row above.
  const oldEntries = parseJson<Partial<TimeEntryRecord>[]>(raw.local_time_entries);
  for (const entry of Array.isArray(oldEntries) ? oldEntries : []) {
    if (!entry || typeof entry.uuid !== "string" || typeof entry.project_id !== "number") continue;
    if (taskById.has(entry.uuid) || outbox.some((o) => o.entry_uuid === entry.uuid)) continue;
    const duration = seconds(entry.duration_seconds);
    const endedAt = validDate(entry.ended_at);
    const startedAt = validDate(entry.started_at) ?? (endedAt ? new Date(new Date(endedAt).getTime() - duration * 1000).toISOString() : null);
    if (!startedAt || duration === 0) continue;
    outbox.push({
      entry_uuid: entry.uuid,
      kind: "entry",
      task_id: null,
      payload: {
        uuid: entry.uuid,
        project_id: entry.project_id,
        task: typeof entry.task === "string" && entry.task.trim() ? entry.task.trim() : "General Task",
        notes: typeof entry.notes === "string" && entry.notes.trim() ? entry.notes.trim() : null,
        started_at: startedAt,
        ended_at: endedAt ?? sessionEnd(startedAt, duration),
        duration_seconds: duration,
        billable: entry.billable !== false,
      },
    });
  }

  // The running or paused timer.
  let active: ActiveTimer | null = null;
  const state = parseJson<LegacyActiveState>(raw.active_timer_session_v2);
  const activeTask = state && typeof state.activeTaskId === "string" ? taskById.get(state.activeTaskId) : undefined;
  if (state && activeTask) {
    const remark = typeof state.currentRemark === "string" ? state.currentRemark : "";
    const startedAt = validDate(state.sessionStartedAt);
    if (state.isRunning && startedAt) {
      active = { taskId: activeTask.id, startedAt, remark };
    } else {
      active = { taskId: activeTask.id, startedAt: null, remark };
      // Auto-paused with time not yet added to the task: that time becomes a new session.
      const pausedSeconds = seconds(state.sessionSeconds ?? state.baseSeconds);
      if (pausedSeconds > 0) {
        const start = startedAt ?? new Date(now.getTime() - pausedSeconds * 1000).toISOString();
        const session: SessionInput = {
          uuid: uniqueUuid(null),
          task_id: activeTask.id,
          started_at: start,
          ended_at: sessionEnd(start, pausedSeconds),
          duration_seconds: pausedSeconds,
          remark,
          sync_status: "pending",
        };
        sessions.push(session);
        outbox.push(outboxForSession(activeTask, session));
      }
    }
  }

  return {
    tasks,
    sessions,
    outbox,
    active,
    raw: JSON.stringify(raw),
  };
}
