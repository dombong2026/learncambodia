# Social Media Manager — Page connection

Native OAuth is optional, disabled by default, and independent from website social login and live publishing. Configure only in the server environment; never commit actual client secrets.

| Environment variable | Value |
| --- | --- |
| SOCIAL_PAGE_OAUTH_ENABLED | false until provider setup is verified |
| SOCIAL_PAGE_FACEBOOK_CLIENT_ID | approved Meta application ID |
| SOCIAL_PAGE_FACEBOOK_CLIENT_SECRET | Meta application secret |
| SOCIAL_PAGE_FACEBOOK_REDIRECT_URI | https://learncambodia.com/dashboard/social-media/oauth/facebook/callback |
| SOCIAL_PAGE_LINKEDIN_CLIENT_ID | approved LinkedIn application ID |
| SOCIAL_PAGE_LINKEDIN_CLIENT_SECRET | LinkedIn application secret |
| SOCIAL_PAGE_LINKEDIN_REDIRECT_URI | https://learncambodia.com/dashboard/social-media/oauth/linkedin/callback |

Register exact callback URLs with each provider (use the development preview origin for preview, with separate credentials). Meta requires Page access and approved pages_show_list, pages_read_engagement and pages_manage_posts permissions. LinkedIn requires approved organization publishing access, rw_organization_admin and w_organization_social. Verify API version compatibility and granted permissions with the provider dashboards.

The administrator selects discovered Pages, and the existing Page identity/role verification runs again before saving. Tokens are encrypted in the database; pending selections are encrypted in the configured cache for ten minutes. Use a shared server-side cache and session store on multi-instance deployments. Configure access logs and monitoring to avoid recording OAuth callback query strings or outbound token requests. Known LinkedIn expiry disables publishing; reconnect when expired. Facebook Page token expiry is not assumed; provider verification is required before every delivery. Manual connections remain available; automatic refresh is not included.

Apply the additive token-expiry migration during the authorized preview deployment. Keep SOCIAL_PUBLISHING_ENABLED and SOCIAL_PUBLISHING_SCHEDULER_ENABLED false during connection-only verification. No authorization step publishes a post. Live test of OAuth requires approved provider applications and an authorized administrator; isolated HTTP fakes do not establish real provider approval.

## Connection-only checklist

For LinkedIn, request Community Management API access and verify both scopes on the application's Auth tab. Keep the existing sign-in callback and add the separate Page callback shown above. A client ID or client secret is not a publishing access token. For manual LinkedIn connections use an authorized member access token; for Facebook use the exact Page token. Never paste credentials into chat, issue reports or logs.

Native discovery returns up to 50 Facebook Pages or 25 LinkedIn organizations per flow; save up to 10 at a time. There is no fixed total stored-Page limit in the application. Publishing batches are limited to 10 destinations. Provider permissions and rate limits still apply.

Only enable SOCIAL_PAGE_OAUTH_ENABLED after the exact callback, server credentials, provider approvals and secure logging have been verified. Keep publishing and scheduling disabled. Refresh Laravel's configuration cache with the site's PHP runtime after authorized environment changes. Test connection and selection only; do not create a real post.

Connection errors use fixed messages for invalid/expired token, permission, API version, rate limit, service availability, Page identity and organization role. No raw provider response, token or exception text is displayed. A successful Page identity/role check alone is not a guarantee of actual publishing permission; confirm scopes in the provider dashboard.


## LinkedIn personal profile (UI.21.8)

Use the original developer app with Share on LinkedIn and Sign In with LinkedIn using OpenID Connect. This is separate from organization OAuth and existing website sign-in.

```dotenv
SOCIAL_LINKEDIN_MEMBER_OAUTH_ENABLED=false
SOCIAL_LINKEDIN_MEMBER_CLIENT_ID=
SOCIAL_LINKEDIN_MEMBER_CLIENT_SECRET=
SOCIAL_LINKEDIN_MEMBER_REDIRECT_URI=https://learncambodia.com/dashboard/social-media/oauth/linkedin-member/callback
SOCIAL_LINKEDIN_MEMBER_PUBLISHING_ENABLED=false
```

Register the exact callback, use the app's real credentials privately, and check openid, profile and w_member_social. OAuth can be enabled independently of Page OAuth. Keep the global publishing and scheduler switches and member publishing switch false for connection-only testing. Never log callback query strings, tokens or client secrets. The OAuth token exchange uses the authenticated member's UserInfo subject to construct a person URN; manual member IDs/tokens are not accepted. Select and confirm the discovered profile before saving. The connecting administrator alone can access or use the profile, including drafts and scheduled delivery; an existing profile cannot be transferred to another administrator. Reconnect before expiry; no automatic refresh. Existing Page permissions and behavior are unchanged. No additional schema migration is needed beyond PR #186's existing migrations.

Member text and URLs continue to use the documented Share on LinkedIn UGC endpoint. UI.35.4 adds one optional image from a direct JPEG/PNG upload, Media Library or public featured cover (WebP converted to JPEG by the existing snapshot service). Set `SOCIAL_LINKEDIN_MEMBER_IMAGES_ENABLED=true` only after authorized preview acceptance; default false. Member video is separately gated by UI.35.5; multiple photos and rich link previews remain unsupported. See social-video-publishing.md for video entitlement and activation requirements. The same `w_member_social` grant is documented for image shares; no organization access or new scope is required by this design. Use the member-owned `/v2/assets?action=registerUpload` flow with synchronous upload, exact LinkedIn HTTPS asset upload host/path validation and binary PUT, followed by one `/v2/ugcPosts` IMAGE request. If synchronous registration or upload is rejected, do not publish a text fallback. If the final response is ambiguous, do not retry. Actual provider entitlement and synchronous upload compatibility must be confirmed using a separately authorized real image post. Real provider compatibility and user consent must be verified before enabling member publication. No connection operation sends a public post.

Reference: https://learn.microsoft.com/linkedin/consumer/integrations/self-serve/share-on-linkedin
