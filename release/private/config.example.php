<?php
// Copy OUTSIDE document root, set server-side AIR_CONFIG absolute path or use ../air-private/config.php.
// Candidate starts disabled. Staging and production require separate files/DBs.
return [
 'mode' => 'disabled', // sandbox | production; production is blocked until separately approved/configured
 // V13.1 owner CLI read-only diagnostic; web provider adapter remains hard-disabled.
 'smm_readonly_enabled' => false,
 'smm_provider_endpoint' => 'https://my.smmworld.org/api/v2',
 'smm_provider_api_key' => '', // set only in private host config after review
 'origin' => 'https://air-staging.suavetaps.xyz',
 'db' => __DIR__.'/air.sqlite',
 'mail_enabled' => false,
 'mail_from' => '',
 'manual_payment_enabled' => false,
 'payment_instructions' => '', // only approved merchant account instructions
 'policy_url' => '',
 'privacy_url' => '',
 'owner_approved' => false,
 // Recommended: private CLI ari-groq-config.php creates a separate 0600 sidecar.
 // An installed sidecar takes precedence over this legacy configuration.
 'ari_groq' => [
   'enabled' => false, // only after approval of Groq data terms and private host setup
   'allow_sandbox' => false, // explicit opt-in only on the exact protected air-staging.suavetaps.xyz origin
   'api_key' => getenv('AIR_GROQ_API_KEY') ?: '', // host secret only; never public JS or browser storage
 ],
 'creatomate' => [
   'enabled' => false, // specific genuine image rendering, production only
   'api_key' => getenv('AIR_CREATOMATE_API_KEY') ?: '',
   'template_id' => '', // approved image template UUID
   'text_element' => 'Title', // approved text element, no external URLs
   'service_id' => 0, // manually created Design service to attach this renderer to
   'daily_limit' => 2,
 ],
];
