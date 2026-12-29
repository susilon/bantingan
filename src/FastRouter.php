<?php
declare(strict_types=1);
namespace Bantingan;
/*		
    This is the application routing handler (FastRoute edition)

    Bantingan Framework v4
    Copyright (C) 2023 by Susilo Nurcahyo
    susilonurcahyo@gmail.com

    Some library are copyright to their respective owners.

    We are runs behind FastRoute
    https://github.com/nikic/FastRoute

	Bantingan Framework is free, open source, and GPL friendly. You can use it for commercial projects, open source projects, or really almost whatever you want.	

	This application is provided to you “as is” without warranty of any kind, either express or implied, including, but not limited to, the implied warranties of merchantability, fitness for a particular purpose or non-infringement.
*/
use FastRoute\Dispatcher;

use function FastRoute\simpleDispatcher;

class FastRouter
{
    /**
     * Allowed characters for {controller} / {action} placeholders.
     * Blocks directory traversal (`../`), slashes and null bytes coming
     * from the URL before they reach the dispatcher.
     */
    private const NAME_PATTERN = '[A-Za-z0-9_]+';

    /**
     * HTTP methods registered on every route. AppRouter matches any method
     * (Symfony routes without method requirements), so requests with an
     * exotic method fall back to GET to stay method-agnostic.
     *
     * @var list<string>
     */
    private const HTTP_METHODS = ['GET', 'POST', 'PUT', 'DELETE', 'PATCH', 'OPTIONS', 'HEAD'];

    /**
     * Drop-in replacement for AppRouter::RouterStart() using FastRoute.
     * Reads the same ROUTE_SETTINGS / APPLICATION_SETTINGS, returns the
     * same shape, and throws on no match just like Symfony's UrlMatcher
     * (Bantingan maps that to a 404 response).
     *
     * @return array{controller: string, action: string, parameters: list<string>, namespace?: string}
     */
    public function RouterStart(): array
    {
        if (!interface_exists(Dispatcher::class)) {
            throw new \RuntimeException(
                'nikic/fast-route is required to use FastRouter. Run: composer require nikic/fast-route'
            );
        }

        /** @var list<array{pattern: string, handler: array<string, mixed>}> $definitions */
        $definitions = [];
        /** @var array<string, true> $seen */
        $seen = [];

        // APPLICATION_SETTINGS is read up front (rather than after the
        // route loop like AppRouter) so the BaseUrl prefix can be baked
        // into every pattern, mirroring RouteCollection::addPrefix().
        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        $defaultController = isset($appSettings['DefaultController']) && is_string($appSettings['DefaultController'])
            && preg_match('/^[A-Za-z0-9_]+$/', $appSettings['DefaultController']) === 1
            ? strtolower($appSettings['DefaultController'])
            : 'home';

        $prefix = '';
        if (!empty($appSettings['BaseUrl']) && is_string($appSettings['BaseUrl'])) {
            $trimmed = trim($appSettings['BaseUrl'], '/');
            if ($trimmed !== '') {
                $prefix = '/' . $trimmed;
            }
        }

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
                $base = $prefix . '/' . trim($routevalue['path'], '/');
                $namespace = isset($routevalue['namespace']) && is_string($routevalue['namespace'])
                    ? $routevalue['namespace']
                    : '';

                $controller = 'home';
                $hasController = false;
                if (isset($routevalue['controller'])) {
                    // path with predefined controller
                    $controller = (string) $routevalue['controller']; // set predefined controller
                } else {
                    $hasController = true; // any controller by url
                }

                $action = 'index';
                $hasAction = false;
                if (isset($routevalue['action'])) {
                    // path with predefined action
                    $action = (string) $routevalue['action']; // set predefined action
                } else {
                    $hasAction = true; // any action by url
                }

                $parameters = null;
                $hasWildcard = false;
                if (isset($routevalue['parameter'])) {
                    // path with predefined parameter
                    if (!isset($routevalue['action'])) {
                        throw new \InvalidArgumentException('Action parameter not set at route ' . $key);
                    }
                    $fixed = is_array($routevalue['parameter']) ? $routevalue['parameter'] : [$routevalue['parameter']];
                    $parameters = implode('/', array_map('strval', $fixed));
                } elseif (isset($routevalue['wildcard']) && $routevalue['wildcard'] == true) {
                    // enable wildcard parameters
                    $hasWildcard = true;
                }

                $handler = [
                    '_route' => (string) $key,
                    'namespace' => $namespace,
                    'controller' => $controller,
                    'action' => $action,
                    'parameters' => $parameters,
                ];
                foreach ($this->expandVariants($base, $hasController, $hasAction, $hasWildcard) as $pattern) {
                    $this->addDefinition($definitions, $seen, $pattern, $handler);
                }

                if ($namespace != '') {
                    $this->addDefinition(
                        $definitions,
                        $seen,
                        $prefix . '/' . strtolower($namespace) . '/',
                        array_merge($handler, ['_route' => (string) $key . '_base'])
                    );

                    $this->addDefinition(
                        $definitions,
                        $seen,
                        $prefix . '/' . strtolower($namespace) . '/{controller:' . self::NAME_PATTERN . '}/',
                        array_merge($handler, ['_route' => (string) $key . '_method'])
                    );
                }
            }
        }

        $fallbackHandler = ['controller' => $defaultController, 'action' => 'index', 'parameters' => null];
        // Bare base is `$prefix` itself (`/myapp`), not `$prefix . '/'`:
        // like Symfony, `/myapp` matches the all-defaults route while
        // `/myapp/` falls through to the home route below.
        foreach ($this->expandVariants($prefix === '' ? '' : $prefix, true, true, true) as $pattern) {
            $this->addDefinition($definitions, $seen, $pattern, array_merge(['_route' => 'default'], $fallbackHandler));
        }

        $this->addDefinition(
            $definitions,
            $seen,
            $prefix . '/{controller:' . self::NAME_PATTERN . '}/',
            array_merge(['_route' => 'method'], $fallbackHandler)
        );

        $this->addDefinition(
            $definitions,
            $seen,
            $prefix === '' ? '/' : $prefix . '/',
            array_merge(['_route' => 'home'], $fallbackHandler)
        );

        // Use FastRoute's cached dispatcher when a cache directory is
        // configured (APPLICATION_SETTINGS['RouteCacheDir']). Falls back
        // to a per-request dispatcher when unset — same behaviour as before.
        $methods = self::HTTP_METHODS;
        $routeCallback = static function ($r) use ($definitions, $methods): void {
            foreach ($definitions as $d) {
                $r->addRoute($methods, $d['pattern'], $d['handler']);
            }
        };

        $cacheDir = isset($appSettings['RouteCacheDir']) && is_string($appSettings['RouteCacheDir'])
            ? $appSettings['RouteCacheDir']
            : '';
        if ($cacheDir !== '') {
            $cacheFile = rtrim($cacheDir, '/') . '/fastroute_' . md5(serialize($definitions)) . '.cache';
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0755, true);
            }
            $dispatcher = \FastRoute\cachedDispatcher($routeCallback, [
                'cacheFile' => $cacheFile,
                'cacheKey' => 'bantingan_routes',
            ]);
        } else {
            $dispatcher = simpleDispatcher($routeCallback);
        }

        $httpMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($httpMethod, $methods, true)) {
            $httpMethod = 'GET';
        }
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = '/';
        }

        $routeInfo = $dispatcher->dispatch($httpMethod, $path);
        if ($routeInfo[0] !== Dispatcher::FOUND) {
            throw new \Exception('Resources Not Found..', 404);
        }
        /** @var array<string, mixed> $route */
        $route = $routeInfo[1];
        /** @var array<string, string> $vars */
        $vars = $routeInfo[2];
        if (isset($vars['controller'])) {
            $route['controller'] = $vars['controller'];
        }
        if (isset($vars['action'])) {
            $route['action'] = $vars['action'];
        }
        if (array_key_exists('parameters', $vars)) {
            $route['parameters'] = $vars['parameters'];
        }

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

    /**
     * Queue a FastRoute definition. First registration wins on duplicates,
     * mirroring Symfony RouteCollection insertion order.
     *
     * @param list<array{pattern: string, handler: array<string, mixed>}> $definitions
     * @param array<string, true> $seen
     * @param array<string, mixed> $handler
     */
    private function addDefinition(array &$definitions, array &$seen, string $pattern, array $handler): void
    {
        if (isset($seen[$pattern])) {
            return;
        }
        $seen[$pattern] = true;
        $definitions[] = ['pattern' => $pattern, 'handler' => $handler];
    }

    /**
     * Symfony treats trailing {controller} / {action} / {parameters}
     * placeholders that have defaults as optional; FastRoute has no such
     * concept, so every optional tail becomes its own variant, longest
     * first so the most specific match wins.
     *
     * @return list<string>
     */
    private function expandVariants(string $base, bool $hasController, bool $hasAction, bool $hasWildcard): array
    {
        $segments = [];
        if ($hasController) {
            $segments[] = '{controller:' . self::NAME_PATTERN . '}';
        }
        if ($hasAction) {
            $segments[] = '{action:' . self::NAME_PATTERN . '}';
        }
        if ($hasWildcard) {
            $segments[] = '{parameters:.*}';
        }

        $stem = rtrim($base, '/');
        $variants = [];
        for ($n = count($segments); $n >= 0; $n--) {
            $pattern = $stem;
            if ($n > 0) {
                $pattern .= '/' . implode('/', array_slice($segments, 0, $n));
            }
            if ($pattern === '') {
                $pattern = '/';
            }
            $variants[] = $pattern;
        }

        return $variants;
    }
}
