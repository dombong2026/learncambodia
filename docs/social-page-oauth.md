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
