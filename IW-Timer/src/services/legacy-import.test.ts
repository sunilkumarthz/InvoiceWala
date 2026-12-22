import test from "node:test";
import assert from "node:assert/strict";
import { buildLegacyImport, hasLegacyData } from "./legacy-import.ts";

const NOW = new Date("2026-12-18T12:00:00.000Z");

function uuids() {
  let n = 0;
  return () => `00000000-0000-4000-8000-${String(++n).padStart(12, "0")}`;
}

const oldTask = {
  id: "11111111-1111-4111-8111-111111111111",
  projectId: 4,
  projectName: "Shop",
  title: "Checkout bugfix",
  status: "completed",
  totalSeconds: 2700,
  billable: true,
  currentRemark: "Done",
  sessions: [
    {
      uuid: "aaaaaaaa-0000-4000-8000-000000000002",
      started_at: "2026-12-02T10:00:00.000Z",
      ended_at: "2026-12-02T10:15:00.000Z",
      duration_seconds: 900,
      remark: "Second",
    },
    {
      uuid: "aaaaaaaa-0000-4000-8000-000000000001",
      started_at: "2026-12-01T10:00:00.000Z",
      ended_at: "2026-12-01T10:30:00.000Z",
      duration_seconds: 1800,
      remark: "First",
    },
  ],
  createdAt: "2026-12-01T09:00:00.000Z",
  updatedAt: "2026-12-02T10:15:00.000Z",
};

test("Old tasks move in with their sessions, and one update of the old per-task entry is queued", () => {
  const data = buildLegacyImport({ project_tasks_v2: JSON.stringify([oldTask]) }, uuids(), NOW);

  assert.strictEqual(data.tasks.length, 1);
  assert.strictEqual(data.tasks[0].status, "completed");
  assert.deepStrictEqual(
    data.sessions.map((s) => [s.uuid, s.duration_seconds, s.sync_status]),
    [
      ["aaaaaaaa-0000-4000-8000-000000000002", 900, "legacy"],
      ["aaaaaaaa-0000-4000-8000-000000000001", 1800, "legacy"],
    ]
  );
  assert.strictEqual(data.outbox.length, 1);
  const legacy = data.outbox[0];
  assert.strictEqual(legacy.kind, "legacy_task");
  assert.strictEqual(legacy.entry_uuid, oldTask.id, "Same uuid as before: the server updates, no duplicate");
  assert.deepStrictEqual(
    [legacy.payload.started_at, legacy.payload.ended_at, legacy.payload.duration_seconds, legacy.payload.notes],
    ["2026-12-02T09:30:00.000Z", "2026-12-02T10:15:00.000Z", 2700, "Done"]
  );
  assert.ok(data.raw.includes("Checkout bugfix"), "The original text is kept as a backup");
});

test("Time in the old total without a session record is kept as an earlier session", () => {
  const data = buildLegacyImport(
    { project_tasks_v2: JSON.stringify([{ ...oldTask, totalSeconds: 3000 }]) },
    uuids(),
    NOW
  );
  const extra = data.sessions.find((s) => s.remark === "Earlier time (old timer)");
  assert.ok(extra);
  assert.strictEqual(extra.duration_seconds, 300);
  assert.strictEqual(data.outbox[0].payload.duration_seconds, 3000);
});

test("Unsent old entries: the task's own one is covered, others are kept as they are", () => {
  const orphan = {
    uuid: "22222222-2222-4222-8222-222222222222",
    project_id: 5,
    task: "Call with client",
    notes: null,
    started_at: "2026-12-10T08:00:00.000Z",
    ended_at: "2026-12-10T09:00:00.000Z",
    duration_seconds: 3600,
    billable: false,
  };
  const ownEntry = { ...orphan, uuid: oldTask.id, project_id: 4 };

  const data = buildLegacyImport(
    { project_tasks_v2: JSON.stringify([oldTask]), local_time_entries: JSON.stringify([ownEntry, orphan]) },
    uuids(),
    NOW
  );

  assert.deepStrictEqual(
    data.outbox.map((o) => [o.entry_uuid, o.kind]),
    [
      [oldTask.id, "legacy_task"],
      [orphan.uuid, "entry"],
    ]
  );
  assert.strictEqual(data.outbox[1].payload.billable, false);
  assert.strictEqual(data.outbox[1].task_id, null);
});

test("A running timer keeps its start time", () => {
  const data = buildLegacyImport(
    {
      project_tasks_v2: JSON.stringify([oldTask]),
      active_timer_session_v2: JSON.stringify({
        activeTaskId: oldTask.id,
        isRunning: true,
        sessionSeconds: 50,
        sessionStartedAt: "2026-12-18T11:00:00.000Z",
        currentRemark: "Typing",
      }),
    },
    uuids(),
    NOW
  );
  assert.deepStrictEqual(data.active, { taskId: oldTask.id, startedAt: "2026-12-18T11:00:00.000Z", remark: "Typing" });
});

test("Time held by an auto-paused timer becomes a new session that is sent on its own", () => {
  const data = buildLegacyImport(
    {
      project_tasks_v2: JSON.stringify([oldTask]),
      active_timer_session_v2: JSON.stringify({
        activeTaskId: oldTask.id,
        isRunning: false,
        sessionSeconds: 420,
        sessionStartedAt: "2026-12-18T11:00:00.000Z",
        currentRemark: "Idle break",
      }),
    },
    uuids(),
    NOW
  );

  assert.deepStrictEqual(data.active, { taskId: oldTask.id, startedAt: null, remark: "Idle break" });
  const paused = data.sessions.find((s) => s.sync_status === "pending");
  assert.ok(paused);
  assert.strictEqual(paused.ended_at, "2026-12-18T11:07:00.000Z");
  const queued = data.outbox.find((o) => o.entry_uuid === paused.uuid);
  assert.ok(queued);
  assert.strictEqual(queued.kind, "session");
  assert.strictEqual(queued.payload.duration_seconds, 420);
});

test("Broken or missing values are skipped without failing the import", () => {
  assert.strictEqual(hasLegacyData({ project_tasks_v2: null, local_time_entries: null }), false);
  assert.strictEqual(hasLegacyData({ local_time_entries: "[]" }), true);

  const data = buildLegacyImport(
    {
      project_tasks_v2: "{not json",
      active_timer_session_v2: JSON.stringify({ activeTaskId: "missing-task", isRunning: true }),
      local_time_entries: JSON.stringify([{ uuid: 5 }, null]),
    },
    uuids(),
    NOW
  );
  assert.deepStrictEqual([data.tasks, data.sessions, data.outbox, data.active], [[], [], [], null]);
  assert.ok(data.raw.includes("{not json"));
});
