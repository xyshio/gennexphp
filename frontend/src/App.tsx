import { useState } from "react";
import { Navigate, Route, Routes } from "react-router-dom";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { AppChrome } from "@/components/AppChrome";
import { LocaleProvider } from "@/components/LocaleProvider";
import { ThemeProvider } from "@/components/ThemeProvider";
import { EditPersonPage } from "@/pages/EditPersonPage";
import { ExportPage } from "@/pages/ExportPage";
import { ImportPage } from "@/pages/ImportPage";
import { LoginPage } from "@/pages/LoginPage";
import { NewPersonPage } from "@/pages/NewPersonPage";
import { PeoplePage } from "@/pages/PeoplePage";
import { TreePage } from "@/pages/TreePage";

/**
 * Root component — providers + route table. Auth gate is per-page:
 * each protected page calls apiFetch with redirectOn401 which sends
 * the browser to /login if the PHP session is missing. The `/`
 * redirect to `/tree` mirrors the Node version's post-login default.
 */
export function App() {
  const [client] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: {
            staleTime: 30_000,
            retry: false,
            refetchOnWindowFocus: false,
          },
          mutations: {
            retry: false,
          },
        },
      }),
  );

  return (
    <QueryClientProvider client={client}>
      <ThemeProvider>
        <LocaleProvider>
          <AppChrome>
            <Routes>
              <Route path="/" element={<Navigate to="/tree" replace />} />
              <Route path="/login" element={<LoginPage />} />
              <Route path="/tree" element={<TreePage />} />
              <Route path="/people" element={<PeoplePage />} />
              <Route path="/people/new" element={<NewPersonPage />} />
              <Route path="/people/:id/edit" element={<EditPersonPage />} />
              <Route path="/import" element={<ImportPage />} />
              <Route path="/export" element={<ExportPage />} />
              <Route path="*" element={<Navigate to="/tree" replace />} />
            </Routes>
          </AppChrome>
        </LocaleProvider>
      </ThemeProvider>
    </QueryClientProvider>
  );
}
