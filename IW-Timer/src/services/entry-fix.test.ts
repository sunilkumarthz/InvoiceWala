import test from "node:test";
import assert from "node:assert/strict";
import {
  buildOutboxDiscard,
  buildOutboxFix,
  buildOutboxMove,
  canSplit,
  crossesMidnight,
  editFromItem,
  editProblems,
  fromLocalInput,
  MAX_ENTRY_SECONDS,
  moveProblem,
  splitByDay,
  splitInHalf,
  toLocalInput,
  totalSeconds,
  type EntryEdit,
} from "./entry-fix.ts";
import { runSync, type SyncDeps } from "./sync-engine.ts";
import type {
  EntryPayload,
  OutboxDiscard,
  OutboxFix,
  OutboxItem,
  OutboxMove,
  SyncResultRow,
  TaskItem,
} from "../types/records.ts";

const HOUR = 3600;
const NOW = new Date(2026, 11, 18, 12, 0, 0);
/** A project deleted on the website: the server rejects its entries. */
const DELETED_PROJECT = 3;

/** A local time (the split follows local midnights, so the tests do not depend on the time zone). */
const local = (day: number, hours: number, minutes = 0) => new Date(2026, 11, day, hours, minutes, 0).toISOString();

function rejectedItem(id: number, uuid: string, startedAt: string, seconds: number, overrides: Partial<OutboxItem> = {}): OutboxItem {
  return {
    id,
    entry_uuid: uuid,
    kind: "session",
    task_id: "task-1",
    payload: {
      uuid,
      project_id: 3,
      task: "Checkout",
      notes: "Forgot to stop",
      started_at: startedAt,
      ended_at: new Date(new Date(startedAt).getTime() + seconds * 1000).toISOString(),
      duration_seconds: seconds,
      billable: true,
    },
    attempts: 1,
    last_error: "One entry can be at most 24 hours long.",
    rejected: true,
    created_at: startedAt,
    last_attempt_at: startedAt,
    sessions: [],
    ...overrides,
  };
}

function uuids(): () => string {
  let n = 0;
  return () => `new-${++n}`;
}

test("splitByDay cuts a run at each local midnight and keeps every second", () => {
  const parts = splitByDay({ started_at: local(14, 18), duration_seconds: 32 * HOUR });

  assert.deepStrictEqual(parts, [
    { started_at: local(14, 18), duration_seconds: 6 * HOUR },
    { started_at: local(15, 0), duration_seconds: 24 * HOUR },
    { started_at: local(16, 0), duration_seconds: 2 * HOUR },
  ]);
  assert.strictEqual(totalSeconds(parts), 32 * HOUR);
  assert.ok(parts.every((p) => p.duration_seconds <= MAX_ENTRY_SECONDS));
});

test("splitByDay keeps the original start text of the first part and leaves a run within one day alone", () => {
  const start = "2026-12-14T12:30:00+05:30";
  assert.strictEqual(splitByDay({ started_at: start, duration_seconds: 40 * HOUR })[0].started_at, start);

  const sameDay = { started_at: local(14, 9), duration_seconds: 8 * HOUR };
  assert.deepStrictEqual(splitByDay(sameDay), [sameDay]);
  assert.strictEqual(crossesMidnight([sameDay]), false);
  assert.strictEqual(crossesMidnight([{ started_at: local(14, 23), duration_seconds: 2 * HOUR }]), true);
});

test("splitInHalf makes two back-to-back parts", () => {
  assert.deepStrictEqual(splitInHalf({ started_at: local(14, 9), duration_seconds: 7 * HOUR + 1 }), [
    { started_at: local(14, 9), duration_seconds: 3.5 * HOUR + 1 },
    { started_at: new Date(new Date(local(14, 12, 30)).getTime() + 1000).toISOString(), duration_seconds: 3.5 * HOUR },
  ]);
  const tiny = { started_at: local(14, 9), duration_seconds: 1 };
  assert.deepStrictEqual(splitInHalf(tiny), [tiny]);
});

test("editProblems lists what the server would refuse", () => {
  const ok: EntryEdit = { task: "Checkout", notes: "", parts: [{ started_at: local(17, 9), duration_seconds: 3 * HOUR }] };
  assert.deepStrictEqual(editProblems(ok, NOW), []);
  assert.deepStrictEqual(editProblems({ ...ok, parts: [{ started_at: local(17, 9), duration_seconds: MAX_ENTRY_SECONDS }] }, NOW), [], "exactly 24 h is accepted");

  assert.deepStrictEqual(
    editProblems(
      {
        task: "  ",
        notes: "",
        parts: [
          { started_at: local(14, 9), duration_seconds: 30 * HOUR },
          { started_at: local(19, 9), duration_seconds: HOUR },
          { started_at: "", duration_seconds: HOUR },
          { started_at: local(17, 9), duration_seconds: 0 },
        ],
      },
      NOW
    ),
    [
      "Enter a task name.",
      "Part 1: 30h 0m is more than 24 hours.",
      "Part 2: The start time is in the future.",
      "Part 3: Enter a valid start time.",
      "Part 4: Enter the time worked.",
    ]
  );
  assert.deepStrictEqual(editProblems({ ...ok, task: "x".repeat(256) }, NOW), ["The task name is 256 characters long; at most 255."]);
  assert.deepStrictEqual(editProblems({ ...ok, parts: [] }, NOW), ["Keep at least one part."]);
});

test("buildOutboxFix keeps the entry's uuid on the first part and gives the others new ones", () => {
  const item = rejectedItem(7, "run-1", local(14, 18), 32 * HOUR);
  const edit = editFromItem(item);
  assert.deepStrictEqual(edit, {
    task: "Checkout",
    notes: "Forgot to stop",
    parts: [{ started_at: local(14, 18), duration_seconds: 32 * HOUR }],
  });

  const fix = buildOutboxFix(item, { task: " Checkout page ", notes: " ", parts: splitByDay(edit.parts[0]) }, uuids());

  assert.strictEqual(fix.outbox_id, 7);
  assert.strictEqual(fix.entry_uuid, "run-1");
  assert.deepStrictEqual(
    fix.parts.map((p) => [p.uuid, p.started_at, p.ended_at, p.duration_seconds, p.remark]),
    [
      ["run-1", local(14, 18), local(15, 0), 6 * HOUR, ""],
      ["new-1", local(15, 0), local(16, 0), 24 * HOUR, ""],
      ["new-2", local(16, 0), local(16, 2), 2 * HOUR, ""],
    ]
  );
  for (const part of fix.parts) {
    assert.deepStrictEqual(part.payload, {
      uuid: part.uuid,
      project_id: 3,
      task: "Checkout page",
      notes: null,
      started_at: part.started_at,
      ended_at: part.ended_at,
      duration_seconds: part.duration_seconds,
      billable: true,
    });
  }
});

test("An old per-task entry can be corrected but not split", () => {
  assert.strictEqual(canSplit({ kind: "legacy_task" }), false);
  assert.strictEqual(canSplit({ kind: "session" }), true);
  assert.strictEqual(canSplit({ kind: "entry" }), true);
});

test("datetime-local values are local times to the minute", () => {
  assert.strictEqual(toLocalInput(local(14, 18, 5)), "2026-12-14T18:05");
  assert.strictEqual(fromLocalInput("2026-12-14T18:05"), local(14, 18, 5));
  assert.strictEqual(fromLocalInput("2026-12-14T18:05:30"), new Date(2026, 11, 14, 18, 5, 30).toISOString());
  assert.strictEqual(toLocalInput(""), "");
  assert.strictEqual(fromLocalInput(""), "");
  assert.strictEqual(fromLocalInput("2026-12-14"), "");
});

/** Answers like POST /api/v1/time-entries/sync: start to end at most 24 h, no start in the future, known project. */
async function server(entries: EntryPayload[], deletedProjects: number[] = []): Promise<SyncResultRow[]> {
  return entries.map((e): SyncResultRow => {
    if (deletedProjects.includes(e.project_id)) {
      return { uuid: e.uuid, status: "rejected", errors: { project_id: ["The selected project id is invalid."] } };
    }
    const start = new Date(e.started_at).getTime();
    if ((new Date(e.ended_at).getTime() - start) / 1000 > MAX_ENTRY_SECONDS) {
      return { uuid: e.uuid, status: "rejected", errors: { ended_at: ["One entry can be at most 24 hours long."] } };
    }
    if (start > NOW.getTime() + 5 * 60 * 1000) {
      return { uuid: e.uuid, status: "rejected", errors: { started_at: ["The start time is in the future."] } };
    }
    return { uuid: e.uuid, status: "saved" };
  });
}

/** An outbox that behaves like the store (src-tauri/src/store.rs), including `fix_outbox`, `move_outbox`, `discard_outbox`. */
function fakeOutbox(initial: OutboxItem[], deletedProjects: number[] = []) {
  let rows = [...initial];
  let nextId = 100;
  const sent: string[][] = [];
  const deps: SyncDeps = {
    take: async (limit) => [...rows].sort((a, b) => Number(a.rejected) - Number(b.rejected) || a.id - b.id).slice(0, limit),
    send: async (entries) => {
      sent.push(entries.map((e) => e.uuid));
      return server(entries, deletedProjects);
    },
    apply: async (ops) => {
      for (const op of ops) {
        rows =
          op.status === "rejected"
            ? rows.map((r) => (r.id === op.outbox_id ? { ...r, rejected: true, last_error: op.error } : r))
            : rows.filter((r) => r.id !== op.outbox_id);
      }
    },
    markFailed: async () => undefined,
  };
  const fix = (change: OutboxFix) => {
    const row = rows.find((r) => r.id === change.outbox_id && r.entry_uuid === change.entry_uuid);
    if (!row) throw new Error("This entry was sent or changed in the meantime.");
    rows = rows.filter((r) => r !== row);
    for (const [index, part] of change.parts.entries()) {
      rows.push({
        ...row,
        id: nextId++,
        entry_uuid: part.uuid,
        kind: index === 0 || row.kind === "session" ? row.kind : "entry",
        payload: part.payload,
        attempts: 0,
        last_error: null,
        rejected: false,
      });
    }
  };
  const waiting = (id: number, uuid: string) => {
    const row = rows.find((r) => r.id === id && r.entry_uuid === uuid);
    if (!row) throw new Error("This entry was sent or changed in the meantime.");
    return row;
  };
  const move = (change: OutboxMove) => {
    const row = waiting(change.outbox_id, change.entry_uuid);
    rows = rows.filter((r) => r !== row);
    rows.push({
      ...row,
      id: nextId++,
      task_id: change.task_id ?? row.task_id,
      payload: { ...row.payload, project_id: change.project_id, billable: change.billable },
      attempts: 0,
      last_error: null,
      rejected: false,
    });
  };
  const discard = (change: OutboxDiscard) => {
    const row = waiting(change.outbox_id, change.entry_uuid);
    if (!row.rejected) throw new Error("Only an entry the server refused can be discarded.");
    rows = rows.filter((r) => r !== row);
  };
  return { deps, fix, move, discard, sent, rows: () => rows };
}

test("A rejected 30-hour run, split by day, is accepted on the next sync", async () => {
  const item = rejectedItem(1, "run-1", local(14, 20), 30 * HOUR);
  const outbox = fakeOutbox([item, rejectedItem(2, "other", local(17, 9), HOUR, { rejected: false, last_error: null })]);

  const before = await runSync(outbox.deps);
  assert.deepStrictEqual([before.saved, before.rejected], [1, 1], "unchanged, the long run is rejected again");

  const edit = editFromItem(item);
  const parts = edit.parts.flatMap(splitByDay);
  assert.deepStrictEqual(editProblems({ ...edit, parts }, NOW), []);
  outbox.fix(buildOutboxFix(item, { ...edit, parts }, uuids()));

  const after = await runSync(outbox.deps);
  assert.deepStrictEqual([after.saved, after.rejected], [3, 0]);
  assert.deepStrictEqual(outbox.sent.at(-1), ["run-1", "new-1", "new-2"]);
  assert.deepStrictEqual(outbox.rows(), [], "nothing left to send");
});

test("A rejected run shortened to the real work time is accepted on the next sync", async () => {
  const item = rejectedItem(1, "run-1", local(16, 9), 27 * HOUR);
  const outbox = fakeOutbox([item]);

  const edit = { ...editFromItem(item), parts: [{ started_at: local(16, 9), duration_seconds: 3 * HOUR }] };
  outbox.fix(buildOutboxFix(item, edit, uuids()));
  const summary = await runSync(outbox.deps);

  assert.deepStrictEqual([summary.saved, summary.rejected], [1, 0]);
  assert.deepStrictEqual(outbox.rows(), []);
});

function task(id: string, projectId: number, title: string, overrides: Partial<TaskItem> = {}): TaskItem {
  return {
    id,
    projectId,
    title,
    status: "in_progress",
    totalSeconds: 0,
    billable: true,
    sessions: [],
    createdAt: local(1, 9),
    updatedAt: local(1, 9),
    ...overrides,
  };
}

const PROJECT_GONE = "The selected project id is invalid.";
const shop = { id: 9, name: "Shop 2", billable: false };

test("moveProblem asks for a project other than the entry's own", () => {
  const item = rejectedItem(1, "run-1", local(16, 9), HOUR);
  assert.strictEqual(moveProblem(item, null), "Pick the project to move it to.");
  assert.strictEqual(moveProblem(item, { id: 3, name: "Old", billable: true }), "The entry is in this project already. Pick another one.");
  assert.strictEqual(moveProblem(item, shop), null);
});

test("A moved work session joins the task of the same name in the new project", () => {
  const item = rejectedItem(7, "run-1", local(16, 9), HOUR, { last_error: PROJECT_GONE });
  const tasks = [
    task("task-1", 3, "Checkout"),
    task("other-project", 5, "Checkout"),
    task("task-9", 9, "  checkout ", { billable: true, status: "completed" }),
  ];

  const change = buildOutboxMove(item, shop, tasks, () => assert.fail("no new task is needed"));

  assert.deepStrictEqual(change, {
    outbox_id: 7,
    entry_uuid: "run-1",
    project_id: 9,
    billable: true,
    task_id: "task-9",
    new_task: null,
  });
});

test("A moved work session gets a new task when the new project has none of that name", () => {
  const item = rejectedItem(7, "run-1", local(16, 9), HOUR);
  const tasks = [task("task-1", 3, "Checkout"), task("task-9", 9, "Checkout page")];

  const change = buildOutboxMove(item, shop, tasks, () => "task-new", NOW);

  assert.deepStrictEqual(change, {
    outbox_id: 7,
    entry_uuid: "run-1",
    project_id: 9,
    billable: false,
    task_id: "task-new",
    new_task: {
      id: "task-new",
      projectId: 9,
      projectName: "Shop 2",
      title: "Checkout",
      status: "in_progress",
      billable: false,
      currentRemark: "",
      createdAt: NOW.toISOString(),
      updatedAt: NOW.toISOString(),
    },
  });
});

test("An old per-task entry or an entry without a task changes only its project", () => {
  for (const kind of ["legacy_task", "entry"] as const) {
    const item = rejectedItem(7, "old-1", local(16, 9), HOUR, { kind });
    const change = buildOutboxMove(item, shop, [task("task-9", 9, "Checkout")], () => assert.fail("no task"));
    assert.deepStrictEqual(change, {
      outbox_id: 7,
      entry_uuid: "old-1",
      project_id: 9,
      billable: false,
      task_id: null,
      new_task: null,
    });
  }
});

test("An entry of a deleted project is accepted once moved; a discarded one is never sent", async () => {
  const moved = rejectedItem(1, "run-1", local(16, 9), 2 * HOUR, { rejected: false, last_error: null });
  const dropped = rejectedItem(2, "run-2", local(17, 9), HOUR, { rejected: false, last_error: null });
  const outbox = fakeOutbox([moved, dropped], [DELETED_PROJECT]);

  const before = await runSync(outbox.deps);
  assert.deepStrictEqual([before.saved, before.rejected], [0, 2]);
  const [first, second] = outbox.rows();
  assert.strictEqual(first.last_error, PROJECT_GONE);
  assert.throws(() => outbox.discard(buildOutboxDiscard({ ...second, id: 99 })), /changed in the meantime/);

  outbox.move(buildOutboxMove(first, shop, [task("task-1", DELETED_PROJECT, "Checkout")], () => "task-new", NOW));
  outbox.discard(buildOutboxDiscard(second));
  const after = await runSync(outbox.deps);

  assert.deepStrictEqual([after.sent, after.saved, after.rejected], [1, 1, 0]);
  assert.deepStrictEqual(outbox.sent.at(-1), ["run-1"], "the discarded entry is not sent");
  assert.deepStrictEqual(outbox.rows(), []);
});
