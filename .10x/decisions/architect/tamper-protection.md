# architect: tamper-protection
Components: CMO_Integrity (new, file checks + optional GitHub fetch through CMO_Http), CMO_Record_Signer logic inside CMO_Media_Offload (sign/verify), UI in Health & Repair. Failure modes: no manifest → unavailable; GitHub unreachable → bundled-only result with note; salt change → mass tampered → Trust action. See ADR-001, ADR-002.
