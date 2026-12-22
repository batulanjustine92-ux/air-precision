# Protected staging lab verification — December 22, 2026

Deployment revision a8b3653a05e0913f686abe0b5c7512a7ece6c46f; source revision 8c258871c802bd54a85dffe51ddb59bc3a6c8d5b.

Owner-enabled DirectAdmin directory protection for the separate air-lab directory. Their Android screenshot at 14:47 showed the existing Air Account interface, the Server-backed preferences card, and "Connected to staging database." The owner then confirmed saving USD and refreshing, creating a sample ticket, adding its sample response, closing it and refreshing with the closed timeline retained. These are owner-confirmed manual checks on the HTTPS host, not automated browser assertions.

Nine local schema, build, and unchanged frontend regression checks passed, as did JavaScript syntax validation. The automated lab browser test could not start because the local Chromium binary was unavailable. The server-side Store PHP suite had previously passed all 13 checks. A fresh-session isolation and unauthorized HTTP test are still release gates; no real personal information, production sign-in, external services or payment operations were introduced. The public root preview remains unchanged.

The original SQL was inspected statically: 49 table definitions, seed records including administrative/configuration tables. No raw SQL was imported or committed.
