import { Link } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Loader2, Plus } from "lucide-react";
import { apiFetch, apiUrl } from "@/lib/api";
import { PeopleTable } from "@/components/PeopleTable";
import { useLocale } from "@/components/LocaleProvider";
import type { Person } from "@/lib/types";

export function PeoplePage() {
  const { t } = useLocale();
  const peopleQ = useQuery<Person[]>({
    queryKey: ["people"],
    queryFn: async () => {
      const j = await apiFetch<{ persons: Person[] }>(apiUrl("people"));
      return j.persons;
    },
  });

  if (peopleQ.isLoading) {
    return (
      <div className="flex h-40 items-center justify-center gap-2 text-sm text-ink-muted">
        <Loader2 className="h-4 w-4 animate-spin" />
        Loading…
      </div>
    );
  }
  if (peopleQ.isError) {
    return (
      <div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
        Failed to load: {(peopleQ.error as Error).message}
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <header className="flex items-baseline justify-between gap-4">
        <h1 className="text-xl font-semibold tracking-tight">
          {t("people.title")}
        </h1>
        <Link
          to="/people/new"
          className="inline-flex items-center gap-1.5 rounded-md bg-ink-accent px-3 py-2 text-sm font-medium text-white shadow-sm transition-colors hover:bg-ink-accent/90"
        >
          <Plus className="h-4 w-4" />
          {t("dashboard.addPerson")}
        </Link>
      </header>
      <PeopleTable initial={peopleQ.data ?? []} />
    </div>
  );
}
