<?php
declare(strict_types=1);
namespace Bantingan;

/*		
    This is the configuration loader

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


use Symfony\Component\Yaml\Yaml;
use Symfony\Component\Yaml\Exception\ParseException;

class Settings
{
    private const ENV_PREFIX = 'BANTINGAN4_';

    /**
     * Previous major prefix, still honoured as a fallback so existing
     * deployments overriding config via `BANTINGAN3_*` keep working.
     */
    private const ENV_PREFIX_LEGACY = 'BANTINGAN3_';

    /**
     * Whitelist for `?l=` language override. Prevents local file inclusion
     * via directory traversal (e.g. `?l=../../../../etc/passwd`).
     */
    private const LANGUAGE_PATTERN = '/^[A-Za-z]{2}(?:-[A-Za-z]{2})?$/';

    // ENV reader helper
    private static function envVariableMapping(mixed $oldvalue, mixed $newvalue): mixed
    {
        if (is_array($oldvalue) || is_array($newvalue)) {
            $merged = is_array($oldvalue) ? $oldvalue : [];
            if (!is_array($newvalue)) {
                return $merged;
            }
            foreach ($newvalue as $key => $value) {
                $merged[$key] = self::envVariableMapping($merged[$key] ?? null, $value);
            }
            return $merged;
        }

        return $newvalue;
    }

    private static function configFromEnv(string $key, mixed $config): mixed
    {
        // v4 prefix wins; v3 prefix is a backward-compatibility fallback.
        $newconfig = getenv(self::ENV_PREFIX . strtoupper($key));
        if ($newconfig === false || $newconfig === '') {
            $newconfig = getenv(self::ENV_PREFIX_LEGACY . strtoupper($key));
        }
        if ($newconfig === false || $newconfig === '') {
            return $config;
        }
        try {
            $decoded = json_decode($newconfig, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // Ignore malformed env overrides instead of crashing the boot.
            return $config;
        }
        if (!is_array($decoded) || !is_array($config)) {
            return $config;
        }
        foreach ($decoded as $key => $newvalue) {
            $config[$key] = self::envVariableMapping($config[$key] ?? null, $newvalue);
        }

        return $config;
    }

    public static function LoadFromPath(string $basepath, string $configfile): void
    {
        // load configuration
        try {
            if (!defined('APPLICATION_BASEPATH')) {
                define('APPLICATION_BASEPATH', $basepath);
            }
            $configfile = $basepath . '/' . $configfile;
            $path = pathinfo($configfile);
            $webconfigfile = @file_get_contents($configfile);
            if ($webconfigfile === false) {
                // Log full path server-side; expose only the file name to callers.
                error_log('[Settings] Configuration file not found: ' . $configfile);
                throw new \RuntimeException('Configuration File Not Found: ' . basename($configfile));
            }
            $webconfig = Yaml::parse($webconfigfile);

            if (!isset($webconfig) || !is_array($webconfig)) {
                error_log('[Settings] Configuration file error: ' . $configfile);
                throw new \RuntimeException('Configuration File Error: ' . basename($configfile));
            }

            foreach ($webconfig as $key => $settings) {
                if ($key == 'load_settings') {
                    if (!is_array($settings)) {
                        throw new \RuntimeException('Invalid load_settings section in ' . basename($configfile));
                    }
                    foreach ($settings as $settingsname => $settingsfile) {
                        $settingscontent = @file_get_contents($path['dirname'] . '/' . $settingsfile);
                        if ($settingscontent === false) {
                            error_log('[Settings] Additional config not found: ' . $settingsfile);
                            throw new \RuntimeException('Additional Configuration File Not Found: ' . basename((string) $settingsfile));
                        }
                        $settingsvalue = Yaml::parse($settingscontent);
                        if (!is_array($settingsvalue)) {
                            $settingsvalue = [];
                        }
                        // read from environment variables
                        $settingsvalue = self::configFromEnv((string) $settingsname, $settingsvalue);
                        // or read from files
                        if (!defined(strtoupper((string) $settingsname))) {
                            define(strtoupper((string) $settingsname), $settingsvalue);
                        }
                    }
                } else {
                    // read from environment variables
                    $settings = self::configFromEnv((string) $key, $settings);
                    if (!defined(strtoupper((string) $key))) {
                        define(strtoupper((string) $key), $settings);
                    }
                }
            }
        } catch (ParseException $exception) {
            error_log('[Settings] Unable to parse config: ' . $exception->getMessage());
            throw new \RuntimeException('Unable to parse the config file: ' . basename($configfile), 0, $exception);
        }

        // load default language (whitelisted to prevent local file inclusion)
        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        $defaultlanguage = $appSettings['Language'] ?? null;
        if (isset($_GET['l']) && is_string($_GET['l'])
            && preg_match(self::LANGUAGE_PATTERN, $_GET['l']) === 1) {
            $defaultlanguage = $_GET['l']; // override language from querystring l
        }
        if (is_string($defaultlanguage)
            && preg_match(self::LANGUAGE_PATTERN, $defaultlanguage) === 1) {
            $langFile = $path['dirname'] . '/language/' . basename($defaultlanguage) . '.php';
            if (is_file($langFile)) {
                require $langFile;
            }
        }

        // set session gc (1 day by default, overridable via env)
        $gcMaxLifetime = getenv(self::ENV_PREFIX . 'SESSION_GC_MAXLIFETIME');
        if ($gcMaxLifetime === false || $gcMaxLifetime === '') {
            $gcMaxLifetime = getenv(self::ENV_PREFIX_LEGACY . 'SESSION_GC_MAXLIFETIME');
        }
        if ($gcMaxLifetime === false || $gcMaxLifetime === ''
            || !ctype_digit((string) $gcMaxLifetime) || (int) $gcMaxLifetime <= 0) {
            $gcMaxLifetime = '86400';
        }
        ini_set('session.gc_maxlifetime', (string) $gcMaxLifetime);

        // Prefer Composer's autoloader when available (classmap-optimized,
        // opcode-cache friendly). Fall back to the custom PSR-4 loader only
        // when vendor/autoload.php has not been included yet.
        $composerAutoload = APPLICATION_BASEPATH . '/vendor/autoload.php';
        if (is_file($composerAutoload)) {
            require_once $composerAutoload;
            // Reuse the already-registered Composer loader instance if present.
            $loader = null;
            foreach (spl_autoload_functions() as $fn) {
                if (is_array($fn) && isset($fn[0]) && $fn[0] instanceof \Composer\Autoload\ClassLoader) {
                    $loader = $fn[0];
                    break;
                }
            }
        } else {
            $loader = null;
        }
        if ($loader === null) {
            $loader = new Psr4AutoloaderClass();
            $loader->register();
        }

        $controllers = $appSettings['Controllers'] ?? null;
        if (is_string($controllers) && $controllers !== '') {
            $controllerPath = explode('/', $controllers);
            if (!defined('CONTROLLER_NAMESPACE')) {
                define('CONTROLLER_NAMESPACE', end($controllerPath));
            }
            $loader->addNamespace(ucfirst((string) CONTROLLER_NAMESPACE), APPLICATION_BASEPATH . '/' . $controllers);
        }
        $models = $appSettings['Models'] ?? null;
        if (is_string($models) && $models !== '') {
            $modelPath = explode('/', $models);
            if (!defined('MODEL_NAMESPACE')) {
                define('MODEL_NAMESPACE', end($modelPath));
            }
            $loader->addNamespace(ucfirst((string) MODEL_NAMESPACE), APPLICATION_BASEPATH . '/' . $models);
        }
        $modules = $appSettings['Module'] ?? null;
        if (is_string($modules) && $modules !== '') {
            $modulPath = explode('/', $modules);
            if (!defined('MODUL_NAMESPACE')) {
                define('MODUL_NAMESPACE', end($modulPath));
            }
            $loader->addNamespace(ucfirst((string) MODUL_NAMESPACE), APPLICATION_BASEPATH . '/' . $modules);
        }
    }
}
