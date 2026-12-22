import { useState, useEffect, useRef } from "react";
import { useProjects } from "../hooks/useProjects";
import { useTimerStore } from "../hooks/useTimerStore";
import { useIdleAutoPause } from "../hooks/useIdleAutoPause";
import {
  Play,
  Pause,
  Square,
  Briefcase,
  Plus,
  CheckCircle2,
  Clock,
  ListTodo,
  ChevronDown,
  ChevronUp,
  DollarSign,
  Check,
  RotateCcw,
  MessageSquare,
  ListPlus,
  AlertTriangle,
} from "lucide-react";
import type { ProjectRecord, StoreCommit, TaskItem, WorkSession } from "../types/records";
import { TaskCompletionModal } from "../components/timer/TaskCompletionModal";
import { ProjectSelectCombobox } from "../components/ui/ProjectSelectCombobox";
import { ModernInput } from "../components/ui/ModernInput";
import {
  calculateLiveTaskTotal,
  formatTime,
  formatShortDuration,
  computePauseState,
  computeStopState,
  pauseStep,
  resumeStep,
  runSecondsBetween,
  sessionCommit,
  toTaskInput,
} from "../services/timer-calculator.ts";

/** Short sync label for a session in the task log; synced sessions show none. */
function sessionSyncLabel(session: WorkSession): { text: string; className: string } | null {
  switch (session.sync_status) {
    case "pending":
      return { text: "Not sent yet", className: "text-amber-400" };
    case "rejected":
      return { text: "Rejected", className: "text-rose-400" };
    case "locked":
      return { text: "Invoiced", className: "text-slate-400" };
    case "deleted":
      // Only a discard in History leaves a note on a deleted session; the server's "deleted" answer clears it.
      return {
        text: session.sync_error ? "Discarded" : "Deleted on website",
        className: "text-slate-500 line-through",
      };
    default:
      return null;
  }
}

export const TimerPage = () => {
  const { data: projects = [], isLoading: loadingProjects } = useProjects();
  const { snapshot, ready, error: storeError, commit, syncNow } = useTimerStore();
  const tasks = snapshot.tasks;
  const active = snapshot.active;

  // State
  const [selectedProjectId, setSelectedProjectId] = useState<number | "">("");
  const [newTaskTitle, setNewTaskTitle] = useState("");
  const [taskFilter, setTaskFilter] = useState<"all" | "in_progress" | "completed">("in_progress");
  const [currentRemark, setCurrentRemark] = useState("");
  const [expandedTaskId, setExpandedTaskId] = useState<string | null>(null);
  const [nowMs, setNowMs] = useState(() => Date.now());

  // Stop modal: while it is open the active run is held at the moment Stop was clicked.
  const [modalTask, setModalTask] = useState<TaskItem | null>(null);
  const [stopAtMs, setStopAtMs] = useState<number | null>(null);
  const [saveBanner, setSaveBanner] = useState<string | null>(null);

  // Active timer, as saved in the desktop store: the run's start is kept, so the time survives a restart.
  const activeTaskId = active?.taskId ?? null;
  const runStartedAt = active?.startedAt ?? null;
  /** The timer this render shows; each step states it so the store can refuse an outdated one. */
  const shownTimer = { taskId: activeTaskId, startedAt: runStartedAt };
  const saving = useRef(false);
  const isStopPending = modalTask !== null && modalTask.id === activeTaskId && stopAtMs !== null;
  const isTimerRunning = runStartedAt !== null && !isStopPending;
  const sessionSeconds = runStartedAt
    ? runSecondsBetween(runStartedAt, isStopPending && stopAtMs !== null ? stopAtMs : nowMs)
    : 0;

  const showBanner = (message: string, ms = 4000) => {
    setSaveBanner(message);
    setTimeout(() => setSaveBanner(null), ms);
  };

  /**
   * Saves a timer step (one at a time, so a double click cannot save a run twice).
   * A step with a new session is sent to the server right away when it is reachable.
   */
  const save = async (change: StoreCommit): Promise<boolean> => {
    if (saving.current) return false;
    saving.current = true;
    try {
      const saved = await commit(change);
      if (saved && (change.sessions?.length ?? 0) > 0) {
        void syncNow();
      }
      return saved;
    } finally {
      saving.current = false;
    }
  };

  /** Ends the active run at endMs: the worked time becomes a session. */
  const closeRun = (endMs: number) => {
    const task = tasks.find((t) => t.id === activeTaskId);
    if (!task || !runStartedAt) return null;
    return computePauseState(task, runSecondsBetween(runStartedAt, endMs), runStartedAt, currentRemark);
  };

  const pauseChange = (): StoreCommit | null =>
    activeTaskId ? pauseStep(tasks, { taskId: activeTaskId, startedAt: runStartedAt }, currentRemark, Date.now()) : null;

  /** Starts a new run of the paused active task. */
  const startRun = (taskId: string, remark: string) => {
    setNowMs(Date.now());
    return save(resumeStep(taskId, remark, new Date().toISOString()));
  };

  // 1. Idle detection runs for the whole app (useIdleAutoPause); the Stop dialog holds it while the run is held.
  const { isAutoPaused, setHold } = useIdleAutoPause();
  useEffect(() => {
    setHold(isStopPending);
    return () => setHold(false);
  }, [isStopPending, setHold]);

  // 2. Remark of the active task, loaded when the active task changes and saved shortly after typing
  const activeRemark = active?.remark ?? "";
  useEffect(() => {
    setCurrentRemark(activeRemark);
  }, [activeTaskId]); // eslint-disable-line react-hooks/exhaustive-deps -- only when another task becomes active

  useEffect(() => {
    if (!active || currentRemark === active.remark) return;
    const timer = setTimeout(() => {
      void commit({ active: { action: "remark", taskId: active.taskId, remark: currentRemark } });
    }, 800);
    return () => clearTimeout(timer);
  }, [currentRemark, active, commit]);

  // 3. Default project selection
  useEffect(() => {
    if (!selectedProjectId && projects.length > 0) {
      setSelectedProjectId(projects[0].id);
    }
  }, [projects, selectedProjectId]);

  // 4. Clock tick: the run time is worked out from its start, so a slow tick never loses time
  useEffect(() => {
    if (!isTimerRunning) return;
    setNowMs(Date.now());
    const timer = setInterval(() => setNowMs(Date.now()), 1000);
    return () => clearInterval(timer);
  }, [isTimerRunning]);

  const activeTask = tasks.find((t) => t.id === activeTaskId);
  const activeProject: ProjectRecord | undefined = projects.find(
    (p) => p.id === (activeTask?.projectId || Number(selectedProjectId))
  );

  // Live total combined seconds for the active task (prior paused intervals + current run)
  const liveActiveSeconds = calculateLiveTaskTotal(
    activeTask?.totalSeconds || 0,
    sessionSeconds
  );

  // -------------------------------------------------------------
  // Task Handlers
  // -------------------------------------------------------------
  const handleCreateTask = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newTaskTitle.trim() || !selectedProjectId) return;

    const proj = projects.find((p) => p.id === Number(selectedProjectId));
    const newTask: TaskItem = {
      id: crypto.randomUUID(),
      projectId: Number(selectedProjectId),
      projectName: proj?.name || "Project",
      title: newTaskTitle.trim(),
      status: "in_progress",
      totalSeconds: 0,
      billable: proj?.billable ?? true,
      currentRemark: "",
      sessions: [],
      createdAt: new Date().toISOString(),
      updatedAt: new Date().toISOString(),
    };

    if (await save({ tasks: [toTaskInput(newTask)] })) {
      setNewTaskTitle("");
    }
  };

  // Play / Resume Task
  const handlePlayTask = async (task: TaskItem) => {
    if (activeTaskId === task.id) {
      if (!runStartedAt) await startRun(task.id, currentRemark);
      return;
    }

    // Switching from another running task: its run is saved as a session in the same step
    const previous = runStartedAt ? closeRun(Date.now()) : null;
    setNowMs(Date.now());
    await save({
      ...(previous ? sessionCommit(previous.updatedTask, previous.session) : {}),
      active: { action: "set", taskId: task.id, startedAt: new Date().toISOString(), remark: task.currentRemark || "" },
      expect: shownTimer,
    });
  };

  const handlePause = async () => {
    const change = pauseChange();
    if (change) await save(change);
  };

  const handleResume = async () => {
    if (activeTaskId && !runStartedAt) await startRun(activeTaskId, currentRemark);
  };

  // Click Stop on Task -> Opens confirmation modal (the active run is held at this moment)
  const handleOpenStopModal = (task: TaskItem) => {
    setStopAtMs(activeTaskId === task.id && runStartedAt ? Date.now() : null);
    setModalTask(task);
  };

  // Closing without a choice keeps the timer going as before
  const handleCloseStopModal = () => {
    setModalTask(null);
    setStopAtMs(null);
  };

  // User makes decision in completion modal
  const handleConfirmTaskCompletion = async ({
    status,
    remark,
  }: {
    status: "completed" | "in_progress";
    remark: string;
  }) => {
    if (!modalTask) return;

    const task = tasks.find((t) => t.id === modalTask.id) ?? modalTask;
    const isCurrentActive = activeTaskId === task.id;
    const currentRunSeconds =
      isCurrentActive && runStartedAt ? runSecondsBetween(runStartedAt, stopAtMs ?? Date.now()) : 0;

    const { updatedTask, combinedTotalSeconds, finalSession } = computeStopState(
      task,
      currentRunSeconds,
      isCurrentActive,
      runStartedAt,
      remark,
      status
    );

    const saved = await save({
      ...sessionCommit(updatedTask, finalSession),
      ...(isCurrentActive ? { active: { action: "clear" as const }, expect: shownTimer } : {}),
    });
    // Not saved: the dialog stays open, so the choice can be made again (the error is shown above).
    if (!saved) return;
    handleCloseStopModal();

    if (combinedTotalSeconds === 0) {
      showBanner("✓ Task saved.");
      return;
    }

    setSaveBanner(`Work time (${formatShortDuration(combinedTotalSeconds)}) saved on this computer. Sending to InvoiceWala…`);
    const summary = await syncNow();
    showBanner(
      summary && !summary.error && summary.rejected === 0 && summary.failed === 0
        ? `✓ Work time (${formatShortDuration(combinedTotalSeconds)}) logged & synced to InvoiceWala!`
        : summary && !summary.error
        ? `Work time (${formatShortDuration(combinedTotalSeconds)}) saved. Some entries were not accepted: see History.`
        : `Work time (${formatShortDuration(combinedTotalSeconds)}) saved on this computer. It is sent when the server is reachable.`,
      5000
    );
  };

  // Filtered tasks for current project
  const projectTasks = tasks.filter((t) => {
    const matchesProject = selectedProjectId ? t.projectId === Number(selectedProjectId) : true;
    if (!matchesProject) return false;
    if (taskFilter === "all") return true;
    return t.status === taskFilter;
  });

  const totalTrackedForProject = tasks
    .filter((t) => (selectedProjectId ? t.projectId === Number(selectedProjectId) : true))
    .reduce((acc, t) => acc + t.totalSeconds, 0);

  const hourlyRate = activeProject?.hourly_rate || 0;
  const estimatedEarn = ((liveActiveSeconds / 3600) * hourlyRate).toFixed(2);

  return (
    <div className="max-w-4xl mx-auto space-y-6">
      {/* Local database problem: nothing can be saved until it is fixed */}
      {storeError && (
        <div className="p-3.5 bg-rose-950/80 border border-rose-500/40 rounded-xl text-xs text-rose-200 flex items-center gap-2 shadow-lg">
          <AlertTriangle className="w-4 h-4 text-rose-400 shrink-0" />
          <span>{storeError}</span>
        </div>
      )}

      {/* Save Notification */}
      {saveBanner && (
        <div className="p-3.5 bg-emerald-950/80 border border-emerald-500/40 rounded-xl text-xs text-emerald-300 flex items-center gap-2 animate-in fade-in duration-200 shadow-lg">
          <CheckCircle2 className="w-4 h-4 text-emerald-400 shrink-0" />
          <span>{saveBanner}</span>
        </div>
      )}

      {/* ============================================================== */}
      {/* 1. HERO ACTIVE TIMER SECTION                                   */}
      {/* ============================================================== */}
      <div className="rounded-2xl p-6 sm:p-7 border border-white/[0.08] bg-gradient-to-b from-[#0D1424] to-[#070B14] shadow-2xl relative overflow-hidden flex flex-col items-center justify-center">
        {/* Glow backdrop */}
        <div
          className={`absolute -top-14 -right-14 w-48 h-48 rounded-full blur-3xl pointer-events-none transition-all duration-700 ${
            isTimerRunning
              ? "bg-emerald-500/25 animate-pulse"
              : isAutoPaused
              ? "bg-amber-500/35 animate-pulse"
              : activeTaskId
              ? "bg-amber-500/20"
              : "bg-white/5"
          }`}
        />

        {/* Status Indicator */}
        <div className="flex items-center gap-2 mb-2 px-3.5 py-1 rounded-full bg-slate-950/80 border border-white/10 text-[11px] font-semibold tracking-wider uppercase">
          <span
            className={`w-2 h-2 rounded-full ${
              isTimerRunning
                ? "bg-emerald-400 animate-ping"
                : isAutoPaused
                ? "bg-amber-400 animate-pulse"
                : activeTaskId
                ? "bg-amber-400"
                : "bg-slate-500"
            }`}
          />
          <span
            className={
              isTimerRunning
                ? "text-emerald-400 font-bold"
                : isAutoPaused
                ? "text-amber-400 font-bold"
                : activeTaskId
                ? "text-amber-400 font-bold"
                : "text-slate-400"
            }
          >
            {isTimerRunning
              ? "Tracking Time"
              : isAutoPaused
              ? "Auto-Paused (Idle)"
              : activeTaskId
              ? "Paused"
              : "Select a Task to Start"}
          </span>
        </div>

        {/* Digital Clock Display */}
        <div className="my-1 flex items-center justify-center">
          <span className="font-mono text-[52px] sm:text-[60px] font-extrabold tracking-tight text-white tnum drop-shadow-md select-none">
            {formatTime(liveActiveSeconds)}
          </span>
        </div>

        {/* Active Task & Project Info Pill */}
        {activeTask ? (
          <div className="flex flex-col items-center gap-1.5 mt-2">
            <div className="text-xs text-white font-semibold flex items-center gap-2 bg-[#090E1A] px-3.5 py-1.5 rounded-full border border-white/10 shadow-inner">
              <span className="font-mono font-bold text-emerald-400">
                {activeProject?.code || "TASK"}
              </span>
              <span>·</span>
              <span className="truncate max-w-[280px]">{activeTask.title}</span>
            </div>
            {hourlyRate > 0 && activeTask.billable && (
              <span className="text-[11px] font-mono text-emerald-400 font-medium flex items-center gap-1">
                <DollarSign className="w-3 h-3" />
                Session Earn: ₹{estimatedEarn} (₹{hourlyRate}/hr)
              </span>
            )}
          </div>
        ) : (
          <p className="text-xs text-slate-500 mt-1">
            {ready ? "Play any task below to begin recording work sessions" : "Loading saved tasks…"}
          </p>
        )}

        {/* Live Session Remark Input (when active) */}
        {activeTask && (
          <div className="w-full max-w-md mt-4 pt-4 border-t border-white/[0.06]">
            <ModernInput
              icon={<MessageSquare className="w-3.5 h-3.5 text-slate-400" />}
              value={currentRemark}
              onChange={(e) => setCurrentRemark(e.target.value)}
              clearable
              onClear={() => setCurrentRemark("")}
              placeholder="Session remark / notes (e.g. Added auth middleware, fixed CSS layout...)"
              className="text-center"
            />
          </div>
        )}

        {/* Active Hero Controls */}
        {activeTask && (
          <div className="flex items-center gap-3 mt-4">
            {isTimerRunning ? (
              <button
                onClick={handlePause}
                className="px-5 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl text-xs flex items-center gap-1.5 transition-colors cursor-pointer shadow-sm"
              >
                <Pause className="w-4 h-4 fill-slate-950" />
                Pause
              </button>
            ) : (
              <button
                onClick={handleResume}
                className="px-5 py-2 bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold rounded-xl text-xs flex items-center gap-1.5 transition-colors cursor-pointer shadow-sm"
              >
                <Play className="w-4 h-4 fill-slate-950" />
                Resume
              </button>
            )}

            <button
              onClick={() => handleOpenStopModal(activeTask)}
              className="px-5 py-2 bg-rose-600 hover:bg-rose-500 text-white font-bold rounded-xl text-xs flex items-center gap-1.5 transition-colors cursor-pointer shadow-sm"
            >
              <Square className="w-3.5 h-3.5 fill-white" />
              Stop &amp; Finish Task
            </button>
          </div>
        )}
      </div>

      {/* ============================================================== */}
      {/* 2. PROJECT SELECTION & TASK MANAGEMENT SECTION                 */}
      {/* ============================================================== */}
      <div className="p-5 rounded-2xl bg-[#0D1424] border border-white/[0.08] space-y-5 shadow-sm">
        {/* Project Selector Bar */}
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-white/[0.06]">
          <div className="flex-1 max-w-xl">
            <label className="block text-xs font-semibold text-slate-300 mb-1.5 flex items-center justify-between">
              <span className="flex items-center gap-1.5">
                <Briefcase className="w-3.5 h-3.5 text-emerald-400" />
                Select Active Project
              </span>
              <span className="text-[10px] text-slate-500 font-normal">Searchable Dropdown</span>
            </label>
            <ProjectSelectCombobox
              projects={projects}
              selectedProjectId={selectedProjectId}
              onSelect={setSelectedProjectId}
              isLoading={loadingProjects}
            />
          </div>

          <div className="text-right sm:self-end sm:pb-2">
            <span className="text-[11px] text-slate-400 block font-medium">Project Total Time</span>
            <span className="font-mono text-sm font-bold text-emerald-400">
              {formatShortDuration(totalTrackedForProject)}
            </span>
          </div>
        </div>

        {/* Quick Add Task Input */}
        <form onSubmit={handleCreateTask} className="flex items-center gap-2.5">
          <div className="flex-1">
            <ModernInput
              icon={<ListPlus className="w-3.5 h-3.5 text-slate-400" />}
              placeholder="Assign a new task to this project (e.g. Design Landing Page, Bugfix Login API)..."
              value={newTaskTitle}
              onChange={(e) => setNewTaskTitle(e.target.value)}
              clearable
              onClear={() => setNewTaskTitle("")}
              badge="Enter ↵"
            />
          </div>
          <button
            type="submit"
            className="px-5 py-2.5 bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold rounded-xl text-xs flex items-center gap-1.5 transition-colors cursor-pointer shrink-0 shadow-sm self-end"
          >
            <Plus className="w-4 h-4 stroke-[2.5]" />
            Add Task
          </button>
        </form>

        {/* Task Filter Pills */}
        <div className="flex items-center justify-between text-xs pt-1">
          <div className="flex items-center gap-1.5">
            <button
              onClick={() => setTaskFilter("in_progress")}
              className={`px-3 py-1.5 rounded-xl font-medium transition-colors cursor-pointer text-xs ${
                taskFilter === "in_progress"
                  ? "bg-amber-500/10 text-amber-400 border border-amber-500/30"
                  : "text-slate-400 hover:text-white border border-transparent"
              }`}
            >
              In Progress ({tasks.filter((t) => t.projectId === Number(selectedProjectId) && t.status === "in_progress").length})
            </button>
            <button
              onClick={() => setTaskFilter("completed")}
              className={`px-3 py-1.5 rounded-xl font-medium transition-colors cursor-pointer text-xs ${
                taskFilter === "completed"
                  ? "bg-emerald-500/10 text-emerald-400 border border-emerald-500/30"
                  : "text-slate-400 hover:text-white border border-transparent"
              }`}
            >
              Completed ({tasks.filter((t) => t.projectId === Number(selectedProjectId) && t.status === "completed").length})
            </button>
            <button
              onClick={() => setTaskFilter("all")}
              className={`px-3 py-1.5 rounded-xl font-medium transition-colors cursor-pointer text-xs ${
                taskFilter === "all"
                  ? "bg-white/10 text-white border border-white/20"
                  : "text-slate-400 hover:text-white border border-transparent"
              }`}
            >
              All Tasks
            </button>
          </div>

          <span className="text-[11px] text-slate-500 font-mono">
            {projectTasks.length} task{projectTasks.length !== 1 ? "s" : ""}
          </span>
        </div>

        {/* Task Rows List */}
        <div className="space-y-2.5">
          {projectTasks.length > 0 ? (
            projectTasks.map((task) => {
              const isThisRunning = activeTaskId === task.id && isTimerRunning;
              const isThisActive = activeTaskId === task.id;
              // Real-time calculated total task time
              const liveTaskTotal = isThisActive
                ? task.totalSeconds + sessionSeconds
                : task.totalSeconds;

              const isExpanded = expandedTaskId === task.id;

              return (
                <div
                  key={task.id}
                  className={`rounded-xl border transition-all ${
                    isThisRunning
                      ? "bg-[#0A1224] border-emerald-500/40 shadow-sm"
                      : isThisActive
                      ? "bg-[#0A1224] border-amber-500/40"
                      : "bg-[#070B14] border-white/[0.06] hover:border-white/10"
                  }`}
                >
                  <div className="p-3.5 flex items-center justify-between gap-3">
                    {/* Left: Task Title & Status */}
                    <div className="flex-1 min-w-0">
                      <div className="flex items-center gap-2">
                        {task.status === "completed" ? (
                          <span className="p-0.5 rounded-full bg-emerald-500/20 text-emerald-400">
                            <Check className="w-3.5 h-3.5 stroke-[3]" />
                          </span>
                        ) : (
                          <span className="w-2 h-2 rounded-full bg-amber-400" />
                        )}

                        <h3
                          className={`text-xs font-semibold truncate ${
                            task.status === "completed"
                              ? "text-slate-400 line-through"
                              : "text-white"
                          }`}
                        >
                          {task.title}
                        </h3>

                        {task.status === "completed" && (
                          <span className="text-[10px] font-medium bg-emerald-950/60 text-emerald-400 border border-emerald-500/20 px-1.5 py-0.2 rounded">
                            Done
                          </span>
                        )}
                      </div>

                      {/* Sub-info: Session remark or last updated */}
                      <div className="flex items-center gap-3 text-[11px] text-slate-400 mt-1">
                        <span className="truncate max-w-[260px] text-slate-400">
                          {task.currentRemark
                            ? `“${task.currentRemark}”`
                            : `${task.sessions.length} sessions logged`}
                        </span>

                        {task.sessions.length > 0 && (
                          <button
                            type="button"
                            onClick={() => setExpandedTaskId(isExpanded ? null : task.id)}
                            className="text-[10px] text-emerald-400 hover:underline flex items-center gap-0.5 cursor-pointer ml-auto"
                          >
                            <span>Logs ({task.sessions.length})</span>
                            {isExpanded ? (
                              <ChevronUp className="w-3 h-3" />
                            ) : (
                              <ChevronDown className="w-3 h-3" />
                            )}
                          </button>
                        )}
                      </div>
                    </div>

                    {/* Right: Total Time Counter & Actions */}
                    <div className="flex items-center gap-3 shrink-0">
                      <div className="text-right">
                        <span className="font-mono text-xs font-bold text-white block tnum">
                          {formatShortDuration(liveTaskTotal)}
                        </span>
                        <span className="text-[10px] text-slate-500 block">Total Time</span>
                      </div>

                      {/* Play / Pause / Stop Buttons */}
                      <div className="flex items-center gap-1.5">
                        {isThisRunning ? (
                          <button
                            onClick={handlePause}
                            title="Pause this task"
                            className="p-2 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 transition-colors cursor-pointer"
                          >
                            <Pause className="w-3.5 h-3.5 fill-slate-950" />
                          </button>
                        ) : (
                          <button
                            onClick={() => handlePlayTask(task)}
                            title={
                              task.status === "completed"
                                ? "Re-open and track time"
                                : "Start timer for this task"
                            }
                            className="p-2 rounded-lg bg-emerald-500 hover:bg-emerald-400 text-slate-950 transition-colors cursor-pointer shadow-sm"
                          >
                            {task.status === "completed" ? (
                              <RotateCcw className="w-3.5 h-3.5" />
                            ) : (
                              <Play className="w-3.5 h-3.5 fill-slate-950" />
                            )}
                          </button>
                        )}

                        <button
                          onClick={() => handleOpenStopModal(task)}
                          title="Finish / Complete task"
                          className="p-2 rounded-lg bg-slate-800 hover:bg-rose-950/80 text-slate-400 hover:text-rose-400 border border-white/5 hover:border-rose-800/40 transition-colors cursor-pointer"
                        >
                          <Square className="w-3.5 h-3.5" />
                        </button>
                      </div>
                    </div>
                  </div>

                  {/* Expanded Session Logs Details */}
                  {isExpanded && task.sessions.length > 0 && (
                    <div className="px-3.5 pb-3 pt-1 border-t border-white/[0.04] space-y-1.5 bg-[#090E1A]/60">
                      <span className="text-[10px] uppercase font-bold text-slate-500 tracking-wider">
                        Work Session History
                      </span>
                      {task.sessions.map((s, idx) => (
                        <div
                          key={s.uuid || idx}
                          className="flex items-center justify-between text-[11px] text-slate-300 py-1 border-b border-white/[0.02] last:border-0"
                        >
                          <div className="flex items-center gap-2 truncate max-w-sm">
                            <Clock className="w-3 h-3 text-slate-500 shrink-0" />
                            <span className="text-slate-400">
                              {new Date(s.started_at).toLocaleTimeString([], {
                                hour: "2-digit",
                                minute: "2-digit",
                              })}
                              :
                            </span>
                            <span className="truncate text-white">
                              {s.remark || "Work session"}
                            </span>
                          </div>
                          <span className="flex items-center gap-2 shrink-0 ml-2">
                            {sessionSyncLabel(s) && (
                              <span
                                className={`text-[10px] ${sessionSyncLabel(s)?.className}`}
                                title={s.sync_error || undefined}
                              >
                                {sessionSyncLabel(s)?.text}
                              </span>
                            )}
                            <span className="font-mono text-emerald-400 font-medium">
                              {formatShortDuration(s.duration_seconds)}
                            </span>
                          </span>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              );
            })
          ) : (
            <div className="p-8 text-center text-slate-500">
              <ListTodo className="w-7 h-7 mx-auto mb-2 opacity-40" />
              <p className="text-xs">No tasks found for this project filter.</p>
              <p className="text-[11px] text-slate-600 mt-0.5">
                Use the input above to add your first task!
              </p>
            </div>
          )}
        </div>
      </div>

      {/* Task Completion Modal Prompt */}
      <TaskCompletionModal
        isOpen={modalTask !== null}
        task={modalTask}
        sessionSeconds={modalTask && activeTaskId === modalTask.id ? sessionSeconds : 0}
        onClose={handleCloseStopModal}
        onConfirm={handleConfirmTaskCompletion}
      />
    </div>
  );
};
