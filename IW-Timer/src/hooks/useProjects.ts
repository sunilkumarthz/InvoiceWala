import { useQuery } from "@tanstack/react-query";
import { apiClient } from "../services/api-client";
import { ProjectRecord } from "../types/records";

export function useProjects() {
  return useQuery({
    queryKey: ["projects"],
    queryFn: async () => {
      const res = await apiClient<{ data: ProjectRecord[] }>("/api/v1/projects");
      return res.data;
    },
    staleTime: 1000 * 60 * 5,
  });
}
