# Bantingan

Bantingan is a private PHP MVC framework (v3) distributed as the Composer package
`susilon/bantingan`. It ships Symfony routing, Smarty views, RedBeanPHP ORM, YAML
configuration, and PDF/Excel/CSV export helpers.

- Source: https://github.com/susilon/bantingan
- Full scaffolding guide for AI agents: [docs/INITIATE_BANTINGAN.md](docs/INITIATE_BANTINGAN.md)

## Scaffold a project with an AI assistant

Read [docs/INITIATE_BANTINGAN.md](docs/INITIATE_BANTINGAN.md) first — it covers
project-brief confirmation, starter layout, Caddy/Docker/`.env.example` files,
`.gitignore`, and validation. The prompt below only covers what is unique to
bootstrapping a Bantingan app; do not duplicate the guide's deployment and
validation sections.

Copy the prompt into your AI coding assistant from the root of the project you
want to create. Replace the bracketed values with your project details, or leave
them as-is to use the defaults.

```text
Set up a minimal PHP web application using the Bantingan MVC Framework in the current project directory.

Project details:
- Composer name: [my-bantingan-app]
- Website title: [My Bantingan App]
- Purpose: [briefly describe the application]
- PHP version: [8.1 or newer, matching your deployment target]

Follow the scaffolding guide at https://github.com/susilon/bantingan/blob/main/docs/INITIATE_BANTINGAN.md for project-brief confirmation, workspace inspection, starter structure, Caddy/Docker files, .env.example, .gitignore, and validation. This prompt adds only the Bantingan-specific bootstrap requirements below. Where the two disagree, verify against the installed framework source and use that.

Before implementing:
1. Inspect the current directory and existing Composer files. Work only in this project; preserve unrelated files and do not overwrite existing work without checking whether it needs to be merged.
2. Add `susilon/bantingan` as a Composer dependency without removing unrelated dependencies or configuration. The package may not be on Packagist; if Composer cannot resolve it, add a VCS repository pointing to https://github.com/susilon/bantingan and require a valid branch or tag with a deliberate minimum-stability setting. Let the framework supply its own dependencies (symfony/routing, smarty/smarty, gabordemooij/redbean, symfony/yaml, dompdf, phpspreadsheet, phpmailer, gregwar/captcha); do not re-declare them.
3. Read the installed framework's `composer.json` and source in `vendor/susilon/bantingan/src/`, especially `Settings.php`, `Bantingan.php`, `AppRouter.php`, `Controller.php`, and `PageGenerator.php`. The public source is also at https://github.com/susilon/bantingan/tree/main/src. The framework is v3; do not apply version numbers, config layouts, or conventions from other Bantingan projects.

Configuration and bootstrap (verified against the v3 source):
- `Settings::LoadFromPath($basepath, $configfile)` loads one YAML file from the project root. Use a `load_settings:` map in that file to include additional YAML files; each included file defines a constant named after its key in uppercase (for example `application.yml` becomes `APPLICATION_SETTINGS`, `routes.yml` becomes `ROUTE_SETTINGS`).
- `APPLICATION_SETTINGS` keys the framework reads: `BaseUrl`, `Controllers`, `Models`, `Module`, `Views`, `DefaultController`, `SharedViewFolder`, `ErrorFileTemplate`, `SiteTitle`, `ShowRoutingError`, `Smarty_Bootstrap_Path`. The framework does not provide defaults for `Controllers`, `Models`, `Module`, or `Views` — set them explicitly, at least pointing at `Controllers`, `Models`, `modules`, and `Views`.
- The controller namespace is taken from the last path segment of `Controllers` (for example `Controllers` yields namespace `Controllers`). Do not add a duplicate Composer PSR-4 mapping for it unless the existing project needs one.
- `ROUTE_SETTINGS` entries map a name to `path` plus optional `controller`, `action`, `wildcard`, `parameter`, and `namespace`. The framework also registers `/{controller}/{action}/{parameters}`, `/{controller}/`, and `/`; `/` dispatches to `DefaultController::index()`.
- In `public/index.php`: require `vendor/autoload.php`, call `Bantingan\Settings::LoadFromPath()` with the project root and the config file path, then start the app with `new Bantingan\Bantingan()`.

Application code:
- `Controllers/HomeController.php` in the `Controllers` namespace, extending `Bantingan\Controller`, with a public `index()` action.
- `index()` puts values for the template on `$this->viewBag` and calls `$this->view()` with no argument. The default template is the action name plus `.html` under the configured `Views` directory, so `HomeController::index()` renders `Views/Home/index.html`.
- Views are Smarty templates in `.html` files; escape displayed dynamic values. When embedding a JavaScript object literal in a template, put a space after the opening `{` so Smarty does not parse it as a template tag.

Keep the starter minimal: home page, configuration, and `.gitignore` (at least `/vendor/`). No database, authentication, secrets, or extra application features unless the agreed project brief requires them.

When finished, run the guide's validation steps: `composer validate` and `php -l` on the files you created or changed (if a command cannot be run, state which one and why), then summarize the files created and how to serve the app with `public/` as the document root.
```
