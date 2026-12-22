# Original script: source intake audit
Reviewed the supplied index.php, installation.md, composer.json, header.twig and neworder.twig. Composer lock was seen in earlier intake but is not in this source snapshot.

| Item | Finding |
|---|---|
| Router | index.php loads app/init.php, dispatches authentication and AJAX, and renders Twig. |
| Dependencies | Twig 2.x, mailer, authentication and payment-related Composer packages are declared. Their runtime compatibility and security require a full dependency audit. |
| Header | Reads site, user, language, ticket counts and currency dropdown variables. |
| Order view | Exposes category/service controls named categories and services; actual controller payload and AJAX behavior still need inspection. |
| Backend | The application controllers, initialization, helpers, database schema and job code are absent from the snapshot. |
| Execution | GPT Sites is not a PHP host. The original PHP cannot be executed there unmodified. |

## Required source to complete compatibility review
Provide a private repository containing the extracted application (app/, admin/, cronjobs/, public/, css/, js/, index.php, composer.json and composer.lock, and a schema-only database export). Exclude vendor/, caches, logs, uploads/customer files, database contents and real credentials. Redact config.php or provide a config.example.php. Preserve the old ZIP separately, and confirm you have the rights to use the original source.

The source files are kept outside this staging repository pending source/license and secret review. Do not add them blindly or make them public. No legacy backend has been modified.
