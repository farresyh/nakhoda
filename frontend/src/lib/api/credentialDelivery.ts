/** Delivery is best-effort after the account action commits. No token or password is returned. */
export type CredentialDelivery = {
  kind: "invitation" | "reset";
  status: "sent" | "throttled" | "unavailable";
};
