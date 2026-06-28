import { useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { Handle, Position, useStore, type NodeProps } from "@xyflow/react";
import { Archive, Crown, Heart, Loader2, Target } from "lucide-react";
import { cn } from "@/lib/cn";
import { apiFetch, apiUrl, photoUrl } from "@/lib/api";
import { useLocale } from "@/components/LocaleProvider";
import type { TreeNodeData } from "@/lib/treeLayout";

/**
 * Card node for one person in the family-tree canvas. Same structure
 * as the Node version — sex band, avatar/initials, name + year line,
 * spouse badge, plus outer-wrapper badges (root crown, archive flag,
 * hidden-parent markers, target icon).
 *
 * Adapted for React Router: Link / useNavigate replace next/link /
 * useRouter. photo URLs go through the photoUrl() helper since the
 * PHP backend serves binaries via query-string-based endpoints.
 */
export function TreeNode({ data }: NodeProps & { data: TreeNodeData }) {
  const { person, isRoot, spouseIds } = data;
  const { t } = useLocale();
  const navigate = useNavigate();
  const [centeringPending, setCenteringPending] = useState(false);

  const birthYear = yearOf(person.birthDate);
  const deathYear = yearOf(person.deathDate);
  let yearLabel: string | null = null;
  if (birthYear && deathYear) yearLabel = `${birthYear} – ${deathYear}`;
  else if (birthYear) yearLabel = birthYear;
  else if (deathYear) yearLabel = `– ${deathYear}`;

  const zoom = useStore((s) => s.transform[2]);
  const compact = zoom < 0.55;

  async function makeCentral(e: React.MouseEvent) {
    e.preventDefault();
    e.stopPropagation();
    if (centeringPending) return;
    setCenteringPending(true);
    try {
      await apiFetch(apiUrl("settings", { key: "central-person" }), {
        method: "PUT",
        json: { personId: person.id },
      });
      navigate("/tree");
      // Force a fresh tree fetch — `navigate("/tree")` is a no-op when
      // we're already on /tree (which we are when the user clicks a
      // node), so we need a follow-up rerun via navigate(0) — a hard
      // reload of the current route.
      navigate(0);
    } catch (err) {
      console.warn("[tree-node] central-person fetch threw:", err);
    } finally {
      setCenteringPending(false);
    }
  }

  const initials =
    `${person.firstName[0] ?? ""}${person.lastName[0] ?? ""}`.toUpperCase();
  const sexBand =
    person.sex === "M"
      ? "bg-sky-400"
      : person.sex === "F"
        ? "bg-pink-400"
        : "bg-slate-300";

  return (
    <div className="relative h-[100px] w-[200px]">
      <Link
        to={`/people/${person.id}/edit`}
        className={cn(
          "flex h-full w-full overflow-hidden rounded-lg border bg-ink-panel shadow-sm transition-all hover:shadow-md hover:ring-2 hover:ring-ink-accent/40",
          isRoot
            ? "border-ink-accent ring-2 ring-ink-accent/30"
            : "border-ink-border",
        )}
      >
        <span aria-hidden className={cn("w-1.5 shrink-0", sexBand)} />

        <div className="flex shrink-0 items-center px-2">
          {person.photos[0] ? (
            // eslint-disable-next-line jsx-a11y/alt-text
            <img
              src={photoUrl(person.id, person.photos[0])}
              alt=""
              className="h-12 w-12 rounded-full object-cover ring-1 ring-ink-border"
              loading="lazy"
            />
          ) : (
            <span className="inline-flex h-12 w-12 items-center justify-center rounded-full bg-ink-accent/15 text-sm font-semibold text-ink-accent ring-1 ring-ink-accent/20">
              {initials || "?"}
            </span>
          )}
        </div>

        <div className="flex min-w-0 flex-1 flex-col justify-center px-1 py-2 pr-3">
          <div className="truncate text-sm font-semibold leading-tight text-ink-text">
            {person.firstName} {person.lastName}
          </div>
          {!compact && person.maidenName && (
            <div className="truncate text-[11px] text-ink-muted">
              {t("tree.nee")} {person.maidenName}
            </div>
          )}
          {!compact && yearLabel && (
            <div className="mt-0.5 truncate text-[11px] tabular-nums text-ink-muted">
              {yearLabel}
            </div>
          )}
          {!compact && spouseIds.length > 0 && (
            <div className="mt-0.5 inline-flex items-center gap-1 truncate text-[10px] text-pink-600">
              <Heart className="h-2.5 w-2.5" />
              {spouseIds.length === 1
                ? "partner"
                : `${spouseIds.length} partners`}
            </div>
          )}
        </div>

        <Handle
          type="target"
          position={Position.Top}
          className="!h-0 !w-0 !border-0 !bg-transparent"
        />
        <Handle
          type="source"
          position={Position.Bottom}
          className="!h-0 !w-0 !border-0 !bg-transparent"
        />
        <Handle
          type="source"
          position={Position.Left}
          className="!h-0 !w-0 !border-0 !bg-transparent"
          id="left"
        />
        <Handle
          type="target"
          position={Position.Right}
          className="!h-0 !w-0 !border-0 !bg-transparent"
          id="right"
        />
      </Link>

      {isRoot && (
        <span className="pointer-events-none absolute -top-2 -right-2 inline-flex h-6 w-6 items-center justify-center rounded-full bg-amber-500 text-white shadow-sm">
          <Crown className="h-3.5 w-3.5" />
        </span>
      )}

      {!isRoot && (
        <button
          type="button"
          onClick={makeCentral}
          disabled={centeringPending}
          title={t("personForm.setCentral")}
          aria-label={t("personForm.setCentral")}
          className="absolute -bottom-2 -right-2 inline-flex h-7 w-7 items-center justify-center rounded-full bg-ink-accent text-white opacity-70 shadow-sm ring-2 ring-ink-panel transition-all hover:scale-110 hover:opacity-100 disabled:opacity-50"
        >
          {centeringPending ? (
            <Loader2 className="h-3.5 w-3.5 animate-spin" />
          ) : (
            <Target className="h-3.5 w-3.5" />
          )}
        </button>
      )}

      {person.archiveScans && person.archiveScans.length > 0 && (
        <span
          className="pointer-events-none absolute -top-2 -left-2 inline-flex h-6 w-6 items-center justify-center rounded-full bg-amber-500/95 text-white shadow-sm ring-1 ring-amber-200"
          title="Archive scan available"
          aria-label="Archive scan available"
        >
          <Archive className="h-3.5 w-3.5" />
        </span>
      )}

      {data.hiddenParentsBySex.length > 0 && (
        <span
          className="pointer-events-none absolute -top-1.5 left-1/2 flex -translate-x-1/2 gap-1"
          aria-label="Parents exist outside the current depth window"
          title={
            data.hiddenParentsBySex
              .map((s) =>
                s === "M"
                  ? "father not shown"
                  : s === "F"
                    ? "mother not shown"
                    : "parent not shown",
              )
              .join(", ")
          }
        >
          {data.hiddenParentsBySex.map((s) => (
            <span
              key={s}
              className={cn(
                "h-3 w-7 rounded-sm shadow-md ring-2 ring-ink-panel",
                s === "M" && "bg-sky-500",
                s === "F" && "bg-red-500",
                s === "U" && "bg-slate-400",
              )}
            />
          ))}
        </span>
      )}
    </div>
  );
}

function yearOf(iso: string | undefined | null): string | undefined {
  if (!iso) return undefined;
  const m = iso.match(/^(\d{4})/);
  return m ? m[1] : undefined;
}
