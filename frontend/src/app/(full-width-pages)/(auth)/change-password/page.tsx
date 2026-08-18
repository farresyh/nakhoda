import ChangePasswordForm from "@/components/auth/ChangePasswordForm";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Set New Password | Nakhoda",
  description: "Choose a new password for your account",
};

export default function ChangePasswordPage() {
  return <ChangePasswordForm />;
}
