<?php
declare(strict_types=1);
namespace Bantingan;
/*		
    This is the application base controller

    Bantingan Framework v4
    Copyright (C) 2023 by Susilo Nurcahyo
    susilonurcahyo@gmail.com

    Some library are copyright to their respective owners.

	Bantingan Framework is free, open source, and GPL friendly. You can use it for commercial projects, open source projects, or really almost whatever you want.	

	This application is provided to you “as is” without warranty of any kind, either express or implied, including, but not limited to, the implied warranties of merchantability, fitness for a particular purpose or non-infringement.
*/
use Bantingan\PageGenerator;

class Controller
{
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

        // NOTE: action validation (public, non-static, not a base helper,
        // sufficient arity) is performed once by
        // Bantingan::assertCallableAction() before this constructor runs —
        // no duplicate ReflectionMethod check here.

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
        $host = substr($host, 0, 253);

        // Prefer an explicit allowlist so a forged Host header cannot
        // poison generated links (cache / password-reset poisoning).
        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        if (isset($appSettings['TrustedHosts']) && is_array($appSettings['TrustedHosts'])) {
            $allowed = $appSettings['TrustedHosts'];
            if (in_array($host, $allowed, true)) {
                return $host;
            }
            // Host not in allowlist — fall back to the first trusted host.
            if (count($allowed) > 0 && is_string($allowed[0]) && $allowed[0] !== '') {
                return $allowed[0];
            }
        }
        return $host;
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

    /**
     * Returns the CSRF token for the current session (creating it lazily).
     * Embed in forms: <input type="hidden" name="csrf_token" value="{$csrfToken}">
     */
    public function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Validates the CSRF token from POST body or X-CSRF-Token header.
     * Call at the top of every state-changing action.
     */
    protected function assertCsrf(): void
    {
        $sent = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $expected = $_SESSION['csrf_token'] ?? '';
        if (!is_string($sent) || $sent === ''
            || !is_string($expected) || $expected === ''
            || !hash_equals($expected, $sent)) {
            throw new \Exception('Invalid CSRF token.', 403);
        }
    }

    /**
     * Regenerate the session ID — call after login / privilege change
     * to prevent session fixation.
     */
    protected function regenerateSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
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

        $pageCount = null;
        foreach ($pdf->objects as &$o) {
            if (($o['t'] ?? '') === 'contents'
                && str_contains((string) $o['c'], 'DOMPDF_PAGE_COUNT_PLACEHOLDER')) {
                // Resolve page count only when the placeholder is present.
                $pageCount ??= (string) $canvas->get_page_count();
                $o['c'] = str_replace('DOMPDF_PAGE_COUNT_PLACEHOLDER', $pageCount, $o['c']);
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
        $dataJson->status = $status;
        $dataJson->message = $message;
        $dataJson->data = $data;

        echo json_encode($dataJson, $option ?? 0);
    }

    /**
     * Fast path: build an XLSX directly from a 2-D array (no HTML parsing).
     * Prefer this over xlsFile() for data-only exports.
     */
    protected function xlsFromArray(array $rows, ?string $filename = null): void
    {
        $fileName = $this->safeFileName($filename ?? (string) BANTINGAN_ACTION_NAME);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($rows, null, 'A1', true);

        $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
        if (!headers_sent()) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $fileName . '.xlsx"');
            header('Cache-Control: max-age=0');
        }
        $writer->save('php://output');
        $spreadsheet->disconnectWorksheets();
        exit;
    }

    // file xls download (HTML view path — slower; prefer xlsFromArray for data)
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

        // Open-redirect guard: allow relative paths, same-host URLs, or an
        // explicit allowlist in APPLICATION_SETTINGS['TrustedRedirectHosts'].
        $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
            ? APPLICATION_SETTINGS
            : [];
        $allowedHosts = isset($appSettings['TrustedRedirectHosts']) && is_array($appSettings['TrustedRedirectHosts'])
            ? $appSettings['TrustedRedirectHosts']
            : [];

        $parts = parse_url($url);
        $targetHost = isset($parts['host']) ? strtolower((string) $parts['host']) : null;

        if ($targetHost === null) {
            // Relative path (starts with / or no host) — same-origin by definition.
            if ($url !== '' && $url[0] !== '/' && preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) === 1) {
                throw new \InvalidArgumentException('Invalid redirect URL.');
            }
        } else {
            $currentHost = strtolower((string) preg_replace(
                '/:\d+$/',
                '',
                (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost')
            ));
            $isSameHost = $targetHost === $currentHost;
            $isAllowed = in_array($targetHost, $allowedHosts, true);
            if (!$isSameHost && !$isAllowed) {
                throw new \InvalidArgumentException('Redirect host not allowed.');
            }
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
