import ResetPasswordForm from "@/components/auth/ResetPasswordForm";
import { Metadata } from "next";
import { Suspense } from "react";

export const metadata: Metadata = {
  title: "Reset Password | Nakhoda",
  description: "Choose a new password for your Nakhoda account",
};

export default function ResetPasswordPage() {
  return (
    // useSearchParams (reading ?token=&email=) needs a Suspense boundary.
    <Suspense fallback={null}>
      <ResetPasswordForm />
    </Suspense>
  );
}
