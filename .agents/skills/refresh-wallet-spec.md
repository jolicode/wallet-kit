---
name: refresh-wallet-spec
description: Reconcile PHP wallet models with upstream spec changes. Detect → diff → decide → patch → baseline → verify.
disable-model-invocation: true
---

Do not skip or reorder. Order prevents silently re-baselining a real regression.

## 1. Detect

```bash
castor spec:check:google
castor spec:diff:google --properties
castor spec:check:apple
castor spec:check:samsung
```

All pass → stop. Exit `2` = upstream fetch/parse failure (page moved, layout changed): fix the script, don't re-baseline.

Apple/Samsung `check` compares the **live upstream spec** to the model `@phpstan-type` shapes and to the upstream snapshot in `tools/spec/*-keyset.json`. "Missing in model" and "Added/Removed upstream since snapshot" are actionable; deprecated keys, "Extra in model" and stale allowlist entries are info.

## 2. Diff (failing providers only)

```bash
castor spec:diff:google --properties
php tools/spec/apple-pass-keyset.php upstream     # live Apple keys (model: `... model`)
php tools/spec/samsung-wallet-keyset.php upstream # live Samsung keys
```

Large diff → dispatch `spec-drift-investigator`.

## 3. Decide per field

| Situation | Action |
|---|---|
| Upstream added, we want it | Patch DTO + Builder + fixture → re-baseline |
| Upstream added, we deliberately skip it | Add `key => reason` to `tools/spec/allowlist/<provider>.php` → re-baseline |
| Upstream removed/renamed, we use it | Patch models + callers → re-baseline |
| Upstream enum/type change | Patch models → re-baseline |
| Snapshot stale, models correct | Re-baseline only |
| Drift looks unintentional | Stop. Escalate. Do NOT re-baseline. |

**Never** re-baseline before patching — it hides the drift.

## 4. Patch

Edit `src/Pass/<Provider>/**`, `src/Builder/<Provider>/**`, `tests/Builder/<Provider>/**`, and `tools/spec/allowlist/*.php` for deliberate skips. `tools/spec/*.json` are hook-blocked by design.

## 5. Re-baseline

Only after step 4, only for intentional drift:

```bash
castor spec:baseline:{google|apple|samsung}
```

## 6. Verify

```bash
vendor/bin/phpunit
castor qa:phpstan
castor qa:cs:check
castor spec:check:{google,apple,samsung}
castor spec:diff:google --properties
```

All green → commit model changes, fixtures, and refreshed baseline **together** so provenance shows in `git log`.
