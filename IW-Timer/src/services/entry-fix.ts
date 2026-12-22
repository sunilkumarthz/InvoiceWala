import type {
  EntryPayload,
  OutboxDiscard,
  OutboxFix,
  OutboxItem,
  OutboxMove,
  ProjectRecord,
  TaskInput,
  TaskItem,
} from "../types/records.ts";
import { sessionEnd } from "./sync-engine.ts";
import { formatShortDuration } from "./timer-calculator.ts";

/**
 * Correcting, splitting, moving or discarding an outbox entry the server rejected (History → Fix, Move, Discard).
 * Kept free of Tauri and React so it runs under `node --test`.
 */

/** Longest entry the server accepts: TimeEntry::MAX_SECONDS (start to end at most 24 hours). */
export const MAX_ENTRY_SECONDS = 24 * 3600;

/** Server limits of the sync API (Api\TimeEntryController::syncOne). */
export const MAX_TASK_LENGTH = 255;
export const MAX_NOTES_LENGTH = 5000;

/** One part of the entry being fixed: its start and the seconds worked (end = start + seconds). */
export interface EditPart {
  started_at: string;
  duration_seconds: number;
}

export interface EntryEdit {
  task: string;
  notes: string;
  parts: EditPart[];
}

/** The entry as it is now: one part. */
export function editFromItem(item: Pick<OutboxItem, "payload">): EntryEdit {
  return {
    task: item.payload.task ?? "",
    notes: item.payload.notes ?? "",
    parts: [
      {
        started_at: item.payload.started_at,
        duration_seconds: Math.max(0, Math.floor(item.payload.duration_seconds ?? 0)),
      },
    ],
  };
}

/**
 * An old per-task entry (from the old timer) is corrected but never split: when the server answers that its copy
 * is invoiced, the sync sends the task's later sessions on their own, and split parts would count that time twice.
 */
export function canSplit(item: Pick<OutboxItem, "kind">): boolean {
  return item.kind !== "legacy_task";
}

function startMs(part: EditPart): number {
  return part.started_at ? new Date(part.started_at).getTime() : Number.NaN;
}

/** Splits a part at each local midnight, so every part stays within one day (and so within 24 hours). */
export function splitByDay(part: EditPart): EditPart[] {
  const start = startMs(part);
  let left = Math.max(0, Math.floor(part.duration_seconds));
  if (Number.isNaN(start) || left === 0) return [part];

  const parts: EditPart[] = [];
  let cursor = start;
  while (left > 0) {
    const midnight = new Date(cursor);
    midnight.setHours(24, 0, 0, 0);
    const seconds = Math.min(left, Math.max(1, Math.floor((midnight.getTime() - cursor) / 1000)));
    parts.push({
      started_at: parts.length === 0 ? part.started_at : new Date(cursor).toISOString(),
      duration_seconds: seconds,
    });
    cursor += seconds * 1000;
    left -= seconds;
  }
  return parts;
}

/** Whether any part runs past a local midnight (so "Split by day" changes something). */
export function crossesMidnight(parts: EditPart[]): boolean {
  return parts.some((part) => splitByDay(part).length > 1);
}

/** Splits a part into two halves, back to back. A part shorter than two seconds stays as it is. */
export function splitInHalf(part: EditPart): EditPart[] {
  const total = Math.max(0, Math.floor(part.duration_seconds));
  const start = startMs(part);
  if (total < 2 || Number.isNaN(start)) return [part];
  const first = Math.ceil(total / 2);
  return [
    { started_at: part.started_at, duration_seconds: first },
    { started_at: new Date(start + first * 1000).toISOString(), duration_seconds: total - first },
  ];
}

/** Why the server would refuse this part; null when it is fine. */
export function partProblem(part: EditPart, now: Date = new Date()): string | null {
  const start = startMs(part);
  if (Number.isNaN(start)) return "Enter a valid start time.";
  if (start > now.getTime()) return "The start time is in the future.";
  if (!Number.isInteger(part.duration_seconds) || part.duration_seconds <= 0) return "Enter the time worked.";
  if (part.duration_seconds > MAX_ENTRY_SECONDS) {
    return `${formatShortDuration(part.duration_seconds)} is more than 24 hours.`;
  }
  return null;
}

/** Everything that stops the edit from being saved; empty when it can be saved. */
export function editProblems(edit: EntryEdit, now: Date = new Date()): string[] {
  const problems: string[] = [];
  const taskLength = [...edit.task.trim()].length;
  if (taskLength === 0) problems.push("Enter a task name.");
  if (taskLength > MAX_TASK_LENGTH) problems.push(`The task name is ${taskLength} characters long; at most ${MAX_TASK_LENGTH}.`);
  const notesLength = [...edit.notes.trim()].length;
  if (notesLength > MAX_NOTES_LENGTH) problems.push(`The notes are ${notesLength} characters long; at most ${MAX_NOTES_LENGTH}.`);
  if (edit.parts.length === 0) problems.push("Keep at least one part.");

  edit.parts.forEach((part, index) => {
    const problem = partProblem(part, now);
    if (problem) problems.push(edit.parts.length > 1 ? `Part ${index + 1}: ${problem}` : problem);
  });
  return problems;
}

export function totalSeconds(parts: EditPart[]): number {
  return parts.reduce((sum, part) => sum + Math.max(0, Math.floor(part.duration_seconds)), 0);
}

/**
 * The store change for a checked edit. The first part keeps the entry's uuid, so the server updates its copy;
 * every other part is a new entry with a new uuid.
 */
export function buildOutboxFix(item: Pick<OutboxItem, "id" | "entry_uuid" | "payload">, edit: EntryEdit, newUuid: () => string): OutboxFix {
  const task = edit.task.trim();
  const notes = edit.notes.trim();
  return {
    outbox_id: item.id,
    entry_uuid: item.entry_uuid,
    parts: edit.parts.map((part, index) => {
      const uuid = index === 0 ? item.entry_uuid : newUuid();
      const seconds = Math.max(0, Math.floor(part.duration_seconds));
      const endedAt = sessionEnd(part.started_at, seconds);
      const payload: EntryPayload = {
        ...item.payload,
        uuid,
        task,
        notes: notes || null,
        started_at: part.started_at,
        ended_at: endedAt,
        duration_seconds: seconds,
      };
      return { uuid, started_at: part.started_at, ended_at: endedAt, duration_seconds: seconds, remark: notes, payload };
    }),
  };
}

/** What a move needs from the project an entry moves to. */
export type MoveTarget = Pick<ProjectRecord, "id" | "name" | "billable">;

type MoveTask = Pick<TaskItem, "id" | "projectId" | "title" | "status" | "billable">;

/** Why the entry cannot move to this project; null when it can. */
export function moveProblem(item: Pick<OutboxItem, "payload">, project: MoveTarget | null | undefined): string | null {
  if (!project) return "Pick the project to move it to.";
  if (project.id === item.payload.project_id) return "The entry is in this project already. Pick another one.";
  return null;
}

function titleKey(title: string): string {
  return title.trim().replace(/\s+/g, " ").toLowerCase();
}

/**
 * The store change that moves an entry to another project; its uuid, times, task name and notes stay.
 * A work session joins the task of that project with the same name (case and spaces ignored) and takes its billable
 * flag, or a new task of that name is made (status of the task it leaves, billable flag of the project).
 * Other entries change only their project and billable flag: an old per-task entry stays with its old task.
 */
export function buildOutboxMove(
  item: Pick<OutboxItem, "id" | "entry_uuid" | "kind" | "task_id" | "payload">,
  project: MoveTarget,
  tasks: MoveTask[],
  newTaskId: () => string,
  now: Date = new Date()
): OutboxMove {
  const base = { outbox_id: item.id, entry_uuid: item.entry_uuid, project_id: project.id };
  if (item.kind !== "session") {
    return { ...base, billable: project.billable, task_id: null, new_task: null };
  }

  const title = item.payload.task?.trim() || "General Task";
  const existing = tasks.find((task) => task.projectId === project.id && titleKey(task.title) === titleKey(title));
  if (existing) {
    return { ...base, billable: existing.billable, task_id: existing.id, new_task: null };
  }

  const leaving = tasks.find((task) => task.id === item.task_id);
  const at = now.toISOString();
  const newTask: TaskInput = {
    id: newTaskId(),
    projectId: project.id,
    projectName: project.name,
    title,
    status: leaving?.status ?? "completed",
    billable: project.billable,
    currentRemark: "",
    createdAt: at,
    updatedAt: at,
  };
  return { ...base, billable: newTask.billable, task_id: newTask.id, new_task: newTask };
}

/** The store change that throws away a rejected entry (only the copy shown in History can be discarded). */
export function buildOutboxDiscard(item: Pick<OutboxItem, "id" | "entry_uuid">): OutboxDiscard {
  return { outbox_id: item.id, entry_uuid: item.entry_uuid };
}

function pad(value: number): string {
  return String(value).padStart(2, "0");
}

/** A time as the value of an `<input type="datetime-local">` (local time, to the minute); "" when invalid. */
export function toLocalInput(iso: string): string {
  const date = new Date(iso);
  if (!iso || Number.isNaN(date.getTime())) return "";
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** The ISO time of a `datetime-local` value (read as local time); "" when it is empty or incomplete. */
export function fromLocalInput(value: string): string {
  const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?$/.exec(value);
  if (!match) return "";
  const [, year, month, day, hours, minutes, seconds] = match;
  const date = new Date(Number(year), Number(month) - 1, Number(day), Number(hours), Number(minutes), Number(seconds ?? 0));
  return Number.isNaN(date.getTime()) ? "" : date.toISOString();
}
