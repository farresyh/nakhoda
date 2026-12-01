import nextVitals from "eslint-config-next/core-web-vitals";
import nextTs from "eslint-config-next/typescript";
import { defineConfig, globalIgnores } from "eslint/config";

const eslintConfig = defineConfig([
  ...nextVitals,
  ...nextTs,
  {
    // ADR-020: auth transitions require a full request to avoid stale Router Cache.
    // Keep the rule enabled elsewhere; only these login/logout components opt out.
    files: [
      "src/components/auth/SignInForm.tsx",
      "src/components/auth/PlatformLoginForm.tsx",
      "src/components/header/UserDropdown.tsx",
      "src/components/platform/PlatformHeader.tsx",
    ],
    rules: {
      "@next/next/no-location-assign-relative-destination": "off",
    },
  },
  {
    // Node regression tests use the dependency-free CommonJS TS fixture loader.
    files: ["tests/recording-*.cjs", "tests/chat-*.cjs", "tests/tools-*.cjs"],
    rules: { "@typescript-eslint/no-require-imports": "off" },
  },
  // Override default ignores of eslint-config-next.
  globalIgnores([
    // Default ignores of eslint-config-next:
    ".next/**",
    "out/**",
    "build/**",
    "next-env.d.ts",
  ]),
]);

export default eslintConfig;
