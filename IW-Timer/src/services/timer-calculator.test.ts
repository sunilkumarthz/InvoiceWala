import test from "node:test";
import assert from "node:assert/strict";
import {
  calculateLiveTaskTotal,
  formatTime,
  formatShortDuration,
  deductIdleTime,
  computePauseState,
  computeStopState,
  runSecondsBetween,
  sessionCommit,
  pauseStep,
  autoPauseStep,
  resumeStep,
} from "./timer-calculator.ts";
import type { TaskItem } from "../types/records.ts";

function createMockTask(overrides: Partial<TaskItem> = {}): TaskItem {
  return {
    id: "test-task-uuid-1234",
    projectId: 1,
    projectName: "Test Project",
    title: "Checkout bugfix",
    status: "in_progress",
    totalSeconds: 0,
    billable: true,
    currentRemark: "",
    sessions: [],
    createdAt: new Date().toISOString(),
    updatedAt: new Date().toISOString(),
    ...overrides,
  };
}

test("formatTime formats seconds into HH:MM:SS", () => {
  assert.strictEqual(formatTime(0), "00:00:00");
  assert.strictEqual(formatTime(59), "00:00:59");
  assert.strictEqual(formatTime(60), "00:01:00");
  assert.strictEqual(formatTime(3600), "01:00:00");
  assert.strictEqual(formatTime(3665), "01:01:05");
});

test("formatShortDuration formats duration into human readable format", () => {
  assert.strictEqual(formatShortDuration(45), "45s");
  assert.strictEqual(formatShortDuration(150), "2m 30s");
  assert.strictEqual(formatShortDuration(3600), "1h 0m");
  assert.strictEqual(formatShortDuration(5400), "1h 30m");
});

test("deductIdleTime deducts idle seconds correctly", () => {
  assert.strictEqual(deductIdleTime(1000, 600), 400);
  assert.strictEqual(deductIdleTime(300, 600), 0); // Doesn't drop below 0
  assert.strictEqual(deductIdleTime(500, 0), 500);
});

test("calculateLiveTaskTotal combines prior total with current running slice", () => {
  assert.strictEqual(calculateLiveTaskTotal(0, 0), 0);
  assert.strictEqual(calculateLiveTaskTotal(0, 45), 45);
  assert.strictEqual(calculateLiveTaskTotal(600, 300), 900);
  assert.strictEqual(calculateLiveTaskTotal(600, 0), 600);
});

test("Use Case 1: Start -> Pause -> Resume -> Stop (User's reported issue)", () => {
  let task = createMockTask({ title: "Fix checkout session" });

  // 1. User starts task and works for 10 minutes (600 seconds)
  const firstInterval = 600;
  const pause1 = computePauseState(task, firstInterval, new Date().toISOString(), "First interval");
  task = pause1.updatedTask;

  assert.strictEqual(task.totalSeconds, 600, "Task total should be 600s after first pause");
  assert.strictEqual(task.sessions.length, 1, "Should have 1 recorded work session");
  assert.strictEqual(task.sessions[0].duration_seconds, 600);

  // 2. User resumes and works for another 15 minutes (900 seconds)
  const secondInterval = 900;
  const liveTotalDuringSecondRun = calculateLiveTaskTotal(task.totalSeconds, secondInterval);
  assert.strictEqual(liveTotalDuringSecondRun, 1500, "Live digital clock must show 1500s (25 mins)");

  // 3. User clicks Stop & Finish Task
  const stopResult = computeStopState(
    task,
    secondInterval,
    true, // is active task
    new Date().toISOString(),
    "Completed session",
    "completed"
  );

  assert.strictEqual(stopResult.combinedTotalSeconds, 1500, "Combined total MUST be 1500s (25 mins), not just 900s");
  assert.strictEqual(stopResult.updatedTask.totalSeconds, 1500);
  assert.strictEqual(stopResult.updatedTask.status, "completed");
  assert.strictEqual(stopResult.updatedTask.sessions.length, 2, "Both intervals must be in task sessions");

  // Each work session is its own entry for InvoiceWala; together they hold the full 1500s
  const entries = stopResult.updatedTask.sessions.map(
    (s) => sessionCommit(stopResult.updatedTask, s).outbox[0].payload
  );
  assert.strictEqual(entries.reduce((sum, e) => sum + e.duration_seconds, 0), 1500);
  assert.ok(entries.every((e) => e.task === "Fix checkout session"));
  assert.ok(entries.every((e) => e.uuid !== task.id), "No entry reuses the task id");
  assert.strictEqual(new Set(entries.map((e) => e.uuid)).size, 2, "Each session has its own uuid");
});

test("Use Case 2: Multiple Pauses & Resumes", () => {
  let task = createMockTask();

  // Run 5m -> Pause
  task = computePauseState(task, 300, new Date().toISOString(), "Part 1").updatedTask;
  assert.strictEqual(task.totalSeconds, 300);

  // Resume -> Run 10m -> Pause
  task = computePauseState(task, 600, new Date().toISOString(), "Part 2").updatedTask;
  assert.strictEqual(task.totalSeconds, 900);

  // Resume -> Run 15m -> Stop
  const stopResult = computeStopState(task, 900, true, new Date().toISOString(), "Part 3 done", "completed");

  assert.strictEqual(stopResult.combinedTotalSeconds, 1800, "Total must be 300 + 600 + 900 = 1800s (30m)");
  assert.strictEqual(stopResult.finalSession?.duration_seconds, 900, "Only the last run is a new session");
  assert.strictEqual(stopResult.updatedTask.sessions.length, 3);
});

test("Use Case 3: Stop while paused (Stop without resuming)", () => {
  let task = createMockTask();

  // Run 20m (1200s) -> Pause
  task = computePauseState(task, 1200, new Date().toISOString(), "Design completed").updatedTask;
  assert.strictEqual(task.totalSeconds, 1200);

  // Stop while paused (currentRunSeconds = 0)
  const stopResult = computeStopState(task, 0, true, null, "Final sign-off", "completed");

  assert.strictEqual(stopResult.combinedTotalSeconds, 1200, "Must preserve the 1200s even when stopped while paused");
  assert.strictEqual(stopResult.finalSession, null, "The 1200s were already queued as a session at the pause");
  assert.strictEqual(stopResult.updatedTask.sessions.length, 1);
  assert.strictEqual(stopResult.updatedTask.status, "completed");
});

test("Use Case 4: Normal Start -> Stop without pausing", () => {
  const task = createMockTask();

  // Run 15m (900s) -> Stop directly
  const stopResult = computeStopState(task, 900, true, new Date().toISOString(), "Quick fix", "completed");

  assert.strictEqual(stopResult.combinedTotalSeconds, 900);
  assert.strictEqual(stopResult.finalSession?.duration_seconds, 900);
  assert.strictEqual(stopResult.updatedTask.sessions.length, 1);
});

test("Use Case 5: Switching tasks preserves independent accumulated times", () => {
  let taskA = createMockTask({ id: "task-a", title: "Task A" });
  let taskB = createMockTask({ id: "task-b", title: "Task B" });

  // Work on Task A for 10m -> Pause
  taskA = computePauseState(taskA, 600, null, "Task A 1st slice").updatedTask;

  // Work on Task B for 20m -> Pause
  taskB = computePauseState(taskB, 1200, null, "Task B 1st slice").updatedTask;

  // Switch back to Task A, run for 5m -> Stop
  const stopA = computeStopState(taskA, 300, true, null, "Task A finished", "completed");
  assert.strictEqual(stopA.combinedTotalSeconds, 900, "Task A must be 600 + 300 = 900s");

  // Switch back to Task B, run for 10m -> Stop
  const stopB = computeStopState(taskB, 600, true, null, "Task B finished", "completed");
  assert.strictEqual(stopB.combinedTotalSeconds, 1800, "Task B must be 1200 + 600 = 1800s");
});

test("Use Case 6: Auto-pause with idle deduction and resume", () => {
  let task = createMockTask();

  // Run 12 minutes (720s)
  let runSeconds = 720;
  // Auto-pause detected 10 minutes (600s) of idle time
  runSeconds = deductIdleTime(runSeconds, 600); // 120s of active work remaining
  task = computePauseState(task, runSeconds, null, "Auto-paused interval").updatedTask;

  assert.strictEqual(task.totalSeconds, 120);

  // Resume and run 5 minutes (300s) -> Stop
  const stopResult = computeStopState(task, 300, true, null, "Auto-resumed work finished", "completed");
  assert.strictEqual(stopResult.combinedTotalSeconds, 420, "Total must be 120 + 300 = 420s (7m)");
});

test("Use Case 7: Zero-second accidental stop generates no corrupt entry", () => {
  const task = createMockTask();
  const stopResult = computeStopState(task, 0, true, null, "", "in_progress");

  assert.strictEqual(stopResult.combinedTotalSeconds, 0);
  assert.strictEqual(stopResult.finalSession, null, "Should not record a session for 0 seconds");
  assert.deepStrictEqual(sessionCommit(stopResult.updatedTask, stopResult.finalSession).outbox, []);
});

test("Use Case 8: A session keeps its real start and ends at start + seconds worked", () => {
  const task = createMockTask();
  const startedAt = "2026-12-18T09:00:00.000Z";
  const now = new Date("2026-12-18T09:30:00.000Z");

  // Ran 30 minutes, 10 of them idle: 20 minutes worked
  const worked = deductIdleTime(runSecondsBetween(startedAt, now.getTime()), 600);
  const { session } = computePauseState(task, worked, startedAt, "API work", now);

  assert.ok(session);
  assert.strictEqual(session.started_at, startedAt);
  assert.strictEqual(session.ended_at, "2026-12-18T09:20:00.000Z", "The idle time is not sent as work");
  assert.strictEqual(session.sync_status, "pending");

  const step = sessionCommit({ ...task, sessions: [session] }, session);
  assert.strictEqual(step.sessions[0].uuid, session.uuid);
  assert.strictEqual(step.outbox[0].entry_uuid, session.uuid);
  assert.strictEqual(step.outbox[0].kind, "session");
  assert.deepStrictEqual(
    {
      started_at: step.outbox[0].payload.started_at,
      ended_at: step.outbox[0].payload.ended_at,
      duration_seconds: step.outbox[0].payload.duration_seconds,
      notes: step.outbox[0].payload.notes,
      project_id: step.outbox[0].payload.project_id,
    },
    { started_at: startedAt, ended_at: "2026-12-18T09:20:00.000Z", duration_seconds: 1200, notes: "API work", project_id: 1 }
  );
});

test("Use Case 9: A run from a start time survives a restart (time from the clock, not from ticks)", () => {
  const startedAt = "2026-12-18T09:00:00.000Z";
  assert.strictEqual(runSecondsBetween(startedAt, new Date("2026-12-18T11:15:30.000Z").getTime()), 8130);
  assert.strictEqual(runSecondsBetween(startedAt, new Date("2026-12-18T08:00:00.000Z").getTime()), 0, "A clock set back never gives negative time");
  assert.strictEqual(runSecondsBetween("not a date", Date.now()), 0);
});

test("Use Case 10: Auto-pause takes the idle time off the end and states the running timer", () => {
  const task = createMockTask();
  const active = { taskId: task.id, startedAt: "2026-12-18T09:00:00.000Z", remark: "API work" };
  const now = new Date("2026-12-18T09:30:00.000Z").getTime();

  const step = autoPauseStep([task], active, now, 600, true);

  assert.ok(step);
  assert.deepStrictEqual(step.expect, { taskId: task.id, startedAt: "2026-12-18T09:00:00.000Z" }, "Refused if the timer changed since");
  assert.deepStrictEqual(step.active, { action: "set", taskId: task.id, startedAt: null, remark: "API work" });
  assert.strictEqual(step.sessions?.length, 1);
  assert.strictEqual(step.sessions?.[0].duration_seconds, 1200, "30 minutes run, 10 of them idle");
  assert.strictEqual(step.sessions?.[0].ended_at, "2026-12-18T09:20:00.000Z");
  assert.strictEqual(step.outbox?.[0].entry_uuid, step.sessions?.[0].uuid, "The session is saved with its outbox row");

  const kept = autoPauseStep([task], active, now, 600, false);
  assert.strictEqual(kept?.sessions?.[0].duration_seconds, 1800, "Idle time kept when deduction is off");
});

test("Use Case 11: Auto-pause needs a running timer; idle longer than the run pauses without an entry", () => {
  const task = createMockTask();
  const now = new Date("2026-12-18T09:30:00.000Z").getTime();

  assert.strictEqual(autoPauseStep([task], null, now, 600, true), null, "No timer");
  assert.strictEqual(autoPauseStep([task], { taskId: task.id, startedAt: null, remark: "" }, now, 600, true), null, "Already paused");

  const step = autoPauseStep([task], { taskId: task.id, startedAt: "2026-12-18T09:25:00.000Z", remark: "" }, now, 600, true);
  assert.ok(step);
  assert.deepStrictEqual(step.sessions, [], "Nothing worked: no session is sent");
  assert.deepStrictEqual(step.active, { action: "set", taskId: task.id, startedAt: null, remark: "" });
});

test("Use Case 12: A manual pause and a resume state the timer they change", () => {
  const task = createMockTask();
  const startedAt = "2026-12-18T09:00:00.000Z";

  const pause = pauseStep([task], { taskId: task.id, startedAt }, "Typed", new Date("2026-12-18T09:15:00.000Z").getTime());
  assert.strictEqual(pause.sessions?.[0].duration_seconds, 900, "No idle time taken off a manual pause");
  assert.strictEqual(pause.sessions?.[0].remark, "Typed");
  assert.deepStrictEqual(pause.expect, { taskId: task.id, startedAt });

  const resume = resumeStep(task.id, "Typed", "2026-12-18T09:40:00.000Z");
  assert.deepStrictEqual(resume, {
    active: { action: "set", taskId: task.id, startedAt: "2026-12-18T09:40:00.000Z", remark: "Typed" },
    expect: { taskId: task.id, startedAt: null },
  }, "Refused unless this task is still paused");
});
