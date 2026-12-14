/** Safe errors from the access decision; never include raw backend bodies or credentials. */
export class AiAccessError extends Error {
  constructor(public readonly status: 401 | 403 | 503, message: string) {
    super(message);
    this.name = "AiAccessError";
  }

  static fromStatus(status?: number) {
    if (status === 401) return new AiAccessError(401, "Your session has expired. Please sign in again.");
    if (status === 403) return new AiAccessError(403, "This action is not permitted for your account.");
    return new AiAccessError(503, "AI access could not be verified. Please try again.");
  }
}
