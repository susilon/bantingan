<?php
declare(strict_types=1);
namespace Bantingan;
/*		
    This is the application page generator

    Bantingan Framework v4
    Copyright (C) 2023 by Susilo Nurcahyo
    susilonurcahyo@gmail.com

    Some library are copyright to their respective owners.

    We use awesome Smarty Template Engine, many thank's to all Smarty Team
    https://www.smarty.net/

	Bantingan Framework is free, open source, and GPL friendly. You can use it for commercial projects, open source projects, or really almost whatever you want.	

	This application is provided to you “as is” without warranty of any kind, either express or implied, including, but not limited to, the implied warranties of merchantability, fitness for a particular purpose or non-infringement.
*/

class PageGenerator
{
    public \StdClass $viewBag;
    public string $viewHtml = '';
    /** @var object|null Smarty engine (v5 `Smarty\Smarty` or legacy v4 `Smarty`) */
    public ?object $smarty = null;
    public string $contents = '';
    public string $baseUrl = '';
    public string $baseController = '';
    public string $namespace = '';

    /** Shared Smarty engine for the whole request (avoids re-init per render). */
    private static ?object $sharedSmarty = null;

    public function __construct()
    {
        $this->viewBag = new \StdClass();
    }

    /**
     * Reuses one Smarty instance per request (static shared instance) and
     * supports both Smarty 5 (`Smarty\Smarty`) and legacy Smarty 4 (`Smarty`).
     */
    public function getSmarty(): object
    {
        if (self::$sharedSmarty !== null) {
            return self::$sharedSmarty;
        }

        if (class_exists(\Smarty\Smarty::class)) {
            self::$sharedSmarty = new \Smarty\Smarty();
        } elseif (class_exists(\Smarty::class)) {
            self::$sharedSmarty = new \Smarty();
        } else {
            throw new \RuntimeException('Smarty engine not found. Run: composer require smarty/smarty:^5.0');
        }

        // Auto-escape all template output by default (XSS defense).
        // Templates needing raw HTML can still use |nofilter.
        if (property_exists(self::$sharedSmarty, 'escape_html')) {
            self::$sharedSmarty->escape_html = true;
        }

        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        // Caching is opt-in via config so production can enable it;
        // default 0 preserves the previous behaviour.
        self::$sharedSmarty->caching = $appSettings['Smarty_Caching'] ?? 0;

        return self::$sharedSmarty;
    }

    /**
     * @throws \Exception HTTP 404 when the view does not exist or escapes the views directory.
     */
    public function create(?string $viewPathArg): string
    {
        if (!$viewPathArg) {
            // then sets the view according to the caller function, not the url controller path
            $this->viewHtml = (string) BANTINGAN_ACTION_NAME . '.html';
            //Determine the full path to the view file
            $current_view_path = ucfirst((string) BANTINGAN_CONTROLLER_NAME) . '/';
            $viewPathArg = $current_view_path . $this->viewHtml;
        }

        if (str_contains($viewPathArg, "\0")) {
            throw new \Exception('Page not available', 404);
        }

        $namespacepath = '';
        if ($this->namespace != '') {
            if (preg_match('/^[A-Za-z0-9_]+$/', $this->namespace) !== 1) {
                throw new \Exception('Page not available', 404);
            }
            $namespacepath = $this->namespace . '/';
        }

        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        $viewsDir = isset($appSettings['Views']) && is_string($appSettings['Views']) && $appSettings['Views'] !== ''
            ? $appSettings['Views']
            : 'Views';

        $viewPath = APPLICATION_BASEPATH . '/' . $viewsDir . "/$namespacepath$viewPathArg";

        // Resolve symlinks and verify the view stays inside the views
        // directory so `..` segments cannot escape it.
        $viewsBase = realpath(APPLICATION_BASEPATH . '/' . $viewsDir);
        $realView = realpath($viewPath);
        if ($viewsBase === false || $realView === false
            || ($realView !== $viewsBase && !str_starts_with($realView, $viewsBase . DIRECTORY_SEPARATOR))) {
            throw new \Exception('Page not available', 404);
        }

        //If the file exists, call the smarty engine
        $this->smarty = $this->getSmarty();
        // Caching is opt-in via config so production can enable it;
        // default 0 preserves the previous behaviour.
        $this->smarty->caching = $appSettings['Smarty_Caching'] ?? 0;

        // predefined variable, overrideable from controller
        $this->smarty->assign('Shared', $appSettings['SharedViewFolder'] ?? 'Shared');
        $baseUrl = !empty($appSettings['BaseUrl']) && is_string($appSettings['BaseUrl'])
            ? '/' . trim($appSettings['BaseUrl'], '/')
            : '';
        $this->smarty->assign('baseUrl', '//' . $this->trustedHost() . $baseUrl);
        $this->smarty->assign('siteTitle', $appSettings['SiteTitle'] ?? '');
        $this->smarty->assign('pageTitle', ucfirst((string) BANTINGAN_ACTION_NAME));

        // set variable bag from controller
        foreach ($this->viewBag as $key => $value) {
            if (is_string($key) && $key !== '') {
                $this->smarty->assign($key, $value);
            }
        }

        // render the page
        $this->contents = (string) $this->smarty->fetch($realView);
        return $this->contents;
    }

    public function render(?string $viewPathArg): void
    {
        echo $this->create($viewPathArg);
    }

    private function trustedHost(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
        $host = strtolower((string) preg_replace('/:\d+$/', '', $host));
        if (preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
            return 'localhost';
        }
        $host = substr($host, 0, 253);

        // Mirror Controller::trustedHost — honour TrustedHosts allowlist.
        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        if (isset($appSettings['TrustedHosts']) && is_array($appSettings['TrustedHosts'])) {
            $allowed = $appSettings['TrustedHosts'];
            if (in_array($host, $allowed, true)) {
                return $host;
            }
            if (count($allowed) > 0 && is_string($allowed[0]) && $allowed[0] !== '') {
                return $allowed[0];
            }
        }
        return $host;
    }
}
