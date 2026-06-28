import type { Config } from "tailwindcss";

const config: Config = {
  content: ["./index.html", "./src/**/*.{ts,tsx}"],
  darkMode: ["selector", '[data-theme="dark"]'],
  theme: {
    extend: {
      colors: {
        ink: {
          bg: "rgb(var(--ink-bg) / <alpha-value>)",
          panel: "rgb(var(--ink-panel) / <alpha-value>)",
          border: "rgb(var(--ink-border) / <alpha-value>)",
          text: "rgb(var(--ink-text) / <alpha-value>)",
          muted: "rgb(var(--ink-muted) / <alpha-value>)",
          accent: "rgb(var(--ink-accent) / <alpha-value>)",
        },
      },
    },
  },
  plugins: [],
};

export default config;
