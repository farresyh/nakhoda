"use client";
import Input from "@/components/form/input/InputField";
import Label from "@/components/form/Label";
import Button from "@/components/ui/button/Button";
import { EyeCloseIcon, EyeIcon } from "@/icons";
import { useAuth } from "@/context/AuthContext";
import { ApiError } from "@/lib/api/client";
import { changePassword } from "@/lib/api/auth";
import Image from "next/image";
import Link from "next/link";
import React, { useState } from "react";

// docs/adr.md ADR-065 #6 — force-change-on-first-login page. Any role lands
// here (leader/agent from SignInForm, platform_admin from PlatformLoginForm)
// when their must_change_password flag is set; the redirect target after
// success matches which portal that role belongs to.
export default function ChangePasswordForm() {
  const { logout, refresh } = useAuth();
  const [showPassword, setShowPassword] = useState(false);
  const [current, setCurrent] = useState("");
  const [next, setNext] = useState("");
  const [confirm, setConfirm] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    if (next !== confirm) {
      setError("The new password confirmation does not match.");
      return;
    }
    setIsSubmitting(true);
    try {
      const updated = await changePassword(current, next);
      await refresh();
      // Hard navigation (ADR-020) — same reason as the login forms: the
      // proxy's optimistic check + Router Cache need a full document request.
      window.location.assign(updated.role === "platform_admin" ? new URL("/platform/organizations", window.location.origin) : new URL("/", window.location.origin));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to change password right now.");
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
              Set a new password
            </h1>
            <p className="text-sm text-gray-500 dark:text-obsidian-on-surface-variant">
              Your account is using a temporary password. Choose a new one to continue.
            </p>
          </div>
          <div>
            <form onSubmit={handleSubmit}>
              <div className="space-y-6">
                {error && (
                  <div className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
                    {error}
                  </div>
                )}
                <div>
                  <Label>
                    Current password <span className="text-error-500">*</span>{" "}
                  </Label>
                  <Input
                    type={showPassword ? "text" : "password"}
                    placeholder="Enter your temporary password"
                    value={current}
                    onChange={(e) => setCurrent(e.target.value)}
                  />
                </div>
                <div>
                  <Label>
                    New password <span className="text-error-500">*</span>{" "}
                  </Label>
                  <Input
                    type={showPassword ? "text" : "password"}
                    placeholder="At least 8 characters"
                    value={next}
                    onChange={(e) => setNext(e.target.value)}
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
                    {isSubmitting ? "Saving..." : "Update password"}
                  </Button>
                </div>
              </div>
            </form>
            <div className="mt-5 flex flex-wrap items-center gap-4 text-sm">
              <Link href="/forgot-password" className="underline">
                Request a password link
              </Link>
              <button type="button" className="underline" onClick={async () => {
                try {
                  await logout();
                  window.location.assign(new URL("/signin", window.location.origin));
                } catch {
                  setError("Could not sign out. Please try again.");
                }
              }}>
                Sign out
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
