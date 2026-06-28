import { Link, useParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { GitBranch, Loader2 } from "lucide-react";
import { apiFetch, apiUrl } from "@/lib/api";
import { ArchiveScans } from "@/components/ArchiveScans";
import { CentralPersonButton } from "@/components/CentralPersonButton";
import { PersonForm } from "@/components/PersonForm";
import { PhotoGallery } from "@/components/PhotoGallery";
import { RelationshipsPanel } from "@/components/RelationshipsPanel";
import type { Person, Relationship } from "@/lib/types";

/**
 * Person edit page. Fetches person + full tree (for relationships
 * picker + central-person flag). The Node version did this server-
 * side; here it's three parallel client fetches gated by the same
 * useQuery so they stream in together.
 */
export function EditPersonPage() {
  const { id } = useParams<{ id: string }>();

  const q = useQuery({
    queryKey: ["edit-person", id],
    queryFn: async () => {
      if (!id) throw new Error("Missing id");
      const [person, people, rels, meta] = await Promise.all([
        apiFetch<{ person: Person }>(apiUrl("people", { id })),
        apiFetch<{ persons: Person[] }>(apiUrl("people")),
        apiFetch<{ relationships: Relationship[] }>(apiUrl("relationships")),
        apiFetch<{ centralPersonId?: string }>(
          apiUrl("settings", { key: "meta" }),
        ).catch(() => ({}) as { centralPersonId?: string }),
      ]);
      return {
        person: person.person,
        persons: people.persons,
        relationships: rels.relationships,
        centralPersonId: meta.centralPersonId,
      };
    },
    enabled: !!id,
  });

  if (q.isLoading || !id) {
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
  const { person, persons, relationships, centralPersonId } = q.data!;
  const isCentral = centralPersonId === id;

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-wrap items-start justify-end gap-3">
        <Link
          to={`/tree?root=${encodeURIComponent(id)}`}
          className="inline-flex items-center gap-1.5 rounded-md border border-ink-border bg-ink-panel px-3 py-1.5 text-xs font-medium text-ink-text transition-colors hover:border-ink-accent/40 hover:bg-ink-accent/5 hover:text-ink-accent"
        >
          <GitBranch className="h-3.5 w-3.5" />
          Show in tree
        </Link>
        <CentralPersonButton personId={id} isCentral={isCentral} />
      </div>
      <PersonForm initial={person} />
      <PhotoGallery personId={id} initialPhotos={person.photos} />
      <RelationshipsPanel
        personId={id}
        initialPersons={persons}
        initialRelationships={relationships}
      />
      <ArchiveScans personId={id} initialScans={person.archiveScans ?? []} />
    </div>
  );
}
