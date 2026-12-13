import type { CredentialDelivery } from "@/lib/api/credentialDelivery";

export function credentialDeliveryMessage(email: string, delivery?: CredentialDelivery): string {
  if (!delivery) return `The account action completed. This server has not yet switched to links. Ask ${email} to check their email.`;
  if (delivery.status === "sent") {
    const subject = delivery.kind === "invitation" ? "setup" : "reset";
    return `A one-time ${subject} link was sent to ${email}. The recipient chooses their own password.`;
  }
  if (delivery.status === "throttled") return `A link was prepared recently for ${email}. Ask them to check their inbox and spam folder, or retry in a minute.`;
  return `Email delivery to ${email} could not be confirmed. Check the address and send a new link after a minute. Do not create another account.`;
}

export default function CredentialDeliveryNotice({ email, delivery }: { email: string; delivery?: CredentialDelivery }) {
  return (
    <p role={delivery?.status === "unavailable" ? "alert" : "status"} className="mb-5 break-words text-sm text-gray-600 dark:text-gray-300">
      {credentialDeliveryMessage(email, delivery)}
    </p>
  );
}
