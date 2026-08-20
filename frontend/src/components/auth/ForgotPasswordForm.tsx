"use client";
import Input from "@/components/form/input/InputField";
import Label from "@/components/form/Label";
import Button from "@/components/ui/button/Button";
import { ApiError } from "@/lib/api/client";
import { forgotPassword } from "@/lib/api/auth";
import Image from "next/image";
import Link from "next/link";
import React, { useState } from "react";

// docs/adr.md ADR-068 #9 — shared by both portals (SignInForm and
// PlatformLoginForm each link here); backend logic is role-agnostic.
export default function ForgotPasswordForm() {
  const [email, setEmail] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [sent, setSent] = useState(false);

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setIsSubmitting(true);
    try {
      await forgotPassword(email);
      // ADR-068 #4 — the backend always returns the same generic response,
      // so this "sent" state shows regardless of whether the email exists.
      setSent(true);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Unable to send the reset link right now.");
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
              Forgot password?
            </h1>
            <p className="text-sm text-gray-500 dark:text-obsidian-on-surface-variant">
              Enter your email and we&apos;ll send you a link to reset it.
            </p>
          </div>
          {sent ? (
            <div className="rounded-lg border border-success-500 bg-success-50 px-4 py-3 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/15 dark:text-success-400">
              If that email is registered, a reset link has been sent. Check your inbox.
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
                  <Button className="w-full" size="sm" disabled={isSubmitting}>
                    {isSubmitting ? "Sending..." : "Send reset link"}
                  </Button>
                </div>
              </div>
            </form>
          )}
          <div className="mt-5">
            <p className="text-sm font-normal text-center text-gray-700 dark:text-obsidian-on-surface-variant">
              <Link href="/signin" className="text-brand-500 hover:text-brand-600 dark:text-brand-400">
                Back to sign in
              </Link>
            </p>
          </div>
        </div>
      </div>
    </div>
  );
}
