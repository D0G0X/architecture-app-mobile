<?php

return [
    'mfa_encryption_key' => env('MFA_ENCRYPTION_KEY'),
    'mobile_idle_minutes' => max(1, (int) env('MOBILE_SESSION_IDLE_MINUTES', 24 * 60)),
    'token_ttl_minutes' => (int) env('TOKEN_TTL_MINUTES', 15),
];
