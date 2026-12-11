<?php

declare(strict_types=1);

/*
 * Keys the PHP models declare although the Google Wallet discovery schema does
 * not have them ("Extra in PHP"). schema => [property => reason]. Read by
 * tools/spec/google-wallet-diff.php --properties; any other extra key fails it.
 *
 * Keep this empty unless the API accepts a key its discovery document omits.
 */

return [];
