import SignInForm from "@/components/auth/SignInForm";
import { Metadata } from "next";

export const metadata: Metadata = {
  title: "Sign In | Nakhoda",
  description: "Sign in to Nakhoda",
};

export default function SignIn() {
  return <SignInForm />;
}
