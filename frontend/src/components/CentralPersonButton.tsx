import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { CheckCircle2, Loader2, Star } from "lucide-react";
import { cn } from "@/lib/cn";
import { apiFetch, apiUrl } from "@/lib/api";
import { useLocale } from "@/components/LocaleProvider";

type Props = {
  personId: string;
  isCentral: boolean;
};

/**
 * "Set / unset as central person" toggle. PUTs to
 * /api/settings.php?key=central-person and forces a re-render of the
 * edit page so the badge state matches the persisted setting.
 */
export function CentralPersonButton({ personId, isCentral }: Props) {
  const navigate = useNavigate();
  const { t } = useLocale();
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function call(personIdOrNull: string | null) {
    setError(null);
    setPending(true);
    try {
      await apiFetch(apiUrl("settings", { key: "central-person" }), {
        method: "PUT",
        json: { personId: personIdOrNull },
      });
      // Re-render the current route by navigating to it. React Router
      // treats same-path navigate() as a noop, so add the search-bust
      // to force a fresh fetch in the page-level useQuery.
      navigate(0);
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e));
    } finally {
      setPending(false);
    }
  }

  if (isCentral) {
    return (
      <div className="flex flex-col items-end gap-1">
        <div className="inline-flex items-center gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-800">
          <CheckCircle2 className="h-3.5 w-3.5" />
          {t("personForm.isCentral")}
        </div>
        <button
          type="button"
          onClick={() => call(null)}
          disabled={pending}
          className="text-[11px] text-ink-muted underline-offset-2 hover:text-ink-text hover:underline disabled:opacity-50"
        >
          {pending ? <Loader2 className="inline h-3 w-3 animate-spin" /> : null}
          {t("personForm.clearCentral")}
        </button>
        {error && <span className="text-[10px] text-red-600">{error}</span>}
      </div>
    );
  }

  return (
    <div className="flex flex-col items-end gap-1">
      <button
        type="button"
        onClick={() => call(personId)}
        disabled={pending}
        className={cn(
          "inline-flex items-center gap-1.5 rounded-md border border-ink-border bg-ink-panel px-3 py-1.5 text-xs font-medium text-ink-text transition-colors hover:border-amber-300 hover:bg-amber-50 hover:text-amber-800 disabled:opacity-50",
        )}
      >
        {pending ? (
          <Loader2 className="h-3.5 w-3.5 animate-spin" />
        ) : (
          <Star className="h-3.5 w-3.5" />
        )}
        {t("personForm.setCentral")}
      </button>
      {error && <span className="text-[10px] text-red-600">{error}</span>}
    </div>
  );
}
