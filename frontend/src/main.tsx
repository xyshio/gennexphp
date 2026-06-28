import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { BrowserRouter } from "react-router-dom";
import "./globals.css";
import { App } from "./App";

/**
 * Vite entry. `BrowserRouter` with no `basename` — relative links
 * resolve against whatever subfolder the SPA is hosted under, so
 * `https://domain.pl/gennex/` works without rebuild. apiUrl() in
 * lib/api.ts computes the matching base for fetch URLs.
 */
const root = document.getElementById("root");
if (!root) throw new Error("Missing #root in index.html");

createRoot(root).render(
  <StrictMode>
    <BrowserRouter>
      <App />
    </BrowserRouter>
  </StrictMode>,
);
