import { useEffect, useState } from "react";
import { listen } from "@tauri-apps/api/event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { DesktopLayout, TabType } from "./components/layout/DesktopLayout";
import { TimerPage } from "./pages/TimerPage";
import { HistoryPage } from "./pages/HistoryPage";
import { InvoicesPage } from "./pages/InvoicesPage";
import { ProjectsPage } from "./pages/ProjectsPage";
import { SettingsPage } from "./pages/SettingsPage";
import { useServerHealth } from "./hooks/useServerHealth";
import { TimerStoreProvider } from "./hooks/useTimerStore";
import { IdleAutoPauseProvider } from "./hooks/useIdleAutoPause";
import { IdleBanner } from "./components/timer/IdleBanner";
import { NotificationService } from "./services/notification-service";

const TRAY_NOTICE_KEY = "tray_notice_shown";

/** The first time the close button hides the app to the tray, says where to find it again. */
function useTrayNotice() {
  useEffect(() => {
    let unlisten: (() => void) | undefined;
    listen("app://hidden-to-tray", () => {
      if (localStorage.getItem(TRAY_NOTICE_KEY)) return;
      localStorage.setItem(TRAY_NOTICE_KEY, "1");
      void NotificationService.notify(
        "InvoiceWala is still running",
        'The timer keeps going. Open it again from the InvoiceWala icon under "Show hidden icons" in the taskbar.'
      );
    })
      .then((stop) => {
        unlisten = stop;
      })
      .catch(() => {
        // Browser preview: there is no tray.
      });
    return () => unlisten?.();
  }, []);
}

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 1000 * 60 * 2,
      refetchOnWindowFocus: true,
      retry: 1,
    },
  },
});

function AppContent() {
  const [activeTab, setActiveTab] = useState<TabType>("timer");
  const { data: serverStatus } = useServerHealth();
  useTrayNotice();

  return (
    <DesktopLayout
      activeTab={activeTab}
      onTabChange={setActiveTab}
      serverStatus={serverStatus}
    >
      <IdleBanner />
      {activeTab === "timer" && <TimerPage />}
      {activeTab === "history" && <HistoryPage />}
      {activeTab === "invoices" && <InvoicesPage />}
      {activeTab === "projects" && <ProjectsPage />}
      {activeTab === "settings" && <SettingsPage />}
    </DesktopLayout>
  );
}

export default function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <TimerStoreProvider>
        <IdleAutoPauseProvider>
          <AppContent />
        </IdleAutoPauseProvider>
      </TimerStoreProvider>
    </QueryClientProvider>
  );
}
