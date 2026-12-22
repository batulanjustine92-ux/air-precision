<?php
// Copy OUTSIDE document root, set server-side AIR_CONFIG absolute path or use ../air-private/config.php.
// Candidate starts disabled. Staging and production require separate files/DBs.
return [
 'mode' => 'disabled', // sandbox | production; production is blocked until separately approved/configured
 'origin' => 'https://air-staging.suavetaps.xyz',
 'db' => __DIR__.'/air.sqlite',
 'mail_enabled' => false,
 'mail_from' => '',
 'manual_payment_enabled' => false,
 'payment_instructions' => '', // only approved merchant account instructions
 'policy_url' => '',
 'privacy_url' => '',
 'owner_approved' => false,
];
