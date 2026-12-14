# MCP.SMM.7D.5A — Independent social OAuth foundation

Accepted parent: caf6f0b7a72f80b05c8789139956f182838dc638. This development candidate is not a production installation.

The original client/resource/callback, scope policy and tool catalogs remain unchanged. The independent client is selected only by an exact resource or configured client match; mismatches fail closed. No client registration or consent is performed by installation. All independent gates default to false/empty. The dedicated resource accepts an authenticated ping only; no tool discovery or execution is enabled until the separately reviewed dispatcher phase. The authorization server metadata remains shared with the legacy resource.

Reviewed existing migration database/migrations/2026_11_24_223000_create_mcp_oauth_token_audiences.php (blob 2fcbbd550a52a56d0ed37012d4fc9cf8f60a6e14): access_token_id primary, user_id and client_id indexes, resource string 255, compound client/resource index. OAuth clients use UUID primary keys; no new schema or migration needed for this foundation.

Independent resource: https://learncambodia.com/api/mcp/social-oauth. Protected metadata: https://learncambodia.com/.well-known/oauth-protected-resource/api/mcp/social-oauth. Shared existing authorization and token endpoints. Dedicated client requests exactly mcp:read mcp:social-read mcp:social-draft mcp:social-media mcp:social-schedule. No mixed educational scopes, wildcard, cross-client or cross-resource use. Client and callback must be distinct from legacy, and callback-specific. Existing token audience binding and fresh consent are retained. No scheduling business service changes. Production selected administrator must match all four existing social admin bindings; do not activate or register until separate authorization and acceptance.

Do not use the original closed-gate client registration command to replace the educational client. Future registration, actual callback, independent client activation, ten-tool dispatcher, live consent and connected discovery require separate phases. Preserve accepted CI and deployment evidence; this new candidate requires its own targeted and regression acceptance.
