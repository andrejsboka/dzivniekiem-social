# Maniem dzīvniekiem — MVP

## Confirmed product decisions
- Standalone WordPress social network, separate from the existing dzivniekiem.lv landing page.
- Name: Maniem dzīvniekiem. User-facing language: Latvian.
- One confirmed email address = one account = one pet profile. No multi-pet account support initially.
- The pet is the public identity; owner email is not public.
- Email registration first; external identity providers deferred.
- Activity feed, friends, comments, reactions, public and restricted posts.
- Photos allowed; no native video, audio or document uploads. External video links permitted.
- Keep the existing main website unchanged until launch; then add a small link to the social network.
- No paid licenses or extra hosting commitments without approval.

## Proposed defaults (validate before adoption)
- Pet name and species required. Photo, breed, birthday, broad locality, interests and biography optional.
- Public, friends-only and owner-only post visibility.
- Server-side image processing: max input 10 MB, max dimensions 1280 px preserving aspect ratio, WebP quality 75, strip EXIF/GPS, no retained originals after successful processing. Proposed limits: four photos per post, ten per day, 25 MB per account including derivatives; measure actual storage and adjust with owner approval.
- Protect restricted images from direct URL access and cache leaks. Verify every upload path, including avatars and cover photos.
- Email verification, anti-spam and rate limiting, moderation/reporting, account deletion, Latvian privacy notice and terms.
- Registration remains disabled until functionality, security and privacy are tested.

## First milestone
1. Inspect WordPress installation and hosting limits.
2. Compare free PeepSo and BuddyPress, including actual licensing, translations, upload behavior and privacy controls.
3. Recommend a minimal stack and document gaps, test plan and rollback. Obtain approval before installing.
4. Implement and test in a restricted environment; then prepare launch.

## Collaboration
Owner approves product, design and security decisions. Work directly with WordPress through authorized tools when available; Codex is optional. GitHub is the versioned backup of custom source code, design assets that are safe to store, and project documentation. After meaningful tested changes, commit the corresponding source and record the deployment version, tests and rollback instructions. Never store credentials, live database exports or user uploads in GitHub. Keep production database and media backups separately in protected storage. GitHub is not an automatic deployment trigger.
