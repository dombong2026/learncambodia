# MCP.SMM — native social publishing integration

Phase MCP.SMM.1 begins with an isolated READ adapter. The adapter is not remotely callable. No production activation, OAuth expansion, scheduler change or migration is included.

## Existing integration points
- OAuth JSON-RPC: routes/api.php, McpOAuthReadOnlyController, McpOAuthDraftController, McpOAuthDraftScopePolicy.
- Web publishing: routes/admin-social-media.php, AdminSocialPublishingController.
- Canonical ownership, status and revision: SocialPublishingPage, SocialPublishingPost.
- Media snapshots: SocialPostPhotos, SocialFeaturedPhoto, SocialPostVideo.
- Existing delivery and scheduling: SocialPostDelivery and social-publishing configuration.

## Target native registry (additive, proposed)
Preserve all 44 currently connected tool definitions and behavior. Do not register any of the following in the public catalog.

| Tool | Operation | Required authorization |
| --- | --- | --- |
| list_social_destinations | Read safe destination metadata | social read |
| list_social_posts | Read paginated status summaries | social read |
| get_social_post_status | Read one manageable post | social read |
| get_social_post_draft | Read body and current revision of manageable draft | social read |
| list_social_media | Read approved library/featured media metadata | social read + media permission as applicable |
| create_social_post_draft | Create draft for selected destinations | social draft |
| update_social_post_draft | Revision-bound draft-only edit | social draft |
| attach_social_featured_media | Snapshot existing authorized media onto draft | social draft + applicable media permission |
| preview_social_schedule | Validate future times, destination capability and revisions without mutation | social schedule |
| schedule_multiple_social_posts | Explicitly approved, revision-bound batch scheduling | social schedule |

Scope names and exact registry count remain subject to verified OAuth integration. Separate social scopes from educational draft scopes; no existing token implicitly acquires new authority. Require live active account and social-publishing permission for every call. Reuse selected administrator and signed-token checks, exact issuer/audience/client and scope validation. Preserve existing personal LinkedIn destination ownership and shared Page rules. Provide consent and metadata challenges using existing OAuth conventions. Keep feature gates default closed and production acceptance separate from rehearsal.

## Scheduling contract
- Future-only, within existing 90-day window, Asia/Phnom_Penh or explicit validated offset.
- Maximum 10 draft/destination records per batch initially; expand only after tests. If 10 distinct messages target two destinations each, split into two reviewed batches or explicitly accept a tested larger limit.
- Preview must bind destination IDs, exact content/media revision, times, actor and expiry. Explicit confirmation of the exact reviewed batch is mandatory. Existing dashboard password-confirmation requirements must not be weakened: require separately accepted fresh authorization or equivalent server-side approval before scheduling.
- Recheck permission, destination connection, provider feature flags, scheduler flags and draft revisions in transaction. Lock rows in deterministic order. Reject all on any invalid item. Idempotent retries must not create or schedule duplicate records.
- Reuse existing scheduler state and delivery service; no direct provider calls in scheduling tool. No immediate publishing, destructive operations or automatic retry of uncertain outcomes.
- Status adapter reports local scheduler state; never equate processing/uncertain with published or claim independent provider verification. Return only validated public publication URLs. Any future reconciliation must be separately authorized.
- No OAuth tokens, private paths, snapshot metadata, credentials or arbitrary provider errors in tool output or audit logs.

## Acceptance sequence
1. Validate READ adapter: authorized/unauthorized/inactive actors, destination ownership, filters, pagination, public IDs, malformed arguments, redacted outputs, local status and URL semantics.
2. Implement independent OAuth issuance/dispatch and gates; preserve existing tool definitions and test old-token denial.
3. Implement draft creation/edit and media snapshot reuse with rollback, ownership, revision and provider capability checks.
4. Implement preview and atomic batch schedule, idempotency, concurrency, explicit authorization and future time checks. Fake providers; do not send real posts.
5. Run targeted suites and existing CI; independently compare registry definitions and evidence. Prepare preview and production activation only after acceptance and authorization.

MCP.SMM.1 is not a completed integration. The new class is intentionally isolated; no actual draft or scheduled post has been created.
