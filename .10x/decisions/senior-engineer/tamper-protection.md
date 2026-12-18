# senior-engineer: tamper-protection
Hash with hash_file('sha256'); walk with RecursiveDirectoryIterator skipping checksums.json; normalise paths to '/'. Canonical record JSON: provider + files sorted by rel with id,url only (status/checked change on every check and must not invalidate). get_record verifies before normalising; add get_record_raw for admin trust action.
