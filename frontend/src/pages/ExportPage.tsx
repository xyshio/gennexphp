import { useQuery } from "@tanstack/react-query";
import { Download, FileDown, Info, Loader2 } from "lucide-react";
import { apiFetch, apiUrl } from "@/lib/api";
import { isParentChild } from "@/lib/graph";
import type { Person, Relationship } from "@/lib/types";

export function ExportPage() {
  const q = useQuery({
    queryKey: ["export-stats"],
    queryFn: async () => {
      const [p, r, meta] = await Promise.all([
        apiFetch<{ persons: Person[] }>(apiUrl("people")),
        apiFetch<{ relationships: Relationship[] }>(apiUrl("relationships")),
        apiFetch<{ name?: string }>(apiUrl("settings", { key: "meta" })).catch(
          () => ({}) as { name?: string },
        ),
      ]);
      return {
        personCount: p.persons.length,
        marriages: r.relationships.filter((x) => x.type === "marriage").length,
        partnerships: r.relationships.filter((x) => x.type === "partnership")
          .length,
        parentChild: r.relationships.filter(isParentChild).length,
        name: meta.name ?? "family",
      };
    },
  });

  if (q.isLoading) {
    return (
      <div className="flex h-40 items-center justify-center gap-2 text-sm text-ink-muted">
        <Loader2 className="h-4 w-4 animate-spin" />
        Loading…
      </div>
    );
  }
  if (q.isError) {
    return (
      <div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
        {(q.error as Error).message}
      </div>
    );
  }
  const s = q.data!;
  const empty = s.personCount === 0;

  return (
    <div className="flex flex-col gap-6">
      <header>
        <h1 className="text-2xl font-bold tracking-tight">Export GEDCOM</h1>
        <p className="mt-1 max-w-2xl text-sm text-ink-muted">
          Pack the current tree into a standard{" "}
          <code className="rounded bg-ink-bg px-1 text-[11px]">.ged</code> file
          you can re-import into MyHeritage, Ancestry, FamilySearch or back
          into gennex on another machine.
        </p>
      </header>

      <section className="rounded-lg border border-ink-border bg-ink-panel p-5 shadow-sm">
        <h2 className="text-sm font-semibold uppercase tracking-wider text-ink-muted">
          What's in the file
        </h2>
        <dl className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
          <Stat label="Persons" value={s.personCount} />
          <Stat label="Marriages" value={s.marriages} />
          <Stat label="Partnerships" value={s.partnerships} />
          <Stat label="Parent-child" value={s.parentChild} />
        </dl>
      </section>

      <section className="rounded-lg border border-ink-border bg-ink-panel p-5 shadow-sm">
        <h2 className="text-sm font-semibold uppercase tracking-wider text-ink-muted">
          Download
        </h2>
        {empty ? (
          <p className="mt-3 text-sm italic text-ink-muted">
            Nothing to export yet — add at least one person or import a tree
            first.
          </p>
        ) : (
          <div className="mt-3 flex flex-wrap items-center gap-3">
            {/* Browser handles the download — no special JS needed
                since the PHP endpoint sets the right Content-Disposition. */}
            <a
              href={apiUrl("gedcom-export")}
              download
              className="inline-flex items-center gap-2 rounded-md bg-ink-accent px-4 py-2 text-sm font-medium text-white shadow-sm transition-colors hover:bg-ink-accent/90"
            >
              <FileDown className="h-4 w-4" />
              Download {s.name}.ged
            </a>
            <p className="inline-flex items-center gap-1.5 text-xs text-ink-muted">
              <Download className="h-3 w-3" />
              GEDCOM 5.5.1, UTF-8 with BOM, CRLF
            </p>
          </div>
        )}
      </section>

      <section className="rounded-lg border border-sky-200 bg-sky-50 p-5">
        <h3 className="flex items-center gap-1.5 text-sm font-semibold text-sky-900">
          <Info className="h-4 w-4" />
          What rounds-trips and what doesn't
        </h3>
        <ul className="mt-2 ml-5 list-disc space-y-1 text-xs text-sky-900/80">
          <li>
            <strong>Round-trip:</strong> name + maiden, sex, birth + death
            date/place, notes, parent-child links, marriages (with date and
            divorced flag), partnerships (emitted as ENGA tag).
          </li>
          <li>
            <strong>Not in the file:</strong> photo binaries, archive scans,
            internal UUIDs (fresh xrefs each export).
          </li>
          <li>
            <strong>Full backup including photos?</strong> Copy the whole{" "}
            <code>data/</code> directory.
          </li>
        </ul>
      </section>
    </div>
  );
}

function Stat({ label, value }: { label: string | number; value: number | string }) {
  return (
    <div className="rounded-md border border-ink-border bg-ink-panel p-3">
      <dt className="text-[11px] uppercase tracking-wider text-ink-muted">
        {label}
      </dt>
      <dd className="mt-1 text-2xl font-semibold tabular-nums text-ink-text">
        {value}
      </dd>
    </div>
  );
}
