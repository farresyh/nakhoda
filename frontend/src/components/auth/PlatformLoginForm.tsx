"use client";
import Input from "@/components/form/input/InputField";
import Label from "@/components/form/Label";
import Button from "@/components/ui/button/Button";
import { EyeCloseIcon, EyeIcon } from "@/icons";
import { useAuth } from "@/context/AuthContext";
import { ApiError } from "@/lib/api/client";
import Image from "next/image";
import Link from "next/link";
import React, { useState } from "react";

// docs/adr.md ADR-044 #3/#6 — mirrors SignInForm.tsx's shape exactly, but
// this is the admin-console-only entry point: the backend's /api/login
// doesn't restrict by role, so a leader/agent credential works here too —
// rejected the same way SignInForm rejects a platform_admin, undoing the
// session this action just created rather than leaving it dangling on the
// wrong side.
export default function PlatformLoginForm() {
  const { login, logout } = useAuth();
  const [showPassword, setShowPassword] = useState(false);
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setIsSubmitting(true);
    try {
      const loggedInUser = await login(email, password);
      if (loggedInUser.role !== "platform_admin") {
        await logout();
        setError("This account isn't a platform admin account.");
        return;
      }
      // docs/adr.md ADR-065 #6 — platform admin reset password also sets the
      // temporary-password flag; same force-change flow as the product side.
      if (loggedInUser.must_change_password) {
        window.location.href = "/change-password";
        return;
      }
      // Hard navigation — see SignInForm.tsx's identical comment on
      // proxy.ts + Router Cache.
      window.location.href = "/platform/organizations";
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to sign in right now.");
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="flex min-h-screen w-full items-center justify-center bg-gray-50 p-6 dark:bg-obsidian-surface">
      <div className="w-full max-w-md rounded-xl border border-gray-200 bg-white p-8 dark:border-obsidian-outline-variant dark:bg-obsidian-surface-container">
        <div className="mb-6">
          <div className="mb-6">
            <Image className="dark:hidden" src="/images/logo/logo.png" alt="Nakhoda" width={160} height={54} />
            <Image className="hidden dark:block" src="/images/logo/logo-dark.png" alt="Nakhoda" width={160} height={54} />
          </div>
          <h1 className="mb-2 font-semibold text-gray-800 text-title-sm dark:text-obsidian-on-surface">Platform Console</h1>
          <p className="text-sm text-gray-500 dark:text-obsidian-on-surface-variant">Internal admin sign in — not for agency accounts.</p>
        </div>
        <form onSubmit={handleSubmit}>
          <div className="space-y-6">
            {error && (
              <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
                {error}
              </div>
            )}
            <div>
              <Label>
                Email <span className="text-error-500">*</span>
              </Label>
              <Input type="email" value={email} onChange={(e) => setEmail(e.target.value)} />
            </div>
            <div>
              <div className="flex items-center justify-between">
                <Label>
                  Password <span className="text-error-500">*</span>
                </Label>
                <Link
                  href="/forgot-password"
                  className="text-sm text-brand-500 hover:text-brand-600 dark:text-brand-400"
                >
                  Forgot password?
                </Link>
              </div>
              <div className="relative">
                <Input
                  type={showPassword ? "text" : "password"}
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                />
                <span
                  onClick={() => setShowPassword(!showPassword)}
                  className="absolute z-30 -translate-y-1/2 cursor-pointer right-4 top-1/2"
                >
                  {showPassword ? (
                    <EyeIcon className="fill-gray-500 dark:fill-obsidian-on-surface-variant" />
                  ) : (
                    <EyeCloseIcon className="fill-gray-500 dark:fill-obsidian-on-surface-variant" />
                  )}
                </span>
              </div>
            </div>
            <Button className="w-full" size="sm" disabled={isSubmitting}>
              {isSubmitting ? "Signing in..." : "Sign in"}
            </Button>
          </div>
        </form>
      </div>
    </div>
  );
}
