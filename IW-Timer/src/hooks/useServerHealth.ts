import { useQuery } from "@tanstack/react-query";
import { AuthService } from "../services/auth-service";
import { checkServer, type ServerHealth } from "../services/server-check";

export type { ServerHealth } from "../services/server-check";

/** GET /api/v1/me with the saved address and token, every 15 seconds. */
export function useServerHealth() {
  return useQuery<ServerHealth>({
    queryKey: ["server-health"],
    queryFn: async () => {
      const [baseUrl, token] = await Promise.all([
        AuthService.getBaseUrl(),
        AuthService.getToken(),
      ]);
      return checkServer(baseUrl, token);
    },
    refetchInterval: 15_000,
    retry: false,
  });
}
