# Simple publishing workflow (UI.21.4)

- Delete a draft only after explicit confirmation and a matching content revision. Published, scheduled and uncertain records are never deleted by this action.
- Duplicate a draft, cancelled post or confirmed published post into a fresh, unscheduled draft. Never carry publication IDs or attempt status into the copy. An uncertain or in-progress attempt cannot be duplicated.
- Reschedule an approved, future scheduled post using the existing Cambodia-time window (90 days). Require fresh confirmation, matching revision and previous timestamp, current Page connection and enabled publishing/scheduling flags.
- Show provider-specific links only for confirmed published posts with validated identifiers. Links are constructed from provider IDs; external availability is not independently verified.

Shared immutable media snapshots are retained on draft deletion to avoid breaking other Page drafts and history. Orphan cleanup is not included; a future garbage collector must check all references. No provider request is made by these four local management actions. Multiple selected Pages generate independent drafts linked by a batch ID. Review every remaining draft on one screen and confirm all together. The exact set of current draft IDs and revisions must match; confirmation atomically schedules every destination. A blank schedule queues them for immediate scheduler processing. Both publishing flags must be enabled. Individual review is still available. The scheduler continues prepared LinkedIn videos; see social-video-publishing.md.
