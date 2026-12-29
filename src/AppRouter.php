<?php
declare(strict_types=1);
namespace Bantingan;
/*		
    This is the application routing handler

    Bantingan Framework v4
    Copyright (C) 2023 by Susilo Nurcahyo
    susilonurcahyo@gmail.com

    Some library are copyright to their respective owners.

    We are runs behind Symfony router
    https://github.com/symfony/routing

	Bantingan Framework is free, open source, and GPL friendly. You can use it for commercial projects, open source projects, or really almost whatever you want.	

	This application is provided to you “as is” without warranty of any kind, either express or implied, including, but not limited to, the implied warranties of merchantability, fitness for a particular purpose or non-infringement.
*/
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\Route;

class AppRouter
{
    /**
     * Allowed characters for {controller} / {action} placeholders.
     * Blocks directory traversal (`../`), slashes and null bytes coming
     * from the URL before they reach the dispatcher.
     */
    private const NAME_PATTERN = '[A-Za-z0-9_]+';

    /**
     * @return array{controller: string, action: string, parameters: list<string>, namespace?: string}
     */
    public function RouterStart(): array
    {
        $routes = new RouteCollection();

/*
sample route.config
  "api": {
    "path": "/api",
    "controller": "webservice"
  },
	"apiwithanyparameter": {
    "path": "/api",
    "controller": "webservice"
		"wildcard": true
  },
  "logout": {
    "path": "/logout",
    "controller": "home",
    "action": "logout"
  },
  "editgroupwildcard": { // just a name
    "path": "/register", // the path
    "controller": "usermanagement", // the controller will handle
    "action": "groupform",  // the action will handle
    "wildcard" : true // to enable standard REST parameter
  },

  "wparameter": {
    "path": "/aboutus",
    "controller": "home",
    "action": "aboutus",
    "parameter": ["en"] // to fix the parameter
  },
*/
        // Route Configuration
        $routeSettings = defined('ROUTE_SETTINGS') && is_array(ROUTE_SETTINGS) ? ROUTE_SETTINGS : [];
        if (count($routeSettings) > 0) {
            foreach ($routeSettings as $key => $routevalue) {
                if (!is_array($routevalue) || !isset($routevalue['path']) || !is_string($routevalue['path'])) {
                    continue;
                }
                $path = $routevalue['path'];
                $namespace = isset($routevalue['namespace']) && is_string($routevalue['namespace'])
                    ? $routevalue['namespace']
                    : '';

                $controller = 'home';
                if (isset($routevalue['controller'])) {
                    // path with predefined controller
                    $controller = (string) $routevalue['controller']; // set predefined controller
                } else {
                    $path .= '/{controller}'; // any controller by url
                }

                $action = 'index';
                if (isset($routevalue['action'])) {
                    // path with predefined action
                    $action = (string) $routevalue['action']; // set predefined action
                } else {
                    $path .= '/{action}'; // any action by url
                }

                $parameters = null;
                if (isset($routevalue['parameter'])) {
                    // path with predefined parameter
                    if (!isset($routevalue['action'])) {
                        throw new \InvalidArgumentException('Action parameter not set at route ' . $key);
                    }
                    $fixed = is_array($routevalue['parameter']) ? $routevalue['parameter'] : [$routevalue['parameter']];
                    $parameters = implode('/', array_map('strval', $fixed));
                } else {
                    if (isset($routevalue['wildcard']) && $routevalue['wildcard'] == true) {
                        // enable wildcard parameters
                        $path .= '/{parameters}';
                    }
                }

                $requirements = [
                    'controller' => self::NAME_PATTERN,
                    'action' => self::NAME_PATTERN,
                    'parameters' => '.*',
                ];

                $routes->add((string) $key, new Route(
                    $path, // path with any parameter
                    ['namespace' => $namespace, 'controller' => $controller, 'action' => $action, 'parameters' => $parameters],
                    $requirements // requirements
                ));

                if ($namespace != '') {
                    $routes->add($key . '_base', new Route(
                        '/' . strtolower($namespace) . '/',
                        ['namespace' => $namespace, 'controller' => $controller, 'action' => $action, 'parameters' => $parameters]
                    ));

                    $routes->add($key . '_method', new Route(
                        '/' . strtolower($namespace) . '/{controller}/',
                        ['namespace' => $namespace, 'controller' => $controller, 'action' => $action, 'parameters' => $parameters],
                        ['controller' => self::NAME_PATTERN]
                    ));
                }
            }
        }

        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        $defaultController = isset($appSettings['DefaultController']) && is_string($appSettings['DefaultController'])
            && preg_match('/^[A-Za-z0-9_]+$/', $appSettings['DefaultController']) === 1
            ? strtolower($appSettings['DefaultController'])
            : 'home';

        $routes->add('default', new Route(
            '/{controller}/{action}/{parameters}', // path
            ['controller' => $defaultController, 'action' => 'index', 'parameters' => null], // default values
            ['controller' => self::NAME_PATTERN, 'action' => self::NAME_PATTERN, 'parameters' => '.*'] // requirements
        ));

        $routes->add('method', new Route(
            '/{controller}/', // path
            ['controller' => $defaultController, 'action' => 'index', 'parameters' => null], // default values
            ['controller' => self::NAME_PATTERN] // requirements
        ));

        $routes->add('home', new Route(
            '/', // path
            ['controller' => $defaultController, 'action' => 'index', 'parameters' => null] // default values
        ));

        if (!empty($appSettings['BaseUrl']) && is_string($appSettings['BaseUrl'])) {
            $routes->addPrefix('/' . trim($appSettings['BaseUrl'], '/'));
        }

        $context = new RequestContext('');

        // Cached matcher when APPLICATION_SETTINGS['RouteCacheDir'] is set;
        // otherwise build the matcher per request (previous behaviour).
        $cacheDir = isset($appSettings['RouteCacheDir']) && is_string($appSettings['RouteCacheDir'])
            ? $appSettings['RouteCacheDir']
            : '';
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = '/';
        }

        if ($cacheDir !== '') {
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0755, true);
            }
            // Hash the route definitions so config changes auto-invalidate.
            $cacheFile = rtrim($cacheDir, '/') . '/symfony_routes_' . md5(serialize($routeSettings)) . '.php';
            if (!is_file($cacheFile)) {
                try {
                    $code = "<?php\nreturn unserialize(" . var_export(serialize($routes), true) . ");\n";
                    file_put_contents($cacheFile, $code);
                } catch (\Throwable $e) {
                    error_log('[AppRouter] Route cache write failed: ' . $e->getMessage());
                    $cacheFile = '';
                }
            }
            if ($cacheFile !== '' && is_file($cacheFile)) {
                /** @var RouteCollection $cachedRoutes */
                $cachedRoutes = require $cacheFile;
                $matcher = new UrlMatcher($cachedRoutes, $context);
            } else {
                $matcher = new UrlMatcher($routes, $context);
            }
        } else {
            $matcher = new UrlMatcher($routes, $context);
        }

        $route = $matcher->match($path);
        $rawParameters = $route['parameters'] ?? [];
        if (is_array($rawParameters)) {
            $list = array_values($rawParameters);
        } elseif ($rawParameters === null || $rawParameters === '') {
            $list = [];
        } else {
            $list = explode('/', (string) $rawParameters);
        }
        // Drop empty segments so `/a/b//` and "no parameter" both yield [].
        $route['parameters'] = array_values(array_filter($list, static fn($p): bool => $p !== '' && $p !== null));

        return $route;
    }
}
