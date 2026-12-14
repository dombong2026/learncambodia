# MCP.SMM.7D.5C — Signed independent resource contention

Accepted runtime parent: 844507a46ee33f0f097a80788b48fd6f535d5584. Prior evidence: 23 successful workflows, 21,289 combined database assertions, 386 targeted assertions, 592 browser passes, 28 skips. No runtime or existing test modifications.

The dedicated PHPUnit fixture is outside normal Unit/Feature discovery. It runs only on a fresh, loopback, CI-specific MySQL schema. It reuses the accepted browser consent, real PKCE issuance and password-confirmed review/approval routes. The parent retains its disposable private signing key; independent worker processes receive only the verification key and disposable request fixture data over private stdin. Actual Laravel HTTP kernel routing, middleware and signed Passport validation execute each schedule request. No provider network calls.

Two races: overlapping approvals with distinct social tokens; then same-token same-approval concurrent replay. Parent holds the actor lock until two distinct MySQL sessions exhibit blocking locking queries; a foreign legacy social grant must reject while both contenders wait. Verify one successful mutation and one conflict, exact post states, winner receipt and loser rollback, success audit counts, durable replay, wrong-token rejection, concurrent idempotency, exact legacy catalog preservation, and no provider state changes.

Acceptance requires actual green targeted CI; no production deployment or migration authorized. After acceptance prepare a pinned closed-gate incremental installation with live baseline checks, byte/metadata recovery, atomic rollback, existing connection verification, and no client registration or activation. Preserve all prior acceptance evidence.
