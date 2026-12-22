export interface InvoiceRecord {
  id: number;
  invoice_number: string;
  profile_id?: number;
  client_id?: number | null;
  client_name: string;
  type?: string;
  total_amount: number;
  subtotal?: number;
  status: "draft" | "sent" | "paid" | "overdue" | "cancelled";
  due_date: string;
  invoice_date?: string;
  created_at: string;
}

/** A client or business from GET /api/v1/clients or /api/v1/businesses. */
export interface NamedRecord {
  id: number;
  name: string;
}

/**
 * One page of an API resource collection (`Resource::collection($query->paginate())`):
 * rows in `data`, page numbers in `meta`. `from`/`to` are null when the page is empty.
 */
export interface LaravelPaginatedResponse<T> {
  data: T[];
  links: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
  meta: {
    current_page: number;
    from: number | null;
    last_page: number;
    links: { url: string | null; label: string; page: number | null; active: boolean }[];
    path: string;
    per_page: number;
    to: number | null;
    total: number;
  };
}

export interface ProjectRecord {
  id: number;
  name: string;
  code: string;
  client?: {
    id: number;
    name: string;
  };
  client_name?: string;
  billing_type: "hourly" | "monthly_hours" | "fixed";
  billing_type_label?: string;
  hourly_rate: number | null;
  monthly_hours: number | null;
  monthly_fee: number | null;
  fixed_cost: number | null;
  billable: boolean;
  status?: string;
}

/** Where a work session stands with the server. `legacy` = part of an old per-task entry. */
export type SessionSyncStatus = "pending" | "synced" | "locked" | "deleted" | "rejected" | "legacy";

export interface WorkSession {
  uuid: string;
  started_at: string;
  ended_at: string | null;
  duration_seconds: number;
  remark: string;
  sync_status?: SessionSyncStatus;
  sync_error?: string | null;
}

export interface TaskItem {
  id: string; // uuid
  projectId: number;
  projectName?: string;
  title: string;
  status: "in_progress" | "completed";
  totalSeconds: number;
  billable: boolean;
  currentRemark?: string;
  sessions: WorkSession[];
  createdAt: string;
  updatedAt: string;
}

export interface TimeEntryRecord {
  id?: number;
  uuid: string;
  project_id: number;
  project_name?: string;
  client_name?: string;
  project?: {
    id: number;
    name: string;
    code?: string;
  };
  task: string;
  notes?: string | null;
  started_at: string;
  ended_at: string | null;
  duration_seconds: number;
  billable: boolean;
  is_synced?: boolean;
}

/** One entry as sent to POST /api/v1/time-entries/sync. */
export interface EntryPayload {
  uuid: string;
  project_id: number;
  task: string;
  notes: string | null;
  started_at: string;
  ended_at: string;
  duration_seconds: number;
  billable: boolean;
}

/** session = one work session; legacy_task = an old per-task entry; entry = an old unsent entry without a task. */
export type OutboxKind = "session" | "legacy_task" | "entry";

export interface OutboxItem {
  id: number;
  entry_uuid: string;
  kind: OutboxKind;
  task_id: string | null;
  payload: EntryPayload;
  attempts: number;
  last_error: string | null;
  rejected: boolean;
  created_at: string;
  last_attempt_at: string | null;
  /** For legacy_task: the sessions the old entry covers. */
  sessions: WorkSession[];
}

export interface OutboxInput {
  entry_uuid: string;
  kind: OutboxKind;
  task_id: string | null;
  payload: EntryPayload;
}

/** The task being timed. startedAt is the start of the current run, null while paused. */
export interface ActiveTimer {
  taskId: string;
  startedAt: string | null;
  remark: string;
}

export interface StoreSnapshot {
  tasks: TaskItem[];
  active: ActiveTimer | null;
  outbox: OutboxItem[];
}

export interface SessionInput {
  uuid: string;
  task_id: string;
  started_at: string;
  ended_at: string;
  duration_seconds: number;
  remark: string;
  sync_status?: SessionSyncStatus;
}

export type TaskInput = Omit<TaskItem, "totalSeconds" | "sessions">;

export type ActiveChange =
  | { action: "keep" }
  | { action: "clear" }
  | ({ action: "set" } & ActiveTimer)
  | { action: "remark"; taskId: string; remark: string };

/** The timer a step was computed from; the store refuses the step when the timer has changed since. */
export interface ExpectedTimer {
  taskId: string | null;
  startedAt: string | null;
}

/** One timer step, saved by the desktop store in one transaction. */
export interface StoreCommit {
  tasks?: TaskInput[];
  sessions?: SessionInput[];
  outbox?: OutboxInput[];
  active?: ActiveChange;
  expect?: ExpectedTimer;
}

export interface LegacyImport {
  tasks: TaskInput[];
  sessions: SessionInput[];
  outbox: OutboxInput[];
  active: ActiveTimer | null;
  raw: string;
}

export type SyncStatus = "saved" | "locked" | "deleted" | "rejected";

/** The server's answer for one entry of a sync batch. */
export interface SyncResultRow {
  uuid: string | null;
  status: SyncStatus;
  errors?: Record<string, string[]>;
  entry?: TimeEntryRecord & { ended_at: string | null; invoiced?: boolean; deleted?: boolean };
}

export interface ApplyOp {
  outbox_id: number;
  status: SyncStatus;
  error: string | null;
  server_id: number | null;
  requeue: OutboxInput[];
}

/** One part of an outbox entry corrected or split in History. A session entry gets these times on its session row. */
export interface FixPartInput {
  uuid: string;
  started_at: string;
  ended_at: string;
  duration_seconds: number;
  remark: string;
  payload: EntryPayload;
}

/** A corrected or split outbox entry. The first part keeps the entry's uuid; the store saves it in one transaction. */
export interface OutboxFix {
  outbox_id: number;
  entry_uuid: string;
  parts: FixPartInput[];
}

/** An outbox entry moved to another project in History (e.g. its project was deleted on the website). */
export interface OutboxMove {
  outbox_id: number;
  entry_uuid: string;
  project_id: number;
  /** Sent with an entry that has no session; a session entry takes the billable flag of its new task. */
  billable: boolean;
  /** For a session entry: the task of that project the session moves to. */
  task_id: string | null;
  /** That task when it does not exist yet; the store creates it in the same transaction. */
  new_task: TaskInput | null;
}

/** A rejected outbox entry thrown away in History: it is never sent and its time is no longer counted. */
export interface OutboxDiscard {
  outbox_id: number;
  entry_uuid: string;
}
