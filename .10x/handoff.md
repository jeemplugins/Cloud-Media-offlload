# Handoff
From: SDE → QA + Security. Built per ADR-001/002 (see decisions/sde/tamper-protection.md).
Verify: integration suite (tamper sections), real release build via tools/build-release.php installed into WordPress, Plugin Check on the build, admin screens rendered (Security section, notice, badge), threat review of signing + marker + GitHub fetch.
