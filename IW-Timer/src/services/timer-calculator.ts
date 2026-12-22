import type { ActiveTimer, ExpectedTimer, StoreCommit, TaskInput, TaskItem, WorkSession } from "../types/records.ts";
import { outboxForSession, sessionEnd } from "./sync-engine.ts";

/**
 * Pure calculation and state transition helpers for IW-Timer time tracking.
 * Ensures time before pause, after resume, and final stop are always combined accurately.
 */

/**
 * Calculates live total seconds for a task including any active unpaused run.
 */
export function calculateLiveTaskTotal(taskTotalSeconds: number, currentRunSeconds: number): number {
  return Math.max(0, taskTotalSeconds + Math.max(0, currentRunSeconds));
}

/**
 * Formats seconds into HH:MM:SS digital clock format.
 */
export function formatTime(secs: number): string {
  const safe = Math.max(0, Math.floor(secs));
  const h = Math.floor(safe / 3600);
  const m = Math.floor((safe % 3600) / 60);
  const s = safe % 60;
  return `${h.toString().padStart(2, "0")}:${m.toString().padStart(2, "0")}:${s.toString().padStart(2, "0")}`;
}

/**
 * Formats seconds into short human-readable string (e.g. "1h 15m" or "4m 20s" or "35s").
 */
export function formatShortDuration(secs: number): string {
  const safe = Math.max(0, Math.floor(secs));
  const h = Math.floor(safe / 3600);
  const m = Math.floor((safe % 3600) / 60);
  const s = safe % 60;

  if (h > 0) return `${h}h ${m}m`;
  if (m > 0) return `${m}m ${s}s`;
  return `${s}s`;
}

/**
 * Whole seconds of a run from its start to the given moment (never negative).
 */
export function runSecondsBetween(startedAt: string, endMs: number): number {
  const startMs = new Date(startedAt).getTime();
  if (Number.isNaN(startMs)) return 0;
  return Math.max(0, Math.floor((endMs - startMs) / 1000));
}

/**
 * Deducts idle seconds from session time (if setting enabled), ensuring it doesn't drop below 0.
 */
export function deductIdleTime(sessionSeconds: number, idleSeconds: number): number {
  return Math.max(0, sessionSeconds - Math.max(0, idleSeconds));
}

export interface PauseResult {
  updatedTask: TaskItem;
  session: WorkSession | null;
}

/**
 * A finished run as a work session: real start, end = start + seconds worked (idle time already taken off).
 */
function newSession(seconds: number, startedAt: string | null, remark: string, now: Date): WorkSession {
  const start = startedAt || new Date(now.getTime() - seconds * 1000).toISOString();
  return {
    uuid: crypto.randomUUID(),
    started_at: start,
    ended_at: sessionEnd(start, seconds),
    duration_seconds: seconds,
    remark,
    sync_status: "pending",
  };
}

/**
 * Computes state when a running active task is paused.
 * The run becomes a session of its own and is added to the task's totalSeconds.
 */
export function computePauseState(
  task: TaskItem,
  sessionSeconds: number,
  sessionStartedAt: string | null,
  remark: string,
  now: Date = new Date()
): PauseResult {
  const duration = Math.max(0, Math.floor(sessionSeconds));

  if (duration === 0) {
    return {
      updatedTask: {
        ...task,
        currentRemark: remark,
        updatedAt: now.toISOString(),
      },
      session: null,
    };
  }

  const session = newSession(duration, sessionStartedAt, remark.trim(), now);

  return {
    updatedTask: {
      ...task,
      totalSeconds: task.totalSeconds + duration,
      sessions: [session, ...task.sessions],
      currentRemark: remark,
      updatedAt: now.toISOString(),
    },
    session,
  };
}

export interface StopResult {
  updatedTask: TaskItem;
  combinedTotalSeconds: number;
  finalSession: WorkSession | null;
}

/**
 * Computes state when a task is stopped and confirmed in the completion modal.
 * The running interval (if any) becomes the final session; earlier sessions were recorded at each pause.
 */
export function computeStopState(
  task: TaskItem,
  currentRunSeconds: number,
  isCurrentActive: boolean,
  sessionStartedAt: string | null,
  remark: string,
  status: "completed" | "in_progress",
  now: Date = new Date()
): StopResult {
  const activeRun = isCurrentActive ? Math.max(0, Math.floor(currentRunSeconds)) : 0;
  const combinedTotalSeconds = task.totalSeconds + activeRun;
  const sessionRemark = remark.trim() || task.currentRemark?.trim() || "";

  const finalSession = activeRun > 0 ? newSession(activeRun, sessionStartedAt, sessionRemark, now) : null;

  return {
    updatedTask: {
      ...task,
      status,
      totalSeconds: combinedTotalSeconds,
      sessions: finalSession ? [finalSession, ...task.sessions] : task.sessions,
      currentRemark: remark.trim() || task.currentRemark,
      updatedAt: now.toISOString(),
    },
    combinedTotalSeconds,
    finalSession,
  };
}

/** The task fields the desktop store keeps (totals and sessions are worked out from the session rows). */
export function toTaskInput(task: TaskItem): TaskInput {
  return {
    id: task.id,
    projectId: task.projectId,
    projectName: task.projectName,
    title: task.title,
    status: task.status,
    billable: task.billable,
    currentRemark: task.currentRemark ?? "",
    createdAt: task.createdAt,
    updatedAt: task.updatedAt,
  };
}

/**
 * Store step that pauses the active timer at endMs: the run, minus the idle seconds, becomes a session.
 * The step states the timer it was made from, so the store refuses it when that timer has changed since.
 */
export function pauseStep(
  tasks: TaskItem[],
  timer: { taskId: string; startedAt: string | null },
  remark: string,
  endMs: number,
  idleSeconds = 0
): StoreCommit {
  const task = tasks.find((t) => t.id === timer.taskId);
  const result =
    task && timer.startedAt
      ? computePauseState(
          task,
          deductIdleTime(runSecondsBetween(timer.startedAt, endMs), idleSeconds),
          timer.startedAt,
          remark,
          new Date(endMs)
        )
      : null;
  const expect: ExpectedTimer = { taskId: timer.taskId, startedAt: timer.startedAt };

  return {
    ...(result ? sessionCommit(result.updatedTask, result.session) : {}),
    active: { action: "set", taskId: timer.taskId, startedAt: null, remark },
    expect,
  };
}

/**
 * Auto-pause step for the running timer, with the idle time taken off the end when deductIdle is set.
 * Null when no timer is running.
 */
export function autoPauseStep(
  tasks: TaskItem[],
  active: ActiveTimer | null,
  nowMs: number,
  idleSeconds: number,
  deductIdle: boolean
): StoreCommit | null {
  if (!active?.startedAt) return null;
  return pauseStep(tasks, active, active.remark, nowMs, deductIdle ? idleSeconds : 0);
}

/** Step that starts a new run of a paused task; the store refuses it unless that task is still the paused one. */
export function resumeStep(taskId: string, remark: string, startedAt: string): StoreCommit {
  return {
    active: { action: "set", taskId, startedAt, remark },
    expect: { taskId, startedAt: null },
  };
}

/** Store step for a task change and an optional finished session, with the session's outbox entry. */
export function sessionCommit(task: TaskItem, session: WorkSession | null): Required<Pick<StoreCommit, "tasks" | "sessions" | "outbox">> {
  if (!session) {
    return { tasks: [toTaskInput(task)], sessions: [], outbox: [] };
  }
  return {
    tasks: [toTaskInput(task)],
    sessions: [
      {
        uuid: session.uuid,
        task_id: task.id,
        started_at: session.started_at,
        ended_at: session.ended_at ?? sessionEnd(session.started_at, session.duration_seconds),
        duration_seconds: session.duration_seconds,
        remark: session.remark,
      },
    ],
    outbox: [outboxForSession(task, session)],
  };
}
