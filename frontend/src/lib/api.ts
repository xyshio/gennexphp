/**
 * Single source of truth for backend URLs + the fetch wrapper that
 * handles auth-expiry redirects.
 *
 * Why centralized: every page hits the API; if a 401 trickles out we
 * want a uniform "kick to /login" instead of each component reinventing
 * the redirect. The wrapper also normalises the response → parsed JSON
 * + non-2xx → throw, so call sites stay short.
 *
 * Base path is computed from window.location so the app works under
 * any subfolder (e.g. https://domain.pl/gennex/). The build's `base:
 * './'` Vite config keeps assets relative; this just makes API URLs
 * follow suit.
 */

/** Endpoint URL builder. `name` is the PHP file under api/ (without
 *  the .php extension); query params are appended as a record. */
export function apiUrl(
  name: string,
  params: Record<string, string | number | undefined | null> = {},
): string {
  const path = computeBase() + "api/" + name + ".php";
  const search: string[] = [];
  for (const [k, v] of Object.entries(params)) {
    if (v === undefined || v === null) continue;
    search.push(`${encodeURIComponent(k)}=${encodeURIComponent(String(v))}`);
  }
  return search.length ? `${path}?${search.join("&")}` : path;
}

/** Photo binary URL helper — same shape as `apiUrl` but for the
 *  photo-serve / archive-serve endpoints, used as <img src>. */
export function photoUrl(personId: string, filename: string): string {
  return apiUrl("photo-serve", { id: personId, filename });
}

export function archiveUrl(personId: string, filename: string): string {
  return apiUrl("archive-serve", { id: personId, filename });
}

type FetchOpts = {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  json?: unknown;
  formData?: FormData;
  /** When true (default), a 401 redirects the browser to /login. Set
   *  `redirectOn401: false` for the login form itself + auth probes. */
  redirectOn401?: boolean;
};

export class ApiError extends Error {
  constructor(
    public status: number,
    public body: unknown,
    message: string,
  ) {
    super(message);
  }
}

export async function apiFetch<T = unknown>(
  url: string,
  opts: FetchOpts = {},
): Promise<T> {
  const init: RequestInit = {
    method: opts.method ?? "GET",
    // Send + receive PHPSESSID cookie even across the Vite dev proxy
    // (which is technically a different origin in some setups).
    credentials: "same-origin",
  };
  if (opts.json !== undefined) {
    init.headers = { "content-type": "application/json" };
    init.body = JSON.stringify(opts.json);
  } else if (opts.formData) {
    init.body = opts.formData;
  }

  const res = await fetch(url, init);
  if (res.status === 401 && opts.redirectOn401 !== false) {
    window.location.href = computeBase() + "login";
    // Throw so the caller's `.then` doesn't try to render a stale
    // success state during the redirect navigation.
    throw new ApiError(401, null, "unauthenticated");
  }
  const ct = res.headers.get("content-type") ?? "";
  const body: unknown = ct.includes("application/json")
    ? await res.json().catch(() => null)
    : await res.text().catch(() => "");
  if (!res.ok) {
    const msg =
      (typeof body === "object" &&
        body !== null &&
        "message" in body &&
        typeof (body as { message: unknown }).message === "string"
        ? (body as { message: string }).message
        : null) ??
      (typeof body === "object" &&
        body !== null &&
        "error" in body &&
        typeof (body as { error: unknown }).error === "string"
        ? (body as { error: string }).error
        : null) ??
      `HTTP ${res.status}`;
    throw new ApiError(res.status, body, msg);
  }
  return body as T;
}

/**
 * Compute the URL prefix of the SPA. With Vite's `base: "./"`, the
 * page lives under whatever directory the host serves it from —
 * `/gennex/` on production, `/` in dev. Pulled from the current page
 * URL up to (and including) the last "/".
 */
function computeBase(): string {
  if (typeof window === "undefined") return "/";
  const path = window.location.pathname;
  const lastSlash = path.lastIndexOf("/");
  return lastSlash >= 0 ? path.slice(0, lastSlash + 1) : "/";
}
