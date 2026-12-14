import SessionBoundary from "@/components/auth/SessionBoundary";
import PlatformLoginForm from "@/components/auth/PlatformLoginForm";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Platform Console Sign In | Nakhoda",
  description: "Internal admin sign in",
};

export default function PlatformLoginPage() {
  return <SessionBoundary view="sign-in"><PlatformLoginForm /></SessionBoundary>;
}
