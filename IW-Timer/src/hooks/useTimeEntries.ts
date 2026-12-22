import { useQuery } from "@tanstack/react-query";
import { apiClient } from "../services/api-client";
import { TimeEntryRecord } from "../types/records";

/** Entries on the server. Entries not sent yet come from the desktop store (useTimerStore().snapshot.outbox). */
export function useTimeEntries() {
  return useQuery({
    queryKey: ["time-entries"],
    queryFn: async () => {
      try {
        const res = await apiClient<{ data: TimeEntryRecord[] }>("/api/v1/time-entries?limit=100");
        return res.data;
      } catch (err) {
        console.warn("Could not fetch remote time entries:", err);
        return [] as TimeEntryRecord[];
      }
    },
    staleTime: 1000 * 30,
  });
}
