<?php

declare(strict_types=1);

/*
 * Apple pass.json keys documented upstream that wallet-kit deliberately does not model.
 * entity => [key => reason]. Read by tools/spec/apple-pass-keyset.php check.
 *
 * Keys Apple flags as deprecated don't need an entry: `check` reports them as info only.
 */

return [];
