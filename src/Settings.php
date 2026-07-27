<?php
namespace Bantingan;

/*		
    This is the configuration loader

    Bantingan Framework v3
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
    private static function envVariableMapping($oldvalue, $newvalue) {
        if (is_array($oldvalue)) {
            foreach ($oldvalue as $key => $value) {
                $oldvalue[$key] = self::envVariableMapping($value, $newvalue[$key] ?? $value);
            }	
        } else {
            $oldvalue = $newvalue;
        }
        
        return $oldvalue;
    }

    private static function configFromEnv($key, $config) {		
        $newconfig = getenv("BANTINGAN3_".strtoupper($key));
        if ($newconfig != false) {
            $newconfig = json_decode($newconfig, true);
            foreach ($newconfig as $key => $newvalue) {
                $config[$key] = Settings::envVariableMapping($config[$key] ?? null, $newvalue ?? $config[$key] ?? null);
            }				
        } 
        
        return $config;
    }

    public static function LoadFromPath($basepath, $configfile) {
        try {
            if (!defined("APPLICATION_BASEPATH")) {
                define("APPLICATION_BASEPATH", $basepath);
            }
            $configfile = $basepath."/".$configfile;
            $path = pathinfo($configfile);
            $webconfigfile = file_get_contents($configfile);
            if ($webconfigfile === false) {
                throw new \RuntimeException("Configuration File Not Found");
            } else {
                $webconfig = Yaml::parse($webconfigfile);
            }

            if (!isset($webconfig)) {
                throw new \RuntimeException("Configuration File Error");
            }

            foreach ($webconfig as $key => $settings) {
                if ($key == 'load_settings' && $settings != null && count($settings) > 0) {
                    foreach ($settings as $settingsname => $settingsfile) {
                        $settingscontent = file_get_contents($path['dirname']."/".$settingsfile);
                        if ($settingscontent === false) {
                            throw new \RuntimeException("Additional Configuration File Not Found: ".$settingsfile);
                        }
                        $settingsvalue = null;
                        $settingsvalue = Yaml::parse($settingscontent);
                        $settingsvalue = Settings::configFromEnv($settingsname, $settingsvalue);
                        if (!defined(strtoupper($settingsname))) {
                            define(strtoupper($settingsname), $settingsvalue);
                        }
                    }	
                } else {			
                    $settings = Settings::configFromEnv($key, $settings);
                    if (!defined(strtoupper($key))) {
                        define(strtoupper($key), $settings);
                    }
                }
            }		
        } catch (ParseException $exception) {    
            throw new \RuntimeException('Unable to parse the config file: '.$exception->getMessage());
        }
        
        ini_set('session.gc_maxlifetime', 86400);

        $loader = new Psr4AutoloaderClass;
        $loader->register();
        
        $controllerPath = explode("/", APPLICATION_SETTINGS["Controllers"]);                
        if (!defined("CONTROLLER_NAMESPACE")) {
            define("CONTROLLER_NAMESPACE", end($controllerPath));
        }
        $loader->addNamespace(ucfirst(CONTROLLER_NAMESPACE), APPLICATION_BASEPATH .'/'.APPLICATION_SETTINGS["Controllers"]);
        $modelPath = explode("/", APPLICATION_SETTINGS["Models"]);                
        if (!defined("MODEL_NAMESPACE")) {
            define("MODEL_NAMESPACE", end($modelPath));
        }
        $loader->addNamespace(ucfirst(MODEL_NAMESPACE), APPLICATION_BASEPATH .'/'.APPLICATION_SETTINGS["Models"]);
        $modulPath = explode("/", APPLICATION_SETTINGS["Module"]);                
        if (!defined("MODUL_NAMESPACE")) {
            define("MODUL_NAMESPACE", end($modulPath));
        }
        $loader->addNamespace(ucfirst(MODUL_NAMESPACE), APPLICATION_BASEPATH .'/'.APPLICATION_SETTINGS["Module"]);
    }
}
