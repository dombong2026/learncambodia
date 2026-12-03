# Social video publishing (UI.21.3)

One MP4 up to 20 MiB per post, either uploaded or selected from the authorized Media Library. Photos and video are mutually exclusive. Video snapshots are private, bounded and checked against their stored SHA-256 digest before delivery. The new nullable video column preserves existing posts. The same existing per-Page draft, confirmation, scheduler, permission, and publishing-disabled controls apply.

Facebook sends one Page video publication request and checks its returned video status. A receipt without a confirmed ready and published state is recorded as uncertain (with the video ID when available). Do not submit again automatically. LinkedIn initializes an organization-owned video, validates the ordered byte partition and signed upload URLs, uploads parts, finalizes and checks availability before creating the organization post. The bounded processing wait can end before LinkedIn finishes; then no public post is created and the attempt is rejected. Durable asynchronous media preparation and safe resume are not implemented in this candidate.

Provider references: https://developers.facebook.com/docs/graph-api/reference/page/videos/ and https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/videos-api?view=li-lms-2026-11 .

Preview deployment must apply the additive video migration and retain all publishing flags disabled. Check server upload_max_filesize, post_max_size and Nginx body-size limit against the 20 MiB app cap. Live API behavior and actual video playback require real authorized provider and browser verification; HTTP fake tests are not evidence of external publication. No changes to provider credentials or scheduler activation are required for visual preview.
