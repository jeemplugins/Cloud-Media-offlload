---
type: judge-report
version: 1
parent: draft-1.md
---

# Judge Consolidated Report: draft 1

## Auto-propagate (user edits)
None. The user chose "No edits: go to review".

## Brackets to resolve
None.

## Detection findings

### Must-fix (accuracy and consistency; applied in any route)
1. **Accuracy, "How Loom keeps your images working"**: "If there is no local copy, Loom first copies the file back from the cloud" reads as instant. The copy-back happens during the next check. Fix: "During its next check, Loom copies the file back from the cloud first."
2. **Consistency, spelling**: "organisation" and "authorised" are British, while the WordPress and Google screens use US spelling ("Authorized redirect URIs"). Fix: "organization", "authorized".

### Review-and-decide
3. **AI voice (pass 1)**: the closing line "Loom's promise is simple: ... never notice anything except faster pages" is a slogan, and it overclaims, because consumer drives are slower. Proposal: replace it with "If something is unclear, write to us. We read every message."
4. **Long sentences (pass 3)**: three sentences run over 30 words (the opening product sentence, the retry sentence, the copy-check-switch sentence). Proposal: split each into two.
5. **SEO headings (pass 5)**: map cluster keywords into two H2s. "Move your existing media to the cloud" becomes "Offload your existing media library". "How Loom keeps your images working" becomes "How Loom prevents and fixes broken images".
6. **SEO meta (pass 5)**: add the title tag, meta description and slug from the blueprint as an HTML comment at the top, for whoever publishes the page.

### Passes with no action needed
- **Strunk & White (pass 2)**: about 20 passive constructions, mostly "is checked/is served". These are acceptable in instructions where the actor is obvious. No needless-word clusters, no em dashes, no sentences starting with "And" or "But".
- **Consistency (pass 4)**: UI names match the plugin exactly (Loom Cloud menu, Health & Repair, Test Connection, Check and repair now, Start offloading, Copy files back, Local - retry pending, Needs repair, Public file URL, Destination folder). Number formats are consistent.

## Metrics
| Metric | Value | Target for a guide |
|---|---|---|
| Flesch-Kincaid grade | 6.3 | 6-9 |
| Flesch reading ease | 71 | 60+ |
| Average sentence length | 11.8 words | 10-18 |
| Sentences over 30 words | 3 | 0-2 |
| Word count (body) | ~3,850 | 3,800-4,800 |

## SEO validation
- [x] Primary keyword "WordPress media offload plugin" in the first 100 words
- [x] H1 contains "offloading WordPress media"
- [ ] Secondary keywords in H2s (finding 5)
- [x] Heading hierarchy H1 > H2 > H3, no skipped levels
- [x] Snippet targets: requirements table, storage comparison table, numbered steps, troubleshooting table, FAQ H3 questions
- [ ] Meta elements present in the deliverable (finding 6)
- [x] No keyword stuffing
