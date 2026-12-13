"use client";
import Input from "@/components/form/input/InputField";
import Label from "@/components/form/Label";
import Button from "@/components/ui/button/Button";
import { EyeCloseIcon, EyeIcon } from "@/icons";
import { ApiError } from "@/lib/api/client";
import { resetPassword } from "@/lib/api/auth";
import Image from "next/image";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useAuth } from "@/context/AuthContext";
import React, { useEffect, useState } from "react";

// docs/adr.md ADR-068 #1/#7/#9 — token + email arrive via the emailed
// link's query string (?token=...&email=...), same page for every role
// (backend logic is role-agnostic; there's no must_change_password redirect
// to branch on here since the user is choosing this password themselves).
export default function ResetPasswordForm() {
  const searchParams = useSearchParams();
  const [{ token, email }] = useState(() => ({
    token: searchParams.get("token") ?? "",
    email: searchParams.get("email") ?? "",
  }));
  const { user, logout, refresh } = useAuth();

  useEffect(() => {
    if (!token && !email) return;
    const url = new URL(window.location.href);
    url.searchParams.delete("token");
    url.searchParams.delete("email");
    window.history.replaceState(window.history.state, "", url);
  }, [token, email]);

  const [showPassword, setShowPassword] = useState(false);
  const [password, setPassword] = useState("");
  const [confirm, setConfirm] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [done, setDone] = useState(false);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    if (password !== confirm) {
      setError("The password confirmation does not match.");
      return;
    }
    setIsSubmitting(true);
    try {
      await resetPassword(token, email, password);
      setDone(true);
      // Updating a password is final. A subsequent session read failure must
      // not turn it into a misleading "reset failed" retry prompt.
      void refresh().catch(() => {});
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to reset the password right now.");
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="flex flex-col flex-1 lg:w-1/2 w-full">
      <div className="flex flex-col justify-center flex-1 w-full max-w-md mx-auto">
        <div>
          <div className="mb-6 lg:hidden">
            <Image className="dark:hidden" src="/images/logo/logo.png" alt="Nakhoda" width={160} height={54} />
            <Image className="hidden dark:block" src="/images/logo/logo-dark.png" alt="Nakhoda" width={160} height={54} />
          </div>
          <div className="mb-5 sm:mb-8">
            <h1 className="mb-2 font-semibold text-gray-800 text-title-sm dark:text-obsidian-on-surface sm:text-title-md">
              Reset your password
            </h1>
            <p className="text-sm text-gray-500 dark:text-obsidian-on-surface-variant">Choose a new password below.</p>
          </div>
          {done ? (
            <div className="space-y-6">
              <div className="rounded-lg border border-success-500 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/15 dark:text-success-400">
                Your password has been reset.
              </div>
              {error && <p role="alert" className="text-error-600">{error}</p>}
              {user ? (
                <Button type="button" size="sm" className="w-full" onClick={async () => {
                  try {
                    await logout();
                    window.location.assign(new URL("/signin", window.location.origin));
                  } catch {
                    setError("Could not sign out. Please try again.");
                  }
                }}>
                  Sign out to sign in with the new password
                </Button>
              ) : (
                <Link href="/signin" className="inline-flex min-h-11 w-full items-center justify-center rounded-md bg-brand-500 px-5 text-sm font-medium text-brand-950">
                  Sign in
                </Link>
              )}
            </div>
          ) : !token || !email ? (
            <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
              This reset link is missing or invalid. Request a new one from the{" "}
              <Link href="/forgot-password" className="underline">
                forgot password
              </Link>{" "}
              page.
            </div>
          ) : (
            <form onSubmit={handleSubmit}>
              <div className="space-y-6">
                {error && (
                  <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
                    {error}
                  </div>
                )}
                <div>
                  <Label>
                    New password <span className="text-error-500">*</span>{" "}
                  </Label>
                  <Input
                    type={showPassword ? "text" : "password"}
                    placeholder="At least 8 characters"
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                  />
                </div>
                <div>
                  <Label>
                    Confirm new password <span className="text-error-500">*</span>{" "}
                  </Label>
                  <div className="relative">
                    <Input
                      type={showPassword ? "text" : "password"}
                      placeholder="Re-enter your new password"
                      value={confirm}
                      onChange={(e) => setConfirm(e.target.value)}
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
                <div>
                  <Button type="submit" className="w-full" size="sm" disabled={isSubmitting}>
                    {isSubmitting ? "Resetting..." : "Reset password"}
                  </Button>
                </div>
              </div>
            </form>
          )}
        </div>
      </div>
    </div>
  );
}
