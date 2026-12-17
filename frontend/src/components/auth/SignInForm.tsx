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

export default function SignInForm() {
  const { login, logout } = useAuth();
  const [showPassword, setShowPassword] = useState(false);
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<{ title?: string; body: string } | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setIsSubmitting(true);
    try {
      const loggedInUser = await login(email, password);
      // docs/adr.md ADR-044 #3/#6 — this login form is the product portal
      // only; a platform_admin credential works here too (the backend
      // doesn't restrict /api/login by role), but the session it just
      // created gets undone immediately rather than left dangling on the
      // wrong side. Different from a leader/agent's session later landing
      // on a /platform/* URL by mistake (handled by (guarded)/layout.tsx
      // with a plain redirect, no logout) — this is a fresh session THIS
      // action just created, so undoing it is clean, not destructive.
      if (loggedInUser.role === "platform_admin") {
        await logout();
        setError({ body: "This account uses the admin console — sign in at /platform/login instead." });
        return;
      }
      // docs/adr.md ADR-065 #6 — temporary password still in force: send
      // them to set a real one before anything else.
      if (loggedInUser.must_change_password) {
        window.location.href = "/change-password";
        return;
      }
      // Hard navigation, not router.push: proxy.ts's optimistic auth check
      // reads the just-set cookie, and Next's client-side Router Cache can
      // otherwise serve a stale pre-login redirect decision for "/".
      window.location.href = "/";
    } catch (err) {
      setError(err instanceof ApiError
        ? err.signInNotice ?? { body: err.message }
        : { body: "Unable to sign in right now." });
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
              Sign In
            </h1>
            <p className="text-sm text-gray-500 dark:text-obsidian-on-surface-variant">
              Enter your email and password to sign in!
            </p>
          </div>
          <div>
            <form onSubmit={handleSubmit}>
              <div className="space-y-6">
                {error && (
                  <div role="alert" className="rounded-lg border border-error-500 bg-error-50 px-4 py-3 text-sm text-error-600 dark:border-error-500/30 dark:bg-error-500/15 dark:text-error-400">
                    {error.title && <p className="font-semibold">{error.title}</p>}
                    <p>{error.body}</p>
                  </div>
                )}
                <div>
                  <Label>
                    Email <span className="text-error-500">*</span>{" "}
                  </Label>
                  <Input
                    placeholder="you@agency.com"
                    type="email"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                  />
                </div>
                <div>
                  <div className="flex items-center justify-between">
                    <Label>
                      Password <span className="text-error-500">*</span>{" "}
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
                      placeholder="Enter your password"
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
                <div>
                  <Button className="w-full" size="sm" disabled={isSubmitting}>
                    {isSubmitting ? "Signing in..." : "Sign in"}
                  </Button>
                </div>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  );
}
