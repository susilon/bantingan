# Bantingan
Bantingan Framework Composer Repository

## Scaffold a Bantingan Project with an AI Assistant

Copy the prompt below into your AI coding assistant from the root of the project you want to create. Replace the bracketed values with your project details, or leave them as-is to use the defaults.

```text
Set up a minimal PHP web application using the Bantingan MVC Framework in the current project directory.

Project details:
- Project name: [my-bantingan-app]
- Purpose: [briefly describe the application]
- PHP version: 8.2 or newer

Before making changes, inspect the current directory and existing Composer files. Work only in this project. Preserve existing files and settings that are unrelated to this setup; do not overwrite existing work without checking whether it needs to be merged.

Create a working starter application with this structure:

  composer.json
  config/
    config.yml
    application.yml
    routes.yml
  Controllers/
    HomeController.php
  Views/
    Home/
      index.html
  public/
    index.php
  .gitignore

Requirements:

1. Add `susilon/bantingan` as a Composer dependency. If `composer.json` already exists, update it without removing unrelated dependencies, scripts, or configuration. Use Composer to resolve the current compatible release; do not copy framework version constraints or setup instructions from older Bantingan projects.
2. Before implementing the app, read the installed framework's `composer.json` and relevant source files in `vendor/susilon/bantingan/src/`, especially `Settings.php`, `Bantingan.php`, `AppRouter.php`, `Controller.php`, and `PageGenerator.php`. The public source is also available at https://github.com/susilon/bantingan/tree/main/src. Follow the version Composer installed; do not assume that older examples or agent instructions for Bantingan v3 apply.
3. Follow these Bantingan conventions:
   - Configure `Controllers` and `Views` in `APPLICATION_SETTINGS`. The controller directory defaults to `Controllers`; the views directory defaults to `Views`.
   - A controller named `HomeController` belongs in `Controllers/HomeController.php`, uses the `Controllers` namespace, extends `Bantingan\Controller`, and exposes a public `index()` action.
   - The `/` URL uses the configured default controller and its `index()` action. URLs can also dispatch as `/{controller}/{action}/{parameters}`. Route definitions belong in `ROUTE_SETTINGS` and map URL paths to controller/action names.
   - `$this->view()` renders the action's default template, which for `HomeController::index()` is `Views/Home/index.html`. Set data for the template on `$this->viewBag`; views use Smarty syntax and `.html` files.
   - `Settings::LoadFromPath()` registers the configured application controller autoloader. Set the controller directory correctly and avoid adding a duplicate Composer namespace mapping unless the existing project needs one.
4. Use Bantingan v4's configuration loader and bootstrap:
   - `config/config.yml` must load `APPLICATION_SETTINGS` from `application.yml` and `ROUTE_SETTINGS` from `routes.yml`.
   - Set the application controller directory, views directory, and default controller in `application.yml`.
   - Add a route for the home page in `routes.yml`.
   - In `public/index.php`, require Composer's `vendor/autoload.php`, load `config/config.yml` using `Bantingan\\Settings::LoadFromPath()` with the project root as the base path, then start the app with `new Bantingan\\Bantingan()`.
5. Implement `Controllers\\HomeController` extending `Bantingan\\Controller`. Its `index()` action should put any values needed by the template on `$this->viewBag` and call `$this->view()` without an explicit template path.
6. Create a small `Views/Home/index.html` page that displays the project name and purpose. Use valid Smarty-compatible template syntax and escape displayed dynamic values appropriately.
7. Add only essential ignores to `.gitignore`, including `/vendor/`. Do not add real credentials, secrets, database configuration, or extra application features.
8. Keep the starter minimal and consistent with the installed Bantingan version. Do not copy the WMS-specific folders, dependencies, or conventions from `reff_agents.md`.

After creating the files:
- Run `composer validate` and PHP syntax checks on the PHP files you created or changed, if Composer and PHP are available.
- Fix any errors caused by your changes. If a command cannot be run, state which command and why.
- Summarize the created or changed files and explain how to serve the app with `public/` as the document root.
```
