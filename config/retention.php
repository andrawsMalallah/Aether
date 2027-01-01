<?php

// How many days the weekly cleanup (cleanup:run) keeps things. Sessions, reset links and data exports
// are not here: they go once they have expired. The privacy policy states these numbers too.
return [
    'audit_days' => 365,
    // Counted from the day a sign-in code or token expired.
    'credential_days' => 30,
    'failed_job_days' => 30,
    // Counted from registration. The address can be used again afterwards.
    'unverified_account_days' => 90,
];
