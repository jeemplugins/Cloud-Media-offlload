# ADR-002: HMAC-signed media records
**Status:** Accepted  **Date:** 2026-12-18  **Feature:** tamper-protection  **Author:** 10x-Team (Architect + Staff Engineer)

## Context
`_cmo_offload` post meta decides which URL every image is served from and which cloud objects are deleted. Anyone who can write to the database (SQL injection elsewhere, a stolen DB credential, a malicious plugin) could point images at a hostile host or make the plugin delete arbitrary cloud objects.

## Decision
Sign each record with HMAC-SHA256 keyed from wp-config secrets (CMO_ENCRYPTION_KEY or AUTH salts), not from anything in the database. Refuse unsigned-after-upgrade or invalid records for serving, repair and deletion; fall back to the local file.

## Alternatives Considered
| Alternative | Pros | Cons | Why Not |
|---|---|---|---|
| Key stored in an option | Survives salt rotation | Attacker with DB access reads it and forges | Defeats the purpose |
| Allow-list of storage hosts only | Simple | Doesn't stop swapping IDs to delete other objects; hosts vary per user | Partial |
| Do nothing (protected meta) | No work | Protected meta only stops low-privilege users, not DB-level attackers | Threat in scope |

## Consequences
+ DB-only attackers cannot redirect media or trigger cloud deletes.
− Rotating wp-config salts invalidates signatures (same as encrypted secrets today). Mitigated by an admin "Trust current records" action.
Unsigned (pre-1.3) records are accepted only until the one-time signing pass finishes; completion is recorded as a file in wp-content (path from the WP_CONTENT_DIR constant), not in the database or anywhere whose location is a database option such as `upload_path`, so a database-only attacker cannot strip a signature and have it accepted. Residual: if that file is lost, the next pass re-signs stripped records (requires file access as well).
Risks: with local copies deleted, a salt change makes images fall back to missing local files until the admin re-signs; documented in the guide.
