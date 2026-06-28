import { useState } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import { Loader2, LogIn } from "lucide-react";
import { apiFetch, apiUrl, ApiError } from "@/lib/api";
import { useLocale } from "@/components/LocaleProvider";

/**
 * Login screen. POSTs `{username, password}` to /api/auth.php?action=login.
 * On success the PHP session cookie is set; we then `navigate(next)`
 * — typically /tree, the post-login default.
 */
export function LoginPage() {
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const next = params.get("next") ?? "/tree";
  const { t, locale } = useLocale();

  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setPending(true);
    try {
      await apiFetch(apiUrl("auth", { action: "login" }), {
        method: "POST",
        json: { username, password },
        redirectOn401: false,
      });
      navigate(next);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        setError(
          locale === "pl"
            ? "Niepoprawna nazwa użytkownika lub hasło."
            : "Invalid username or password.",
        );
      } else if (err instanceof ApiError && err.status === 500) {
        setError(
          locale === "pl"
            ? "Brak konfiguracji serwera (sprawdź api/config.php)."
            : "Server is missing required config (check api/config.php).",
        );
      } else {
        setError(err instanceof Error ? err.message : String(err));
      }
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="flex min-h-screen items-center justify-center px-4 py-10">
      <form
        onSubmit={submit}
        className="flex w-full max-w-sm flex-col gap-4 rounded-lg border border-ink-border bg-ink-panel p-6 shadow-md"
      >
        <header>
          <h1 className="text-xl font-semibold text-ink-text">
            {locale === "pl" ? "Zaloguj się do gennex" : "Sign in to gennex"}
          </h1>
          <p className="mt-1 text-xs text-ink-muted">
            {locale === "pl"
              ? "Solo aplikacja — dane logowania siedzą w api/config.php."
              : "Solo app — credentials live in api/config.php."}
          </p>
        </header>

        <label className="flex flex-col gap-1">
          <span className="text-xs font-medium text-ink-muted">
            {locale === "pl" ? "Nazwa użytkownika" : "Username"}
          </span>
          <input
            value={username}
            onChange={(e) => setUsername(e.target.value)}
            autoComplete="username"
            autoFocus
            required
            className="rounded-md border border-ink-border bg-ink-panel px-3 py-2 text-sm text-ink-text outline-none focus:border-ink-accent focus:ring-2 focus:ring-ink-accent/20"
          />
        </label>

        <label className="flex flex-col gap-1">
          <span className="text-xs font-medium text-ink-muted">
            {locale === "pl" ? "Hasło" : "Password"}
          </span>
          <input
            type="password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            autoComplete="current-password"
            required
            className="rounded-md border border-ink-border bg-ink-panel px-3 py-2 text-sm text-ink-text outline-none focus:border-ink-accent focus:ring-2 focus:ring-ink-accent/20"
          />
        </label>

        {error && (
          <div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
            {error}
          </div>
        )}

        <button
          type="submit"
          disabled={pending}
          className="inline-flex items-center justify-center gap-1.5 rounded-md bg-ink-accent px-4 py-2 text-sm font-medium text-white shadow-sm transition-colors hover:bg-ink-accent/90 disabled:opacity-60"
        >
          {pending ? (
            <Loader2 className="h-4 w-4 animate-spin" />
          ) : (
            <LogIn className="h-4 w-4" />
          )}
          {t("common.confirm")}
        </button>
      </form>
    </div>
  );
}
