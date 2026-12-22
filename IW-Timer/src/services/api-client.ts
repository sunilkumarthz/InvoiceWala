import { AuthService } from "./auth-service";

export interface LaravelValidationError {
  message: string;
  errors: Record<string, string[]>;
}

export class ApiError extends Error {
  constructor(
    public status: number,
    public message: string,
    public validationErrors?: Record<string, string[]>
  ) {
    super(message);
    this.name = "ApiError";
  }
}

export async function apiClient<T>(
  endpoint: string,
  options: RequestInit = {}
): Promise<T> {
  const [token, baseUrl] = await Promise.all([
    AuthService.getToken(),
    AuthService.getBaseUrl(),
  ]);

  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");
  headers.set("Content-Type", "application/json");

  if (token) {
    headers.set("Authorization", `Bearer ${token}`);
  }

  const normalizedUrl = `${baseUrl.replace(/\/$/, "")}/${endpoint.replace(/^\//, "")}`;

  let response: Response;
  try {
    response = await fetch(normalizedUrl, {
      ...options,
      headers,
    });
  } catch (err: any) {
    throw new ApiError(0, err?.message || "Network unreachable / connection refused");
  }

  if (!response.ok) {
    if (response.status === 401) {
      window.dispatchEvent(new CustomEvent("invoicewala:unauthorized"));
      throw new ApiError(401, "Session expired or invalid API token.");
    }

    if (response.status === 422) {
      const errorBody: LaravelValidationError = await response.json();
      throw new ApiError(
        422,
        errorBody.message || "Validation failed",
        errorBody.errors
      );
    }

    let errorMsg = `HTTP Error ${response.status}`;
    try {
      const body = await response.json();
      if (body.message) errorMsg = body.message;
    } catch {
      // not JSON
    }
    throw new ApiError(response.status, errorMsg);
  }

  return response.json();
}
