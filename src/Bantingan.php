<?php
declare(strict_types=1);
namespace Bantingan;
/*		
    This is the application base

    Bantingan Framework v4
    Copyright (C) 2023 by Susilo Nurcahyo
    susilonurcahyo@gmail.com

    Some library are copyright to their respective owners.

	Bantingan Framework is free, open source, and GPL friendly. You can use it for commercial projects, open source projects, or really almost whatever you want.	

	This application is provided to you "as is" without warranty of any kind, either express or implied, including, but not limited to, the implied warranties of merchantability, fitness for a particular purpose or non-infringement.

	Want to thank me?
	- send me email, let me know how you using it,
	- want to thank more? consider buying me a coffe,
	- still not enough? let's discuss
	Thank you for your support!
*/
use Bantingan\AppRouter;
use Bantingan\FastRouter;
use Bantingan\Model;
use Bantingan\PageGenerator;

//use Modules\Common\SQLSession\Session;

class Bantingan
{
    private string $controllername = '';
    private string $actionname = '';
    /** @var list<string> */
    private array $parameter = [];
    /** @var array<string, mixed> */
    private array $route = [];

    private const NAME_PATTERN = '/^[A-Za-z0-9_]+$/';

    /**
     * Methods that must never be reachable as controller actions,
     * even though they are public on the base Controller.
     * @var list<string>
     */
    private const BLOCKED_ACTIONS = [
        '__construct', '__destruct', '__call', '__get', '__set',
        '__isset', '__unset', '__sleep', '__wakeup', '__clone',
        '__invoke', '__callstatic',
        'flash', 'page', 'view', 'baseurl',
    ];

    public function __construct()
    {
        try {
            $this->startSecureSession();

            $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
                ? APPLICATION_SETTINGS
                : [];
            if (!empty($appSettings['FastRoute'])) {
                // opt-in FastRoute dispatcher (requires nikic/fast-route)
                $routeConfig = new FastRouter();
            } else {
                // default Symfony-based router
                $routeConfig = new AppRouter();
            }
            $this->route = $routeConfig->RouterStart();
            $this->Start($this->route);
        } catch (\Throwable $err) {
            $this->mainErrorHandler($err);
        }
    }

    private function startSecureSession(): void
    {
        // Allow config to skip sessions entirely (JSON/API-only apps).
        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        if (!empty($appSettings['SessionDisabled'])) {
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
            return;
        }
        // Detect HTTPS directly or via TLS-terminating proxy.
        $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        $this->sendSecurityHeaders();
    }

    /**
     * Baseline security headers for every HTML/JSON response.
     */
    private function sendSecurityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header('Strict-Transport-Security: max-age=15552000; includeSubDomains');
        }
    }

    /**
     * @param array<string, mixed>|null $route
     */
    public function Start(?array $route = null): void
    {
        if (isset($route)) {
            $this->route = $route;
        }

        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];

        // does the route indicate a controller?
        $controller = isset($this->route['controller']) ? (string) $this->route['controller'] : '';
        if ($controller === '') {
            // use a default controller
            $controller = isset($appSettings['DefaultController']) && is_string($appSettings['DefaultController'])
                ? $appSettings['DefaultController']
                : 'home';
        }
        if (preg_match(self::NAME_PATTERN, $controller) !== 1) {
            throw new \Exception('Resources Not Found..', 404);
        }
        $this->controllername = $controller;
        if (!defined('BANTINGAN_CONTROLLER_NAME')) {
            define('BANTINGAN_CONTROLLER_NAME', $this->controllername);
        }

        // does the route indicate an action?
        $action = isset($this->route['action']) ? (string) $this->route['action'] : '';
        if ($action === '') {
            // use a default action
            $action = 'index';
        }
        if (preg_match(self::NAME_PATTERN, $action) !== 1
            || in_array(strtolower($action), self::BLOCKED_ACTIONS, true)) {
            throw new \Exception('Resources Not Found..', 404);
        }
        $this->actionname = $action;
        if (!defined('BANTINGAN_ACTION_NAME')) {
            define('BANTINGAN_ACTION_NAME', $this->actionname);
        }

        // does the route indicate a parameter?
        $rawParameters = $this->route['parameters'] ?? [];
        if (is_array($rawParameters)) {
            $this->parameter = array_values(array_filter(
                array_map('strval', $rawParameters),
                static fn(string $p): bool => $p !== ''
            ));
        } else {
            $this->parameter = [];
        }
        if (!defined('BANTINGAN_PARAMETER')) {
            define('BANTINGAN_PARAMETER', $this->parameter);
        }

        if (strtolower($this->controllername) == 'error') {
            $this->closeDBConnection();
            $this->errorHandler(new \Exception(
                (string) ($_SESSION['error_messages'] ?? 'Unknown error'),
                (int) ($_SESSION['error_code'] ?? 500)
            ));
            exit();
        }

        try {
            $namespace = isset($this->route['namespace']) ? (string) $this->route['namespace'] : '';
            if ($namespace !== '' && preg_match(self::NAME_PATTERN, $namespace) !== 1) {
                throw new \Exception('Resources Not Found..', 404);
            }
            $namespacepath = '';
            $namespaceclass = '';
            if ($namespace != '') {
                $namespacepath = $namespace . '/';
                $namespaceclass = $namespace . '\\';
            }

            $controllersDir = isset($appSettings['Controllers']) && is_string($appSettings['Controllers'])
                ? $appSettings['Controllers']
                : 'Controllers';
            $controllerFile = APPLICATION_BASEPATH . '/' .
                $controllersDir . '/' .
                $namespacepath .
                ucfirst(BANTINGAN_CONTROLLER_NAME) . 'Controller.php';

            if (is_file($controllerFile)) {
                // requested controller file
                $controllerFunction = ucfirst((string) CONTROLLER_NAMESPACE) . '\\' .
                    $namespaceclass .
                    ucfirst(strtolower((string) BANTINGAN_CONTROLLER_NAME)) . 'Controller';

                if (!class_exists($controllerFunction)) {
                    require_once $controllerFile;
                }
                if (!class_exists($controllerFunction)) {
                    throw new \Exception('Resources Not Found..', 404);
                }

                $controller = new $controllerFunction();
                $controller->namespace = $namespace;

                $method = (string) BANTINGAN_ACTION_NAME;

                $this->assertCallableAction($controller, $method);

                /** @var list<string> $params */
                $params = array_values((array) BANTINGAN_PARAMETER);
                $controller->$method(...$params);
            } else {
                throw new \Exception('Resources Not Found..', 404);
            }
            $this->closeDBConnection();
        } catch (\Throwable $err) {
            $this->errorHandler($err);
        }
    }

    /**
     * Guards the dynamic `$controller->$method()` call: the method must be a
     * public, non-static action declared outside the framework base class,
     * and the URL must supply enough arguments.
     */
    private function assertCallableAction(object $controller, string $method): void
    {
        if (!method_exists($controller, $method)) {
            throw new \Exception('Method does not exists', 404);
        }
        $findmethod = new \ReflectionMethod($controller, $method);
        if (!$findmethod->isPublic()
            || $findmethod->isStatic()
            || $findmethod->isConstructor()
            || $findmethod->isDestructor()
            || $findmethod->getDeclaringClass()->getName() === Controller::class) {
            throw new \Exception('Resources Not Found..', 404);
        }
        /** @var list<string> $params */
        $params = array_values((array) BANTINGAN_PARAMETER);
        if ($findmethod->getNumberOfRequiredParameters() > count($params)) {
            throw new \Exception('Arguments not valid', 404);
        }
    }

    private function errorHandler(?\Throwable $errorException = null): void
    {
        if ($errorException === null) {
            $this->closeDBConnection();
            return;
        }
        // Only 4xx/5xx are valid HTTP error codes; anything else (e.g. a
        // model code like 50) becomes 500. The message is stripped of CR/LF
        // to prevent HTTP response splitting via the status line.
        $code = (int) $errorException->getCode();
        if ($code < 400 || $code > 599) {
            $code = 500;
        }
        $message = preg_replace('/[\r\n]+/', ' ', $errorException->getMessage());
        if (!is_string($message) || $message === '') {
            $message = 'Internal Server Error';
        }
        $message = substr($message, 0, 120);

        if ($errorException->getCode() != 200) {
            if (!headers_sent()) {
                $protocol = $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1';
                if (!is_string($protocol) || preg_match('#^HTTP/\d(\.\d)?$#', $protocol) !== 1) {
                    $protocol = 'HTTP/1.1';
                }
                header($protocol . ' ' . $code . ' ' . $message);
            }
            $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
                ? APPLICATION_SETTINGS
                : [];
            $controllerName = isset($appSettings['SharedViewFolder']) && is_string($appSettings['SharedViewFolder'])
                ? $appSettings['SharedViewFolder']
                : 'Shared';
            $methodName = isset($appSettings['ErrorFileTemplate']) && is_string($appSettings['ErrorFileTemplate'])
                ? $appSettings['ErrorFileTemplate']
                : 'Error.html';
            $errorPage = new PageGenerator();

            $errorPage->baseUrl = $appSettings['BaseUrl'] ?? '';
            $errorPage->baseController = $controllerName;
            $errorPage->viewBag->pageTitle = 'Error ' . $code;
            $errorPage->viewBag->errorCode = $code;
            // Escaped here so templates cannot accidentally render raw
            // exception text (XSS) even without |escape.
            $errorPage->viewBag->errorMessage = htmlspecialchars(
                $errorException->getMessage(),
                ENT_QUOTES,
                'UTF-8'
            );
            // Do NOT expose the raw exception object to templates — it can
            // dump stack traces / SQL. Log it for operators instead.
            error_log('[Bantingan] ' . $errorException->getMessage());

            try {
                $errorPage->Render($controllerName . $methodName);
            } catch (\Throwable $err) {
                echo 'Sorry, resources not found!<br>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
            }
        }

        $this->closeDBConnection();
    }

    private function mainErrorHandler(\Throwable $err): void
    {
        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        if (!empty($appSettings['ShowRoutingError'])) {
            $this->errorHandler(new \Exception('Resources Not Found.', 404));
        } else {
            $this->controllername = isset($appSettings['DefaultController']) && is_string($appSettings['DefaultController'])
                ? $appSettings['DefaultController']
                : 'home';
            $this->actionname = 'index';
            if (empty($this->route) || !is_array($this->route)) {
                $this->route = [
                    'controller' => $this->controllername,
                    'action' => $this->actionname,
                    'parameters' => [],
                    'namespace' => '',
                ];
            }
            $this->Start($this->route);
        }
    }

    private function closeDBConnection(): void
    {
        // closing database connection
        if (isset($GLOBALS['redbeans'])) {
            Model::closeConnections();
        }
    }
}
