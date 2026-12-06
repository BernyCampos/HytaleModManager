# Changelog

## 0.1.0 — 2026-12-06

Promote the rc.25 package to the stable release channel with the same Pelican rc.4 compatibility and Pelican Hub update URL.

## 0.1.0-rc.25 — 2026-12-06

Set the canonical Pelican Hub update URL in the manifest for marketplace submission.

## 0.1.0-rc.24 — 2026-12-06

Credit BernyC as the plugin author and configure a GitHub update feed for Pelican 1.0.0-rc.4.

## 0.1.0-rc.23 — 2026-12-06

Prepare the public GitHub release and Pelican Hub submission. Add English guides, real panel screenshots, and a repository link. Remove source comments without changing plugin behavior. Automatic updates will remain unset until Pelican serves a verified endpoint for the listing.

## 0.1.0-rc.22 — 2026-12-06

Remove the installation seeder and boot hook that wrote Laravel's queue restart marker and invalidated compiled views. The administrator requests the worker reload after deployment. Keep local temporary archive operations in the panel's existing filesystem libraries. Package an explicit list of installable files and exclude development tests and tools.

## 0.1.0-rc.21 — 2026-12-06

Publish the graceful worker reload signal even if plugin view invalidation fails. Check the configured queue driver before accepting work. Record failures before claim, retain recovery state after interruption and prevent a dispatch error from unlocking an operation already claimed by a worker. Extend wait retries beyond the slot lease. Add read-only queue diagnostics and an atomic cancellation command for operations that never started. History explains stalled queue progress.

## 0.1.0-rc.20 — 2026-12-04

Target Pelican 1.0.0-rc.4 strictly with plugin API 1. Use its nullable Wings details API to reject an unreachable node explicitly. Preserve category `plugin` and the native theme selector; use inherited semantic color fallbacks instead of a fixed accent. Add native compatibility/theme tests and an independent read-only preflight for version mismatch, the previous missing development fixture/provider incident and third-party dependency reconciliation. Include Spanish staging, backup, installation and retirement instructions. No core patches, panel upgrades, runtime Composer packages or automatic installer scripts are included.

## 0.1.0-rc.19 — 2026-11-03

Accept safe punctuation in archive filenames and their server paths: parentheses, square brackets, plus signs and commas. This fixes rejection of the published `Extended Backpacks (v.4.3.1).jar` before file selection, even though its declared 0.7 family matches installed 0.7.5. Preserve original filenames throughout installation and management. Continue rejecting traversal, absolute paths, control characters, backslashes and shell metacharacters. Display a specific exclusion reason beside unavailable files in View details instead of only a generic compatibility label.

## 0.1.0-rc.18 — 2026-11-03

Render Clear history as an explicit button beside the Installation history heading, wired to the native confirmation action. Keep it visible but disabled with a permission hint for read-only users. Add real Livewire page-render tests that inspect the button, mount the confirmation and verify that records are deleted only after confirmation.

## 0.1.0-rc.17 — 2026-11-03

Add translucent background blur to mod cards, panels and tables with a non-blur fallback. Redesign confirmations with action-specific titles/descriptions, file rows, server-state information and concise stop consent; remove the redundant action heading and hide stop consent for offline servers. Use Uninstall consistently for removal and distinguish queued operation notifications. Remove periodic Livewire polling to prevent page flicker. Refresh data only after user actions or via the new Refresh button; background job progress and external file changes are checked on demand. All interface text remains English.

## 0.1.0-rc.16 — 2026-11-03

Add a Clear history button with native Filament confirmation to Installation history. Authorized managers can permanently remove completed/failed records for the current server. Preserve active, unfinished and recovery-required records, other servers' history, installed archives and backup files. Reset history pagination after clearing and show the number of removed entries. No queue job or host command is required for cleanup.

## 0.1.0-rc.15 — 2026-11-03

Integrate normal updates with Pelican's native seeder: clear only this plugin's compiled views and publish Laravel's graceful worker-restart signal once per version/view fingerprint. Add boot-time synchronization for replaced ZIP files. Send new archive/update-check jobs to the panel's configured default queue instead of requiring a dedicated Hytale queue. Raise runtime visibility to at least 4200 seconds on the active database/Redis/Beanstalk connection, preserving higher settings and avoiding .env/systemd changes. This prevents older workers from rejecting newly added actions such as Forget after an upgrade. A functioning supervised panel worker remains a prerequisite; native Composer reconciliation and host service failures are not modified by this release.

## 0.1.0-rc.14 — 2026-11-03

Count only confirmed-present archives as installed. Recheck file presence on every visible page refresh, including the Discover tab; the existing 15-second Livewire polling updates manually deleted files without a database purge. Move absent archives to a separate Missing files section with Restore and Forget actions. Forget is a record-only queued action, retains dependency/permission/offline checks and refuses to proceed if the archive exists when the operation runs. An unreachable directory remains Unable to check instead of being classified as missing. No installation records are removed automatically.

## 0.1.0-rc.13 — 2026-11-03

Recover tracked installations after manual archive deletion. Reinstall/update can restore an absent archive without attempting to back it up, and Remove can clear a record when its archive is already absent. Existing modified files still fail verification and are preserved. Installed/Updates lists check directory listings once per directory and show File missing with recovery instructions, or File not checked when the node cannot be queried. No records are deleted automatically. Includes the simplified rc.12 confirmation dialog.

## 0.1.0-rc.12 — 2026-11-03

Simplify the confirmation dialog: show the requested action, mod names and filenames, a short optional server-stop checkbox, and an action-specific confirmation button. Move project IDs, version-matching explanations, hash/security notes and backup paths into a collapsed Technical details section. Keep the complete approved mod/dependency list visible and retain all server-state, consent and backend validation requirements.

## 0.1.0-rc.11 — 2026-11-03

Preserve the original validated CurseForge filename for new installations, updates and reinstalls, instead of generating `cf-project-file.jar`. Keep IDs in internal staging paths and database records. Existing installations remain manageable through their recorded paths; updating or reinstalling a legacy installation replaces its generated name with the original published filename. Disable/enable preserve that filename. Existing destination files are never overwritten silently.

## 0.1.0-rc.10 — 2026-11-03

Follow up to three authorized-download redirects manually. Each destination must pass the same HTTPS Forge CDN host and public IPv4 checks, with a fresh pinned address, verified TLS and automatic redirects disabled. Resolve relative Location headers, enforce a shared 90-second deadline, and remove temporary files on failure. Do not send API credentials to CDN hosts. Add real cURL-handle regression cases for relative/cross-host redirects, forbidden hosts, HTTP downgrade, private destinations, loops and missing Location headers. Live installation remains unverified.

## 0.1.0-rc.9 — 2026-11-03

Fix authorized CDN downloads failing before connection on Guzzle 8. Replace the conflicting raw `CURLOPT_IPRESOLVE` setting with Guzzle's `force_ip_resolve` option. Keep public-address validation, DNS pinning through `CURLOPT_RESOLVE`, TLS verification, redirect blocking and download limits. Add a regression test that constructs a real Guzzle cURL handle without executing a network request; the previous options reproduce `download_internal_error` and the corrected options pass.

## 0.1.0-rc.8 — 2026-11-03

Audit native install/uninstall Composer reconciliation after the production outage. Add `hmm:retire`, which disables this plugin without invoking native uninstall or Composer. Add build guards against runtime Composer packages and process execution. Document the unresolved panel-wide reconciliation risk instead of claiming the native lifecycle has been fixed by a plugin patch.

## 0.1.0-rc.7 — 2026-11-03

Separate API HTTP/connection errors, download DNS/connect/TLS/timeout errors and internal download-client failures. Add sanitized operation diagnostics without URLs, tokens or exception messages. Add `hmm:inspect-download` to verify an authorized archive in temporary panel storage without touching server files.

## 0.1.0-rc.6 — 2026-11-03

Fix file selection when CurseForge declares a major.minor game family (for example 0.7) and the installed stable server reports a patch version (for example 0.7.5). Fetch bounded unfiltered file pages before local eligibility checks instead of excluding family-tagged files with an exact API filter. Record and display exact/family match evidence. Prereleases, other families and generic Early Access tags are not broadened by this rule. Release-channel, download, hash, archive and dependency checks remain enforced.

## 0.1.0-rc.5 — 2026-10-30

Recognize the official Pelican Hytale egg by UUID and container image. Default its working directory to Server and read the container-maintained Server/.version through Wings. This profile no longer requires creating an egg version variable. Custom egg overrides remain available. CurseForge version labels still require an exact match; no compatibility aliases are invented.

## 0.1.0-rc.4 — 2026-10-30

Distinguish an ineligible main project from an unresolved dependency, with project and game-version context in the UI. Add read-only `hmm:inspect-mod` diagnostics for actual published version tags and file-policy rejection reasons. Compatibility checks remain enforced.

## 0.1.0-rc.3 — 2026-10-30

English-only release preparation. Removed the Spanish interface catalog, fixed the plugin language to English, and added detailed administrator and troubleshooting guides covering egg variables, existing server values, working directories, cache ownership and publication evidence.

## 0.1.0-rc.2 — 2026-10-30

Correct the strict panel target for Pelican 1.0.0-rc.2. Reviewed native loader compatibility checks, settings contract and daemon repositories against the official rc.2 source. The rc.1 package is not compatible with rc.2 under its original manifest constraint.

## 0.1.0-rc.1 — 2026-10-30

Initial native Pelican integration candidate: CurseForge catalog, explicit compatibility and dependency plans, queued archive management, staged verification, recovery journal, admin settings and English/Spanish UI. Live infrastructure certification and Marketplace publication remain pending.
