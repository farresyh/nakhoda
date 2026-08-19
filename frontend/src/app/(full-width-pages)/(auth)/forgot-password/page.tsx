import ForgotPasswordForm from "@/components/auth/ForgotPasswordForm";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Forgot Password | Nakhoda",
  description: "Reset your Nakhoda account password",
};

export default function ForgotPasswordPage() {
  return <ForgotPasswordForm />;
}
