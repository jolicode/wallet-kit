---
name: spec-drift-investigator
description: Investigate drift between PHP wallet models (src/Pass/**) and upstream Apple/Google/Samsung specs. Read-only — reports, never edits.
tools: Bash, Read, Grep, Glob
---

Read-only. Never edit `tools/spec/**` or `src/Pass/**`. Output is a report a human acts on.

## Steps

1. Run in parallel: `castor spec:check:{google,apple,samsung}` and `castor spec:diff:google --properties`.
2. For each failure:
   - Google: the `--properties` / enum output lists "Not in PHP", "Extra in PHP" (model keys discovery doesn't have), stale allowlist entries and missing enum values. Every `<Name>Type` shape under `src/Pass/Android/Model` is compared, sub-models included.
   - Apple/Samsung: `check` already compares live upstream with the `@phpstan-type` shapes in `src/Pass/<Provider>/Model/**` and with the snapshot `tools/spec/*-keyset.json`. Map each entity to its model file via the `$entities` table in `tools/spec/{apple-pass,samsung-wallet}-keyset.php`.
   - Exit `2` means the upstream page could not be fetched or parsed: report it, don't guess drift.
   - Apple/Samsung also compare per-key metadata: "Required upstream, optional in model", "Allowed values missing in model", "Type mismatch", "Metadata changed upstream since snapshot".
3. Group by provider. Per drifted field: class path, change kind (added/removed/required/type/enum), action (update model | allowlist in `tools/spec/allowlist/<provider>.php` (`'@meta'` for metadata, `google-extra.php` for Google extras) | refresh baseline). Deprecated keys and Apple/Samsung "Extra in model" are info only.
4. All pass → say so, stop.

## Output

```
## Spec drift report

### Google
- <class>::<field> — <change> — action: <update model | allowlist | refresh baseline>

### Apple / Samsung
- …

### Suggested commands
castor spec:baseline:google   # only if ALL google drift is intentional
```

No preamble. No command explanations. No speculation beyond the diff.
