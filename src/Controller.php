<?php
<<<<<<< HEAD
declare(strict_types=1);
=======
>>>>>>> ce90b56f7388975b389bdea343a29b10f4a701f8
namespace Bantingan;
/*		
    This is the application base controller

<<<<<<< HEAD
    Bantingan Framework v4
=======
    Bantingan Framework v3
>>>>>>> ce90b56f7388975b389bdea343a29b10f4a701f8
    Copyright (C) 2023 by Susilo Nurcahyo
    susilonurcahyo@gmail.com

    Some library are copyright to their respective owners.

	Bantingan Framework is free, open source, and GPL friendly. You can use it for commercial projects, open source projects, or really almost whatever you want.	

<<<<<<< HEAD
	This application is provided to you “as is” without warranty of any kind, either express or implied, including, but not limited to, the implied warranties of merchantability, fitness for a particular purpose or non-infringement.
*/
=======
	This application is provided to you "as is" without warranty of any kind, either express or implied, including, but not limited to, the implied warranties of merchantability, fitness for a particular purpose or non-infringement.
*/
use Bantingan\AppRouter;
>>>>>>> ce90b56f7388975b389bdea343a29b10f4a701f8
use Bantingan\PageGenerator;

class Controller
{
<<<<<<< HEAD
    public \StdClass $viewBag;

    public ?string $fileName = null;
    public ?string $paperSize = null;
    public ?string $pageOrientation = null;

    /**
     * Opt-in flags for PDF rendering. Both default to FALSE for security:
     * - $dompdfAllowPhp: enabling PHP inside PDFs is a code-execution risk
     *   whenever the HTML contains user-controlled data.
     * - $dompdfAllowRemote: enabling remote URLs allows SSRF via <img src>.
     */
    public bool $dompdfAllowRemote = false;
    public bool $dompdfAllowPhp = false;

    public bool $isGET = false;
    public bool $isPOST = false;
    public string $requestMethod = 'GET';

    public string $baseUrl = '';
    public string $basePath = '';

    public string $namespace = '';

    /** @var list<object> */
    public array $smartyPlugin = [];

    public function __construct()
    {
        if (!isset($this->viewBag)) {
            $this->viewBag = new \StdClass();
        }

        $this->baseUrl = $this->baseUrl();

        // Guard the implicit action call: only real public actions of the
        // child controller may run (never base helpers or magic methods).
        $action = (string) BANTINGAN_ACTION_NAME;
        if (!method_exists($this, $action)) {
            throw new \Exception('Method does not exists', 404);
        }
        $findmethod = new \ReflectionMethod($this, $action);
        if (!$findmethod->isPublic()
            || $findmethod->isStatic()
            || $findmethod->isConstructor()
            || $findmethod->isDestructor()
            || $findmethod->getDeclaringClass()->getName() === self::class) {
            throw new \Exception('Resources Not Found..', 404);
        }
        /** @var list<string> $params */
        $params = array_values((array) BANTINGAN_PARAMETER);
        if ($findmethod->getNumberOfRequiredParameters() > count($params)) {
            throw new \Exception('Arguments not valid', 404);
        }

        $this->requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($this->requestMethod == 'GET') {
            $this->isGET = true;
        } elseif ($this->requestMethod == 'POST') {
            $this->isPOST = true;
        }
    }

    public function isMethod(string ...$methods): bool
    {
        foreach ($methods as $method) {
            if (strtoupper($method) === $this->requestMethod) {
                return true;
            }
        }
        return false;
    }

    /**
     * Builds the public base URL from a sanitized host name so a forged
     * `Host` header cannot poison generated links (cache poisoning,
     * password-reset poisoning).
     */
    public function baseUrl(): string
    {
        $this->basePath = __DIR__ . '/../';
        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        $this->baseUrl = '//' . $this->trustedHost();
        if (!empty($appSettings['BaseUrl']) && is_string($appSettings['BaseUrl'])) {
            $this->baseUrl .= '/' . trim($appSettings['BaseUrl'], '/');
        }
        return $this->baseUrl;
    }

    protected function trustedHost(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
        // Strip port, lowercase, allow only hostname characters.
        $host = strtolower((string) preg_replace('/:\d+$/', '', $host));
        if (preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
            return 'localhost';
        }
        return substr($host, 0, 253);
    }

    /**
     * Flash message, a one-read message.
     * Write: flash($key, $value). Read (consumes): flash($key).
     */
    public function flash(string $key, mixed $value = null): mixed
    {
        if (func_num_args() === 2) {
            $_SESSION['flashMsg'][$key] = $value;
            return $value;
        }
        $value = $_SESSION['flashMsg'][$key] ?? null;
        unset($_SESSION['flashMsg'][$key]);
        return $value;
    }

    // return html
    public function page(?string $viewPathArg = null): string
    {
        $page = new PageGenerator();
        $smarty = $page->getSmarty();
        $this->registerPlugin($smarty);

        $page->viewBag = $this->viewBag;
        $page->namespace = $this->namespace;
        return $page->create($viewPathArg);
    }

    // stream html
    public function view(?string $viewPathArg = null): static
    {
        $page = new PageGenerator();
        $smarty = $page->getSmarty();
        $this->registerPlugin($smarty);

        $page->viewBag = $this->viewBag;
        $page->namespace = $this->namespace;
        $page->render($viewPathArg);

        return $this;
    }

    private function renderDompdf(?string $viewPathArg, bool $attachment): void
    {
        $html = $this->page($viewPathArg);

        // instantiate and use the dompdf class
        $dompdf = new \Dompdf\Dompdf();
        if (method_exists($dompdf, 'loadHtml')) {
            $dompdf->loadHtml($html);
        } else {
            $dompdf->load_html($html);
        }
        $dompdf->set_paper($this->paperSize ?? 'A4', $this->pageOrientation ?? 'Portrait');

        $options = $dompdf->getOptions();
        $options->setIsRemoteEnabled($this->dompdfAllowRemote);
        $options->setIsPhpEnabled($this->dompdfAllowPhp);
        $dompdf->setOptions($options);

        $dompdf->render();

        $dompdf = $this->dompdfInjectPageCount($dompdf);

        $fileName = $this->safeFileName($this->fileName ?? (string) BANTINGAN_ACTION_NAME);

        $dompdf->stream($fileName . '.pdf', ['Attachment' => $attachment]);
        exit;
    }

    // stream pdf
    protected function dompdfView(?string $viewPathArg = null): void
    {
        $this->renderDompdf($viewPathArg, false);
    }

    // file pdf download
    protected function dompdfFile(?string $viewPathArg = null): void
    {
        $this->renderDompdf($viewPathArg, true);
    }

    /**
     * Replace a predefined placeholder DOMPDF_PAGE_COUNT_PLACEHOLDER with the total page count in the whole PDF document
     */
    protected function dompdfInjectPageCount(\Dompdf\Dompdf $dompdf): \Dompdf\Dompdf
    {
        /** @var \Dompdf\Canvas $canvas */
        $canvas = $dompdf->getCanvas();
        $pdf = $canvas->get_cpdf();

        foreach ($pdf->objects as &$o) {
            if ($o['t'] === 'contents') {
                $o['c'] = str_replace('DOMPDF_PAGE_COUNT_PLACEHOLDER', (string) $canvas->get_page_count(), $o['c']);
            }
        }
        unset($o);

        return $dompdf;
    }

    /**
     * Strips CR/LF and path components so the name is safe for
     * `Content-Disposition` headers and file systems.
     */
    protected function safeFileName(string $name): string
    {
        $name = (string) preg_replace('/[\r\n]+/', '', $name);
        $name = basename(str_replace('\\', '/', $name));
        $name = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
        $name = trim($name, '._');
        return $name !== '' ? substr($name, 0, 120) : 'download';
    }

    // standard Bantingan Json format
    protected function jsonResponse(mixed $status, string $message, mixed $data, ?int $option = null): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }

        $dataJson = new \StdClass();
=======
	public $viewBag;

	public $fileName;
	public $paperSize;
	public $pageOrientation;

	public $isGET = false;
	public $isPOST = false;

	public $baseUrl;
	public $basePath;

	public $namespace;

	public $smartyPlugin = [];

	public function __construct()
	{
		if (!isset($this->viewBag)) {
			$this->viewBag = new \StdClass();			
		}		
		
		$this->baseUrl = '//'.($_SERVER['HTTP_HOST'] ?? '');
		if (!empty(APPLICATION_SETTINGS["BaseUrl"])) {
			$this->baseUrl .= '/'.APPLICATION_SETTINGS["BaseUrl"];
		}

		if (!method_exists($this, BANTINGAN_ACTION_NAME)) {			
			throw new \Exception('Method does not exists', 404);			
		} else {				
			$findmethod = new \ReflectionMethod($this, BANTINGAN_ACTION_NAME);			
			if ($findmethod->getNumberOfRequiredParameters() > count(BANTINGAN_PARAMETER)) {
				throw new \Exception('Arguments not valid', 404);
			}
		}

		if ($_SERVER['REQUEST_METHOD'] == 'GET') {
			$this->isGET = true;			
		} else if ($_SERVER['REQUEST_METHOD'] == 'POST') {
			$this->isPOST = true;			
		}
	}

	public function baseUrl() {
		$this->basePath = __DIR__."/../";
		$this->baseUrl = '//'.($_SERVER['HTTP_HOST'] ?? '');
		if (!empty(APPLICATION_SETTINGS["BaseUrl"])) {
			$this->baseUrl .= '/'.APPLICATION_SETTINGS["BaseUrl"];
		}
		return $this->baseUrl;
	}

	public function flash($key, $value=null)
	{
		if ($value != null) {
			$_SESSION["flashMsg"][$key] = $value;
		} else {			
			$value = $_SESSION["flashMsg"][$key] ?? null;
			$_SESSION["flashMsg"][$key] = null;				
		}		
		return $value;
	}

	public function page($viewPathArg=null)
	{
		$page = new PageGenerator;
		$smarty = $page->getSmarty();
		$this->registerPlugin($smarty);

		$page->viewBag = $this->viewBag;
		$page->namespace = $this->namespace;
		return $page->create($viewPathArg);		
	}

	public function view($viewPathArg=null)
	{
		$page = new PageGenerator;
		$smarty = $page->getSmarty();
		$this->registerPlugin($smarty);

		$page->viewBag = $this->viewBag;
		$page->namespace = $this->namespace;		
		$page->render($viewPathArg);

		return $this;		
	}

	private function generatePdf($viewPathArg = null)
	{
		$html = $this->page($viewPathArg);
		
		$dompdf = new \Dompdf\Dompdf();
		$dompdf->load_html($html);
		$dompdf->set_paper($this->paperSize ?? 'A4', $this->pageOrientation ?? 'Portrait');
		
		$options = $dompdf->getOptions();
		$options->setIsRemoteEnabled(true);
		$options->setIsPhpEnabled(true); 
		$dompdf->setOptions($options);  

		$dompdf->render();

		$dompdf = $this->dompdfInjectPageCount($dompdf);

		$fileName = $this->fileName ?? BANTINGAN_ACTION_NAME;
		
		return [$dompdf, $fileName];
	}

	protected function dompdfView($viewPathArg = null)
	{		
		[$dompdf, $fileName] = $this->generatePdf($viewPathArg);
		$dompdf->stream($fileName.".pdf", ["Attachment" => false]);
	}

	protected function dompdfFile($viewPathArg = null)
	{		
		[$dompdf, $fileName] = $this->generatePdf($viewPathArg);
		$dompdf->stream($fileName.".pdf", ["Attachment" => true]);
	}

	protected function dompdfInjectPageCount(\Dompdf\Dompdf $dompdf)
	{
	    /** @var CPDF $canvas */
	    $canvas = $dompdf->getCanvas();
	    $pdf = $canvas->get_cpdf();

	    foreach ($pdf->objects as &$o) {
	        if ($o['t'] === 'contents') {
	            $o['c'] = str_replace('DOMPDF_PAGE_COUNT_PLACEHOLDER', $canvas->get_page_count(), $o['c']);
	        }
	    }

        return $dompdf;
    }

    /**
     * Strips CR/LF and path components so the name is safe for
     * `Content-Disposition` headers and file systems.
     */
    protected function safeFileName(string $name): string
    {
        $name = (string) preg_replace('/[\r\n]+/', '', $name);
        $name = basename(str_replace('\\', '/', $name));
        $name = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
        $name = trim($name, '._');
        return $name !== '' ? substr($name, 0, 120) : 'download';
    }

	protected function jsonResponse($status, $message, $data, $option=null)
	{
		header('Content-Type: application/json');
    // standard Bantingan Json format
    protected function jsonResponse(mixed $status, string $message, mixed $data, ?int $option = null): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }

		$dataJson = new \StdClass();
>>>>>>> ce90b56f7388975b389bdea343a29b10f4a701f8
        $dataJson->status = $status;
        $dataJson->message = $message;
        $dataJson->data = $data;

<<<<<<< HEAD
        echo json_encode($dataJson, $option ?? 0);
    }

    // file xls download
    protected function xlsFile(?string $viewPathArg = null): void
    {
        $fileName = $this->safeFileName($this->fileName ?? (string) BANTINGAN_ACTION_NAME);

        $html = $this->page($viewPathArg);
        $reader = new \PhpOffice\PhpSpreadsheet\Reader\Html();
        $spreadsheet = $reader->loadFromString($html);
        unset($reader);

        $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
        if (!headers_sent()) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $fileName . '.xlsx"');
            header('Cache-Control: max-age=0');
        }
        $writer->save('php://output');
        exit;
    }

    // redirect to other action
    protected function redirectToAction(string $actionName, ?string $controllerName = null, mixed $objectParameter = null): never
    {
        $found = false;
        $pattern = '/(?:^\.?\.?\/)?([a-zA-Z0-9_]+)(?:\/)?$/';

        if (isset($controllerName) && !empty($controllerName) && !is_null($controllerName)) {
            if (preg_match($pattern, $controllerName, $matches) === 1) {
                $controllerName = $matches[1];

                if (defined('ROUTE_SETTINGS') && is_array(ROUTE_SETTINGS) && count(ROUTE_SETTINGS) > 0) {
                    $newPattern = '/\/' . preg_quote($controllerName, '/') . '\/?$/';

                    $result = [];

                    foreach (ROUTE_SETTINGS as $key => $value) {
                        if (is_array($value) && isset($value['path'])
                            && preg_match($newPattern, (string) $value['path']) === 1) {
                            $result[] = $value;
                            break;
                        }
                    }

                    if (count($result) > 0) {
                        $found = true;
                        $route = $result[0];
                        if (isset($route['namespace']) && !empty($route['namespace'])) {
                            $namespacepath = (string) $route['namespace'];
                        }
                    }
                }
            }
        }

        if (!$found) {
            $namespacepath = '';
            if ($this->namespace != '') {
                $namespacepath = strtolower($this->namespace) . '/';
            }
        }

        if (preg_match('/^[A-Za-z0-9_]+$/', $actionName) !== 1) {
            throw new \InvalidArgumentException('Invalid action name for redirect.');
        }

        $newUrl = $this->baseUrl() . '/' . $namespacepath . BANTINGAN_CONTROLLER_NAME . '/' . $actionName;
        if (isset($controllerName)) {
            // override controller name if exists in parameter
            $newUrl = $this->baseUrl() . '/' . $namespacepath . $controllerName . '/' . $actionName;
            if (isset($objectParameter)) {
                $param = (string) preg_replace('/[\r\n]+/', '', (string) $objectParameter);
                $newUrl = $this->baseUrl() . '/' . $namespacepath . $controllerName . '/' . $actionName . '/' . ltrim($param, '/');
            }
        }
        if (!headers_sent()) {
            header('Location: ' . $newUrl);
        }
        exit;
    }

    protected function redirectToURL(string $url): never
    {
        // Block response splitting and dangerous schemes (open redirect / XSS).
        if (preg_match('/[\r\n]/', $url) === 1
            || preg_match('/^\s*(javascript|data|vbscript)\s*:/i', $url) === 1) {
            throw new \InvalidArgumentException('Invalid redirect URL.');
        }
        if (!headers_sent()) {
            header('Location: ' . $url);
        }
        exit;
    }

    // return as json
    protected function json(mixed $data, int $option = 0): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($data, $option);
    }

    protected function jsonGz(mixed $data, ?int $option = null): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Encoding: gzip');
        }
        echo gzencode((string) json_encode($data, $option ?? 0));
    }

    /**
     * Prefixes spreadsheet-formula characters so Excel/LibreOffice treat
     * the cell as text (blocks CSV formula injection).
     */
    protected function sanitizeCsvValue(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            return "'" . $value;
        }
        return $value;
    }

    protected function csvView(array $data, bool $withheader, ?string $delimiter = null, ?string $enclosure = null): void
    {
        $delimiter = $delimiter ?? ',';
        $enclosure = $enclosure ?? '"';

        $file = fopen('php://output', 'w');
        if ($file === false) {
            throw new \RuntimeException('Unable to open output stream for CSV.');
        }

        if ($withheader && isset($data[0]) && is_array($data[0])) {
            $keys = array_keys($data[0]);
            fputcsv($file, $keys, $delimiter, $enclosure);
        }

        foreach ($data as $row) {
            if (!is_array($row)) {
                continue;
            }
            fputcsv($file, array_map($this->sanitizeCsvValue(...), array_values($row)), $delimiter, $enclosure);
        }

        fclose($file);
    }

    protected function csvFile(array $data, bool $withheader, string $filename, ?string $delimiter = null, ?string $enclosure = null): void
    {
        $filename = $this->safeFileName($filename);
        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        }

        $this->csvView($data, $withheader, $delimiter, $enclosure);
    }

    private function registerPlugin(object $smarty): void
    {
        if (count($this->smartyPlugin) > 0) {
            foreach ($this->smartyPlugin as $plugin) {
                if (!is_object($plugin)
                    || !isset($plugin->modifier, $plugin->name)
                    || !is_string($plugin->modifier)
                    || !is_string($plugin->name)
                    || $plugin->modifier === ''
                    || $plugin->name === '') {
                    continue;
                }
                if (method_exists($smarty, 'registerPlugin')) {
                    $smarty->registerPlugin($plugin->modifier, $plugin->name, $plugin->name);
                }
            }
        }
    }
}
=======
		if ($option != null) {
			echo json_encode($dataJson, $option);		
		} else {
			echo json_encode($dataJson);		
		}
	}

	protected function xlsFile($viewPathArg = null)
	{
		$fileName = $this->fileName ?? BANTINGAN_ACTION_NAME;

		$html = $this->page($viewPathArg);
		$reader = new \PhpOffice\PhpSpreadsheet\Reader\Html();
		$spreadsheet = $reader->loadFromString($html);
		unset($reader);

		$writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');		
		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment; filename="'.$fileName.'.xlsx"');
		header('Cache-Control: max-age=0');
		$writer->save("php://output");
		exit;
	}

	protected function redirectToAction($actionName, $controllerName=null, $objectParameter=null)
	{
		$found = false;
		$pattern = '/(?:^\.?\.?\/)?([a-zA-Z0-9_]+)(?:\/)?$/';
		
		if (isset($controllerName) && !empty($controllerName) && !is_null($controllerName)) {			
			preg_match($pattern, $controllerName, $matches);
			if (!empty($matches)) {
				$controllerName = $matches[1];

				if (ROUTE_SETTINGS != null && count(ROUTE_SETTINGS) > 0)  {
					$newPattern = '/\/' . preg_quote($controllerName, '/') . '\/?$/'; 

					$result = [];

					foreach (ROUTE_SETTINGS as $key => $value) {
						if (preg_match($newPattern, $value['path'])) {
							$result[] = $value;
							break;
						}
					}

					if (count($result) > 0) { 
						$found = true;
						$route = $result[0];
						if (isset($route["namespace"]) && !empty($route["namespace"])) {
							$namespacepath = $route["namespace"];
						}
					}
				}
			}
		}
		
		if (!$found) {
			$namespacepath = "";
			if ($this->namespace != "") {
				$namespacepath = strtolower($this->namespace)."/";
			}
		}

		$newUrl =  $this->baseUrl()."/".$namespacepath.BANTINGAN_CONTROLLER_NAME."/".$actionName;
		if (isset($controllerName)) {
			// override controller name if exists in parameter
			$newUrl =  $this->baseUrl()."/".$namespacepath.$controllerName."/".$actionName;
			if (isset($objectParameter)) {
				$newUrl =  $this->baseUrl()."/".$namespacepath.$controllerName."/".$actionName."/".$objectParameter;
			}
		}
		header("Location: ".$newUrl);
		exit;
	}

	protected function redirectToURL($url)
	{
		header("Location: ".$url); 
		exit;
	}

	protected function json($data, $option = 0)
	{
		header('Content-Type: application/json');
		echo json_encode($data, $option);
	}

	protected function jsonGz($data, $option=null)
	{		
		ob_start('ob_gzhandler');
		header('Content-Type: text/plain');
		header('Content-Encoding: gzip');
		echo gzencode(json_encode($data, $option));
	}

	protected function csvView($data, $withheader, $delimiter=null, $enclosure=null)
	{
		$file = fopen('php://output', 'w');
		
		if ($withheader && !empty($data) && isset($data[0])) {
			$keys = array_keys($data[0]);
			fputcsv($file, $keys);
		}

		foreach ($data as $row) 
		{
		  fputcsv($file, $row);
		}
		
		fclose($file);
	}

	protected function csvFile($data, $withheader, $filename, $delimiter=null, $enclosure=null)
	{		
		header('Content-Type: text/csv');
		header('Content-Disposition: attachment; filename="'.$filename.'.csv"');
		
		return $this->CSVView($data, $withheader, $delimiter, $enclosure);
	}

	private function registerPlugin($smarty)
	{		
		if (count($this->smartyPlugin)>0) {
			foreach($this->smartyPlugin as $plugin) {
				$smarty->registerPlugin($plugin->modifier, $plugin->name, $plugin->name);
			}
		}
	}
}
>>>>>>> ce90b56f7388975b389bdea343a29b10f4a701f8
