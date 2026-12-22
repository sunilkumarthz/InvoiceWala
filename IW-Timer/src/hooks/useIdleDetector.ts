import { useState, useEffect, useRef } from "react";
import { invoke } from "@tauri-apps/api/core";
import { NotificationService } from "../services/notification-service";

interface UseIdleDetectorProps {
  isTimerRunning: boolean;
  /** Pauses the running timer; returns false when nothing was paused (nothing is shown then). */
  onAutoPause: (idleSeconds: number) => boolean;
  onAutoResume: () => void;
}

export function useIdleDetector({
  isTimerRunning,
  onAutoPause,
  onAutoResume,
}: UseIdleDetectorProps) {
  const [isAutoPaused, setIsAutoPaused] = useState(false);
  const [idleSeconds, setIdleSeconds] = useState(0);

  // References to keep callbacks current without re-triggering intervals
  const isTimerRunningRef = useRef(isTimerRunning);
  const isAutoPausedRef = useRef(isAutoPaused);
  const onAutoPauseRef = useRef(onAutoPause);
  const onAutoResumeRef = useRef(onAutoResume);

  // Local window input fallback timestamp (for in-app focus)
  const lastLocalInputRef = useRef<number>(Date.now());

  useEffect(() => {
    isTimerRunningRef.current = isTimerRunning;
  }, [isTimerRunning]);

  useEffect(() => {
    isAutoPausedRef.current = isAutoPaused;
  }, [isAutoPaused]);

  useEffect(() => {
    onAutoPauseRef.current = onAutoPause;
  }, [onAutoPause]);

  useEffect(() => {
    onAutoResumeRef.current = onAutoResume;
  }, [onAutoResume]);

  // Request notification permissions once on mount
  useEffect(() => {
    NotificationService.requestPermission();
  }, []);

  // Listen to window keyboard and mouse events
  useEffect(() => {
    const handleLocalActivity = () => {
      lastLocalInputRef.current = Date.now();
      // If we were auto-paused and user moves mouse / presses key in window
      if (isAutoPausedRef.current) {
        resumeFromIdle();
      }
    };

    window.addEventListener("mousemove", handleLocalActivity, { passive: true });
    window.addEventListener("mousedown", handleLocalActivity, { passive: true });
    window.addEventListener("keydown", handleLocalActivity, { passive: true });

    return () => {
      window.removeEventListener("mousemove", handleLocalActivity);
      window.removeEventListener("mousedown", handleLocalActivity);
      window.removeEventListener("keydown", handleLocalActivity);
    };
  }, []);

  const resumeFromIdle = () => {
    if (!isAutoPausedRef.current) return;
    setIsAutoPaused(false);
    isAutoPausedRef.current = false;

    // Trigger auto-resume callback
    onAutoResumeRef.current();

    // Trigger resume notification
    NotificationService.notify(
      "Tracker Resumed ▶️",
      "Keyboard / mouse activity detected. Work time tracking resumed!"
    );
  };

  const pauseFromIdle = (currentIdle: number) => {
    if (!isTimerRunningRef.current || isAutoPausedRef.current) return;
    if (!onAutoPauseRef.current(currentIdle)) return;
    setIsAutoPaused(true);
    isAutoPausedRef.current = true;

    const minutes = Math.floor(currentIdle / 60);
    // Trigger auto-pause notification
    NotificationService.notify(
      "Tracker Auto-Paused ⏸️",
      `No keyboard or mouse activity for ${minutes} minutes. Tracking paused automatically.`
    );
  };

  // Main polling loop for system-wide idle detection via Win32 GetLastInputInfo
  useEffect(() => {
    const interval = setInterval(async () => {
      // Configurable timeout from settings (default: 10 minutes = 600s)
      const timeoutMinutes = parseInt(localStorage.getItem("idle_timeout_minutes") || "10", 10);
      if (timeoutMinutes <= 0) {
        // Feature disabled
        setIdleSeconds(0);
        return;
      }

      const thresholdSeconds = timeoutMinutes * 60;
      let currentIdle = 0;

      try {
        // Query global Windows system idle seconds from Rust
        currentIdle = await invoke<number>("get_system_idle_seconds");
      } catch {
        // Fallback to local window input time
        const elapsedLocal = Math.floor((Date.now() - lastLocalInputRef.current) / 1000);
        currentIdle = elapsedLocal;
      }

      setIdleSeconds(currentIdle);

      // 1. Condition: User has been idle for >= thresholdSeconds while timer is actively running
      if (isTimerRunningRef.current && !isAutoPausedRef.current && currentIdle >= thresholdSeconds) {
        pauseFromIdle(currentIdle);
      }

      // 2. Condition: Tracker was auto-paused, and new keyboard/mouse activity occurred (idle < 2s)
      if (isAutoPausedRef.current && currentIdle < 2) {
        resumeFromIdle();
      }
    }, 1000);

    return () => clearInterval(interval);
  }, []);

  return {
    isAutoPaused,
    idleSeconds,
    resumeManually: resumeFromIdle,
  };
}
