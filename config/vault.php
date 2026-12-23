<?php

return [
    // Minutes of inactivity before the vault locks itself again.
    'idle_minutes' => (int) env('VAULT_IDLE_MINUTES', 15),
    // Argon2id cost for turning a PIN into a key. Stored with each key, so raising it later doesn't break old ones.
    'ops' => (int) env('VAULT_KDF_OPS', SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE),
    'mem' => (int) env('VAULT_KDF_MEM', SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE),
];
