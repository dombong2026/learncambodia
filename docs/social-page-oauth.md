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
