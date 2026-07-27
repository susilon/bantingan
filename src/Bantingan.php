<?php
namespace Bantingan;
/*		
    This is the application base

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
use Bantingan\AppRouter;
use Bantingan\PageGenerator;

class Bantingan
{	
	private $controllername;
	private $actionname;
	private $parameter;
	private $route;

	public function __construct()
	{	        
		try {						
			if (session_status() === PHP_SESSION_NONE) {
				session_start();
			}
		
			$routeConfig = new AppRouter;
			$this->route = $routeConfig->RouterStart();	
			$this->Start($this->route);					
		} 
		catch (\Throwable $err) { 
			$this->mainErrorHandler($err);
		}
	}

	public function Start($route=null) {
		if (isset($route))
		{
			$this->route = $route; 	
		}
		
		if ($this->route["controller"] != null) {
		    $this->controllername = $this->route["controller"];
		} else {
		    $this->controllername = APPLICATION_SETTINGS["DefaultController"];
		}
		if (!defined("BANTINGAN_CONTROLLER_NAME")) {
			define("BANTINGAN_CONTROLLER_NAME", $this->controllername);
		}

		if ($this->route["action"] != null) {			
		    $this->actionname = $this->route["action"];
		} else {
		    $this->actionname = 'index';
		}
		if (!defined("BANTINGAN_ACTION_NAME")) {
			define("BANTINGAN_ACTION_NAME", $this->actionname);
		}

		if ($this->route["parameters"] != null) {
			$this->parameter = $this->route["parameters"];
		} else {
			$this->parameter = array();
		}
		if (!defined("BANTINGAN_PARAMETER")) {
			define("BANTINGAN_PARAMETER", $this->parameter);
		}

		if (strtolower($this->controllername) == "error") {			
			$this->closeDBConnection();
			$this->errorHandler(new \Exception($_SESSION["error_messages"], $_SESSION["error_code"]));
			exit();
		}		

		try {
			$namespace = $this->route["namespace"] ?? "";
			$namespacepath = "";
			$namespaceclass = "";
			if (!defined("BANTINGAN_APP_NAMESPACE")) {
				define("BANTINGAN_APP_NAMESPACE", $namespace);
			}
			if ($namespace != "") {
				$namespacepath = $namespace."/";
				$namespaceclass = $namespace."\\";				
			}			

			$controllerFile = APPLICATION_BASEPATH . '/' .			
			APPLICATION_SETTINGS["Controllers"].'/'.
			$namespacepath.
			ucfirst(strtolower(BANTINGAN_CONTROLLER_NAME)).'Controller.php';
			
			if(file_exists($controllerFile)) {	 				
				$controllerFunction = ucfirst(CONTROLLER_NAMESPACE)."\\".
					$namespaceclass.
					ucfirst(strtolower(BANTINGAN_CONTROLLER_NAME))."Controller";					
				
				$controller = new $controllerFunction();
				$controller->namespace = $namespace;

				if (!method_exists($controller, BANTINGAN_ACTION_NAME)) {			
					throw new \Exception('Method does not exists', 404);			
				} else {				
					$findmethod = new \ReflectionMethod($controller, BANTINGAN_ACTION_NAME);			
					if ($findmethod->getNumberOfRequiredParameters() > count(BANTINGAN_PARAMETER)) {
						throw new \Exception('Arguments not valid', 404);
					}
				}
				call_user_func_array([$controller, BANTINGAN_ACTION_NAME], BANTINGAN_PARAMETER);
			} else {				
	            throw new \Exception('Resources Not Found..', 404);					            
	        }  		
			$this->closeDBConnection();	    
		}
		catch (\Throwable $err) { 
			$this->errorHandler($err);
		}

	}

	private function errorHandler($errorException=null)
	{
		if ($errorException->getCode() != 200)
		{
			if(!headers_sent()) {
				header("HTTP/1.0 ".$errorException->getCode()." ".$errorException->getMessage());
			}			
			$controllerName = APPLICATION_SETTINGS["SharedViewFolder"];
			$methodName = APPLICATION_SETTINGS["ErrorFileTemplate"];
			$errorPage = new PageGenerator;
			
			$errorPage->baseUrl = APPLICATION_SETTINGS["BaseUrl"];
			$errorPage->baseController = $controllerName;		
			$errorPage->viewBag->pageTitle = "Error ".$errorException->getCode();
			$errorPage->viewBag->errorCode = $errorException->getCode();
			$errorPage->viewBag->errorMessage = $errorException->getMessage();
			$errorPage->viewBag->errorException = $errorException;

			try {
				$errorPage->Render($controllerName.$methodName);
			}
			catch (\Throwable $err) { 
				echo "Sorry, resources not found!<br>- ".htmlspecialchars($err->getMessage());
			}
		} 

		$this->closeDBConnection();	
	}	

	private function mainErrorHandler($err)
	{
		if (isset(APPLICATION_SETTINGS["ShowRoutingError"]) && APPLICATION_SETTINGS["ShowRoutingError"]) {
			$err = new \Exception('Resources Not Found.', 404);	
			$this->errorHandler($err);
		} else {
			$this->controllername = APPLICATION_SETTINGS["DefaultController"];
			$this->actionname = 'index';
			$this->Start($this->route);	
		}	
	}

	private function closeDBConnection()
	{
		if (isset($GLOBALS['redbeans'])) 
        {		        	
        	$dataModel = new \Bantingan\Model();
        	$dataModel->Close();
        }
	}
	
}
