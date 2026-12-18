# ADR-001: Plugin file integrity via release checksums
**Status:** Accepted  **Date:** 2026-12-18  **Feature:** tamper-protection  **Author:** 10x-Team (Architect + Staff Engineer)

## Context
Compromised WordPress sites usually get malicious code injected into plugin files. A plugin cannot prevent writes by someone with server access, but it can detect changes and alert. WordPress.org forbids contacting external servers without the admin's consent.

## Decision
Ship a SHA-256 manifest (`checksums.json`) in every release zip and attach the same file to the GitHub release. Check files against the bundled manifest daily and on demand; optionally (admin opt-in, off by default) compare the bundled manifest with the GitHub copy. Alert only.

## Alternatives Considered
| Alternative | Pros | Cons | Why Not |
|---|---|---|---|
| Bundled manifest only | Offline, no consent issue | A careful attacker edits the manifest too | Kept as the default layer, but the GitHub comparison adds an independent copy |
| GitHub only, always on | Strongest | Phones home without consent; WordPress.org rejects it | Guideline conflict |
| Signed manifest (Ed25519 key in plugin) | Detects naive manifest edits | Attacker can replace the public key in the same files | Adds complexity without beating an attacker who can write files |
| Auto-deactivate on mismatch | Stops running altered code | Breaks every offloaded image; attacker can trigger it | Availability harm outweighs benefit |

## Consequences
+ Detects injected/changed/missing files and extra PHP files; admins get a visible alarm.
− Development checkouts have no manifest (status "unavailable"). Releases must be built with the build script.
Risks: false alarms if hosts modify files (some security plugins append code) → the report lists exact files so admins can judge.
## Dependencies
Release process must attach `checksums.json` to each GitHub release.
