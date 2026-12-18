# Handoff
From: Architect/EM → SDE. Implement tasks T1–T8 in `.10x/status.md` per ADR-001 and ADR-002 and `.10x/specs/2026-12-18-tamper-protection-design.md`.
Key constraints: alert-only (never auto-disable); remote check opt-in (WordPress.org guideline); HMAC key from wp-config salts (not DB); records failing verification are never trusted for serving or deleting.
