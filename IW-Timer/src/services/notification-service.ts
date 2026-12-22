import { invoke } from "@tauri-apps/api/core";

export const NotificationService = {
  /**
   * Request system notification permission on app boot or toggle
   */
  async requestPermission(): Promise<boolean> {
    if ("Notification" in window) {
      if (Notification.permission === "granted") return true;
      if (Notification.permission !== "denied") {
        try {
          const perm = await Notification.requestPermission();
          return perm === "granted";
        } catch {
          return false;
        }
      }
    }
    return false;
  },

  /**
   * Send notification with both audio chime (via Windows API) and desktop toast
   */
  async notify(title: string, body: string): Promise<void> {
    // 1. Windows Native System Beep / Chime via Rust
    try {
      await invoke("send_system_notification", { title, body });
    } catch (e) {
      console.warn("System chime not sent:", e);
    }

    // 2. Desktop Notification
    try {
      if ("Notification" in window && Notification.permission === "granted") {
        new Notification(title, {
          body,
          icon: "/app.ico",
        });
      } else if ("Notification" in window && Notification.permission !== "denied") {
        Notification.requestPermission().then((perm) => {
          if (perm === "granted") {
            new Notification(title, {
              body,
              icon: "/app.ico",
            });
          }
        });
      }
    } catch (e) {
      console.warn("Desktop notification error:", e);
    }
  },
};
