import { useLocation } from "react-router-dom";
import { cn } from "@/lib/cn";

/**
 * Page-content wrapper. Defaults to the centered max-w-7xl shell used
 * by every page; the Tree view opts into a near-full-width layout
 * (~10px gutters) so big family graphs have room to breathe.
 *
 * Pathname-driven so each page doesn't have to opt in manually.
 */
export function AppShell({ children }: { children: React.ReactNode }) {
  const { pathname } = useLocation();
  const wide = pathname.startsWith("/tree");
  return (
    <main
      className={cn(
        wide ? "mx-[10px] py-4" : "mx-auto max-w-7xl px-4 py-6",
      )}
    >
      {children}
    </main>
  );
}
