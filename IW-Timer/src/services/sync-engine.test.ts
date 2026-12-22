import test from "node:test";
import assert from "node:assert/strict";
import { describeSync, planResults, runSync, SYNC_BATCH_LIMIT, type SyncDeps } from "./sync-engine.ts";
import type { ApplyOp, EntryPayload, OutboxItem, SyncResultRow, WorkSession } from "../types/records.ts";

function payload(uuid: string, overrides: Partial<EntryPayload> = {}): EntryPayload {
  return {
    uuid,
    project_id: 3,
    task: "Checkout",
    notes: null,
    started_at: "2026-12-18T09:00:00.000Z",
    ended_at: "2026-12-18T09:30:00.000Z",
    duration_seconds: 1800,
    billable: true,
    ...overrides,
  };
}

function item(id: number, uuid: string, overrides: Partial<OutboxItem> = {}): OutboxItem {
  return {
    id,
    entry_uuid: uuid,
    kind: "session",
    task_id: "task-1",
    payload: payload(uuid),
    attempts: 0,
    last_error: null,
    rejected: false,
    created_at: "2026-12-18T09:30:00.000Z",
    last_attempt_at: null,
    sessions: [],
    ...overrides,
  };
}

function legacySession(uuid: string, startedAt: string, seconds: number): WorkSession {
  return {
    uuid,
    started_at: startedAt,
    ended_at: new Date(new Date(startedAt).getTime() + seconds * 1000).toISOString(),
    duration_seconds: seconds,
    remark: `${uuid} notes`,
    sync_status: "legacy",
  };
}

/** An in-memory outbox that behaves like the store: rows leave only on saved, locked or deleted. */
function fakeStore(initial: OutboxItem[], send: SyncDeps["send"]) {
  let rows = [...initial];
  let nextId = 100;
  const failed: { ids: number[]; error: string }[] = [];
  const applied: ApplyOp[] = [];
  const deps: SyncDeps = {
    take: async (limit) => rows.slice(0, limit),
    send,
    apply: async (ops) => {
      applied.push(...ops);
      for (const op of ops) {
        if (op.status === "rejected") {
          rows = rows.map((r) => (r.id === op.outbox_id ? { ...r, rejected: true, last_error: op.error } : r));
          continue;
        }
        rows = rows.filter((r) => r.id !== op.outbox_id);
        rows.push(...op.requeue.map((q) => item(nextId++, q.entry_uuid, { kind: q.kind, payload: q.payload })));
      }
    },
    markFailed: async (ids, error) => {
      failed.push({ ids, error });
    },
  };
  return { deps, failed, applied, rows: () => rows };
}

const answer = (uuid: string, status: SyncResultRow["status"], extra: Partial<SyncResultRow> = {}): SyncResultRow => ({
  uuid,
  status,
  ...extra,
});

test("planResults maps each answer to its outbox row", () => {
  const items = [item(1, "a"), item(2, "b"), item(3, "c"), item(4, "d"), item(5, "e")];
  const results: SyncResultRow[] = [
    answer("a", "saved", { entry: { ...payload("a"), id: 41 } }),
    answer("b", "locked"),
    answer("c", "rejected", { errors: { project_id: ["The selected project id is invalid."] } }),
    answer("d", "deleted"),
  ];

  const plan = planResults(items, results);

  assert.deepStrictEqual(
    plan.ops.map((op) => [op.outbox_id, op.status, op.error, op.server_id]),
    [
      [1, "saved", null, 41],
      [2, "locked", null, null],
      [3, "rejected", "The selected project id is invalid.", null],
      [4, "deleted", null, null],
    ]
  );
  assert.deepStrictEqual(plan.unanswered, [5], "No answer: counted as a failed attempt, kept");
});

test("planResults matches by uuid when the answers come in another order", () => {
  const plan = planResults([item(1, "A-1"), item(2, "b-2")], [answer("b-2", "rejected"), answer("a-1", "saved")]);
  assert.deepStrictEqual(
    plan.ops.map((op) => [op.outbox_id, op.status]),
    [
      [1, "saved"],
      [2, "rejected"],
    ]
  );
  assert.strictEqual(plan.ops[1].error, "Rejected by the server.");
});

test("A locked old per-task entry sends the sessions tracked after its upload as new entries", () => {
  const sessions = [
    legacySession("old-1", "2026-12-01T09:00:00.000Z", 3600),
    legacySession("old-2", "2026-12-02T09:00:00.000Z", 1800),
    legacySession("late-1", "2026-12-05T10:00:00.000Z", 900),
  ];
  const legacy = item(7, "task-1", { kind: "legacy_task", payload: payload("task-1", { task: "Old task" }), sessions });
  // The server copy ended on 2 Dec at 15:00 IST (09:30 UTC), before late-1 started.
  const serverEntry = { ...payload("task-1"), id: 9, ended_at: "2026-12-02T15:00:00+05:30", invoiced: true };

  const plan = planResults([legacy], [answer("task-1", "locked", { entry: serverEntry })]);

  assert.strictEqual(plan.ops[0].status, "locked");
  assert.deepStrictEqual(
    plan.ops[0].requeue.map((q) => [q.entry_uuid, q.kind, q.payload.started_at, q.payload.ended_at, q.payload.task]),
    [["late-1", "session", "2026-12-05T10:00:00.000Z", "2026-12-05T10:15:00.000Z", "Old task"]]
  );
});

test("A saved old per-task entry sends nothing more", () => {
  const legacy = item(7, "task-1", {
    kind: "legacy_task",
    sessions: [legacySession("old-1", "2026-12-01T09:00:00.000Z", 60)],
  });
  const plan = planResults([legacy], [answer("task-1", "saved", { entry: { ...payload("task-1"), id: 9 } })]);
  assert.deepStrictEqual(plan.ops[0].requeue, []);
});

test("runSync keeps everything when the server is down, and sends it again next round", async () => {
  let serverUp = false;
  const store = fakeStore([item(1, "a"), item(2, "b")], async (entries) => {
    if (!serverUp) throw new Error("Network unreachable / connection refused");
    return entries.map((e) => answer(e.uuid, "saved"));
  });

  const offline = await runSync(store.deps);
  assert.strictEqual(offline.error, "Network unreachable / connection refused");
  assert.strictEqual(offline.failed, 2);
  assert.deepStrictEqual(store.failed[0].ids, [1, 2]);
  assert.strictEqual(store.rows().length, 2, "Nothing leaves the outbox without an answer");

  serverUp = true;
  const online = await runSync(store.deps);
  assert.strictEqual(online.error, null);
  assert.strictEqual(online.saved, 2);
  assert.strictEqual(store.rows().length, 0);
});

test("runSync keeps rejected entries and sends requeued old sessions in the same round", async () => {
  const legacy = item(3, "task-1", {
    kind: "legacy_task",
    sessions: [legacySession("late-1", "2026-12-05T10:00:00.000Z", 900)],
  });
  const sent: string[][] = [];
  const store = fakeStore([item(1, "a"), item(2, "bad"), legacy], async (entries) => {
    sent.push(entries.map((e) => e.uuid));
    return entries.map((e) => {
      if (e.uuid === "bad") return answer(e.uuid, "rejected", { errors: { started_at: ["The start time is in the future."] } });
      if (e.uuid === "task-1") return answer(e.uuid, "locked", { entry: { ...payload("task-1"), id: 9, ended_at: "2026-12-02T09:00:00Z" } });
      return answer(e.uuid, "saved");
    });
  });

  const summary = await runSync(store.deps);

  assert.deepStrictEqual(sent, [["a", "bad", "task-1"], ["bad", "late-1"]]);
  assert.deepStrictEqual(
    [summary.saved, summary.locked, summary.rejected, summary.requeued],
    [2, 1, 2, 1],
    "late-1 was saved in the second pass; bad was rejected in both"
  );
  assert.deepStrictEqual(store.rows().map((r) => [r.entry_uuid, r.rejected, r.last_error]), [
    ["bad", true, "The start time is in the future."],
  ]);
});

test("runSync sends a full outbox in batches the server accepts", async () => {
  const items = Array.from({ length: SYNC_BATCH_LIMIT + 20 }, (_, i) => item(i + 1, `u-${i}`));
  const batchSizes: number[] = [];
  const store = fakeStore(items, async (entries) => {
    batchSizes.push(entries.length);
    return entries.map((e) => answer(e.uuid, "saved"));
  });

  const summary = await runSync(store.deps);

  assert.deepStrictEqual(batchSizes, [SYNC_BATCH_LIMIT, 20]);
  assert.strictEqual(summary.saved, SYNC_BATCH_LIMIT + 20);
  assert.strictEqual(store.rows().length, 0);
});

test("describeSync tells the user what happened", () => {
  assert.strictEqual(describeSync({ sent: 0, saved: 0, locked: 0, deleted: 0, rejected: 0, requeued: 0, failed: 0, error: null }), "All entries are up to date!");
  assert.match(
    describeSync({ sent: 2, saved: 0, locked: 0, deleted: 0, rejected: 0, requeued: 0, failed: 2, error: "HTTP Error 500" }),
    /Server not reachable \(HTTP Error 500\)\. 2 entries are kept/
  );
  assert.strictEqual(
    describeSync({ sent: 3, saved: 2, locked: 0, deleted: 0, rejected: 1, requeued: 0, failed: 0, error: null }),
    "2 synced, 1 rejected (kept, see below)."
  );
});
