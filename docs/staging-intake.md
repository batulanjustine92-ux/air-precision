# Air legacy intake and staging verification — December 22, 2026

## Evidence verified
- The private Air GitHub repository contains the approved static Precision baseline. The production Suave project is separate and untouched.
- The owner confirmed the Air staging preview opens over HTTPS without a certificate warning.
- On the actual staging host, the PHP smoke test reported PHP 8.2, PDO MySQL and PDO SQLite available, and an in-memory SQLite roundtrip.
- A second owner-run PHP test confirmed a private-directory SQLite file was created, a synthetic transaction committed, the file reopened and the row verified, and the temporary database removed. This does not establish legacy application compatibility or production readiness.
- The five database slots on the existing host were already occupied; none were changed.

## Source intake
| Archive/file | Result |
|---|---|
| Original router, installation notes and Composer manifest | Previously reviewed, not deployed |
| Controller ZIP | 95 files; CRC check passed |
| Classes ZIP | 3 files; CRC check passed |
| Helper ZIP | 4 files; CRC check passed |
| init.php | PHP bootstrap received; references config, PDO, Twig and sessions |
| Theme ZIP | 32 Twig templates; CRC check passed; 15 templates contain CSRF markers, 26 contain include/extends directives |

Archive validation found no absolute or parent-traversal paths. CRC validation is not an authenticity or safety audit. The original scripts remain separate from the new repository. Do not execute or commit unknown legacy scripts, embedded secrets, customer information, external integration code or raw database dumps.

## Review findings and next gates
- The legacy script was built for an older PHP runtime. Composer and PHP 8.2 compatibility, licensing, session security, CSRF, output escaping and authorization must be reviewed before any reuse.
- Controllers contain direct request reads and outbound HTTP operations; these are review flags, not proof of vulnerabilities. No external calls were run.
- Some controllers use MySQL-specific date/random functions. The SQLite smoke test is not evidence that legacy SQL can run unchanged.
- Build and test a clean, isolated backend for legitimate creative and marketing workflows using synthetic test records. Account, support tickets, help content and internal analytics are the first candidates. Exclude real payment processing, third-party account credentials, automated engagement delivery and provider integrations.
- Use the original Twig layout only as a migration reference until code ownership, licensing and security are established. The approved Air UI stays the visual baseline.
- A schema-only export (no INSERT statements, records, credentials, or customer data) is needed for a precise assessment of whether any existing database structure can be reused. Never consume another database slot or modify the live system during testing.
- Keep GPT Sites as a simulated public demo, and put authenticated PHP test data behind isolated staging access. Production migration is a separate final approval gate.

No legacy application code was executed and no production changes were made during this intake.
