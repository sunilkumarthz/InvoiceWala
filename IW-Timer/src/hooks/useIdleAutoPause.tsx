import { createContext, useContext, useEffect, useRef, useState, type ReactNode } from "react";
import { useTimerStore } from "./useTimerStore";
import { useIdleDetector } from "./useIdleDetector";
import { autoPauseStep, resumeStep } from "../services/timer-calculator.ts";

interface IdleAutoPauseValue {
  /** True while the timer is paused because no keyboard or mouse input came in. */
  isAutoPaused: boolean;
  /** System idle seconds at the last check. */
  idleSeconds: number;
  /** Resumes the auto-paused task now (the banner's button). */
  resumeNow(): void;
  /** Shown for a few seconds after the timer resumed by itself. */
  resumedNotice: string | null;
  /** While held, the running timer is never auto-paused (the Stop dialog holds the run). */
  setHold(held: boolean): void;
}

const RESUMED_NOTICE = "▶️ Welcome back! Keyboard/mouse activity detected. Tracker resumed.";
const RESUMED_NOTICE_MS = 4500;

const IdleAutoPauseContext = createContext<IdleAutoPauseValue | null>(null);

/**
 * Idle detection for the whole app, so the timer is auto-paused (and resumed on input) whichever tab is open.
 * Pause and resume are store steps that state the timer they change; the store refuses an outdated one.
 */
export function IdleAutoPauseProvider({ children }: { children: ReactNode }) {
  const { snapshot, commit, syncNow } = useTimerStore();
  const [held, setHold] = useState(false);
  const [resumedNotice, setResumedNotice] = useState<string | null>(null);

  /** The task this provider paused, resumed on the next input. */
  const pausedRef = useRef<{ taskId: string; remark: string } | null>(null);
  /** Auto steps run one after another, so a resume never overtakes the pause it undoes. */
  const queue = useRef<Promise<void>>(Promise.resolve());
  const noticeTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const active = snapshot.active;

  const enqueue = (step: () => Promise<void>) => {
    queue.current = queue.current.then(step).catch(() => undefined);
  };

  const showResumedNotice = () => {
    if (noticeTimer.current) clearTimeout(noticeTimer.current);
    setResumedNotice(RESUMED_NOTICE);
    noticeTimer.current = setTimeout(() => setResumedNotice(null), RESUMED_NOTICE_MS);
  };

  useEffect(
    () => () => {
      if (noticeTimer.current) clearTimeout(noticeTimer.current);
    },
    []
  );

  const handleAutoPause = (idleSeconds: number): boolean => {
    if (held || !active) return false;
    // The run ends when the idle time began, unless the setting is off.
    const deductIdle = localStorage.getItem("deduct_idle_time") !== "false";
    const change = autoPauseStep(snapshot.tasks, active, Date.now(), idleSeconds, deductIdle);
    if (!change) return false;

    pausedRef.current = { taskId: active.taskId, remark: active.remark };
    enqueue(async () => {
      if (!(await commit(change))) {
        pausedRef.current = null;
        return;
      }
      if ((change.sessions?.length ?? 0) > 0) void syncNow();
    });
    return true;
  };

  const handleAutoResume = () => {
    enqueue(async () => {
      const paused = pausedRef.current;
      pausedRef.current = null;
      // Only the task paused here resumes; the store refuses it if the timer changed in the meantime.
      if (!paused) return;
      if (await commit(resumeStep(paused.taskId, paused.remark, new Date().toISOString()))) {
        showResumedNotice();
      }
    });
  };

  const detector = useIdleDetector({
    isTimerRunning: Boolean(active?.startedAt) && !held,
    onAutoPause: handleAutoPause,
    onAutoResume: handleAutoResume,
  });

  // Shown only once the pause is saved, and never while a timer runs (e.g. the pause was not saved).
  const isAutoPaused = detector.isAutoPaused && active !== null && active.startedAt === null;

  return (
    <IdleAutoPauseContext.Provider
      value={{
        isAutoPaused,
        idleSeconds: detector.idleSeconds,
        resumeNow: detector.resumeManually,
        resumedNotice,
        setHold,
      }}
    >
      {children}
    </IdleAutoPauseContext.Provider>
  );
}

export function useIdleAutoPause(): IdleAutoPauseValue {
  const value = useContext(IdleAutoPauseContext);
  if (!value) {
    throw new Error("useIdleAutoPause must be used inside IdleAutoPauseProvider.");
  }
  return value;
}
