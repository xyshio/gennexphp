import { useMemo } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Loader2 } from "lucide-react";
import { apiFetch, apiUrl } from "@/lib/api";
import { TreeCanvas } from "@/components/TreeCanvas";
import { TreeToolbar } from "@/components/TreeToolbar";
import type { FamilyTree } from "@/lib/types";

/**
 * Visual family tree. Fetches the whole family.json on mount via
 * TanStack Query (no server-side render here — the Node version had
 * `readTree()` server-side; in the PHP port we trade an SSR data
 * pass for a single client fetch of the same JSON).
 *
 * Root precedence:
 *   1. `?root=ID` URL override (one-off, doesn't persist)
 *   2. `metadata.centralPersonId` (persistent default)
 *   3. First person alphabetically (fallback)
 */
export function TreePage() {
  const [searchParams] = useSearchParams();

  const treeQ = useQuery<FamilyTree>({
    queryKey: ["family-tree"],
    queryFn: async () => {
      // Backend doesn't currently expose the full tree as one endpoint
      // (it splits into /people + /relationships + the metadata is
      // hidden in family.json itself). For the tree view we need all
      // three at once, so fan-out parallel fetches and stitch them.
      const [people, rels, meta] = await Promise.all([
        apiFetch<{ persons: FamilyTree["persons"] }>(apiUrl("people")),
        apiFetch<{ relationships: FamilyTree["relationships"] }>(
          apiUrl("relationships"),
        ),
        apiFetch<{ centralPersonId?: string; name?: string }>(
          apiUrl("settings", { key: "meta" }),
        ).catch(
          () => ({}) as { centralPersonId?: string; name?: string },
        ),
      ]);
      return {
        version: 1,
        metadata: {
          name: meta.name ?? "My Family",
          createdAt: "",
          updatedAt: "",
          centralPersonId: meta.centralPersonId,
        },
        persons: people.persons,
        relationships: rels.relationships,
      };
    },
  });

  const sortedPersons = useMemo(() => {
    const ps = treeQ.data?.persons ?? [];
    return [...ps].sort((a, b) => {
      const ln = a.lastName.localeCompare(b.lastName);
      return ln !== 0 ? ln : a.firstName.localeCompare(b.firstName);
    });
  }, [treeQ.data]);

  if (treeQ.isLoading) {
    return (
      <div className="flex h-[50vh] items-center justify-center gap-2 text-sm text-ink-muted">
        <Loader2 className="h-4 w-4 animate-spin" />
        Loading tree…
      </div>
    );
  }
  if (treeQ.isError) {
    return (
      <div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
        Failed to load: {(treeQ.error as Error).message}
      </div>
    );
  }
  const tree = treeQ.data!;
  if (tree.persons.length === 0) return <EmptyTree />;

  const urlRoot =
    searchParams.get("root") &&
    tree.persons.some((p) => p.id === searchParams.get("root"))
      ? (searchParams.get("root") as string)
      : null;
  const persistedRoot =
    tree.metadata.centralPersonId &&
    tree.persons.some((p) => p.id === tree.metadata.centralPersonId)
      ? tree.metadata.centralPersonId
      : null;
  const rootId = urlRoot ?? persistedRoot ?? sortedPersons[0]?.id ?? "";

  const depthUp = clampDepth(searchParams.get("up"), 3);
  const depthDown = clampDepth(searchParams.get("down"), 3);

  return (
    <div className="flex flex-col gap-3">
      <TreeToolbar
        persons={sortedPersons}
        rootId={rootId}
        depthUp={depthUp}
        depthDown={depthDown}
      />
      <div className="h-[calc(100vh-160px)] overflow-hidden rounded-lg border border-ink-border bg-ink-panel shadow-sm">
        <TreeCanvas
          persons={tree.persons}
          relationships={tree.relationships}
          rootId={rootId}
          depthUp={depthUp}
          depthDown={depthDown}
        />
      </div>
    </div>
  );
}

function EmptyTree() {
  return (
    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed border-ink-border bg-ink-panel p-10 text-center">
      <p className="text-sm font-medium text-ink-text">
        No people in the tree yet.
      </p>
      <p className="text-xs text-ink-muted">
        Add someone manually or import a GEDCOM file.
      </p>
      <div className="flex gap-2 pt-2">
        <Link
          to="/people/new"
          className="inline-flex items-center gap-1.5 rounded-md bg-ink-accent px-3 py-1.5 text-xs font-medium text-white hover:bg-ink-accent/90"
        >
          Add person
        </Link>
        <Link
          to="/import"
          className="inline-flex items-center gap-1.5 rounded-md border border-ink-border bg-ink-panel px-3 py-1.5 text-xs font-medium hover:bg-ink-bg"
        >
          Import GEDCOM
        </Link>
      </div>
    </div>
  );
}

function clampDepth(raw: string | null, fallback: number): number {
  const n = Number(raw);
  if (!Number.isFinite(n)) return fallback;
  return Math.max(0, Math.min(8, Math.round(n)));
}
