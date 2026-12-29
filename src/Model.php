<?php
declare(strict_types=1);
namespace Bantingan;
/*      
    This is the application database ORM handler

    Bantingan Framework v4
    Copyright (C) 2023 by Susilo Nurcahyo
    susilonurcahyo@gmail.com

    Some library are copyright to their respective owners.

    We use and love RedbeanPHP
    https://www.redbeanphp.com
    https://github.com/gabordemooij/redbean

    Bantingan Framework is free, open source, and GPL friendly. You can use it for commercial projects, open source projects, or really almost whatever you want.   

    This application is provided to you "as is" without warranty of any kind, either express or implied, including, but not limited to, the implied warranties of merchantability, fitness for a particular purpose or non-infringement.
*/
use \RedBeanPHP\R as R;

class Model extends \RedBeanPHP\SimpleModel
{
    public ?string $selectedDB = null;
    public ?string $dbType = null;

    public ?string $tablename = null;

    public function __construct(?string $_tablename = null)
    {
        $classpath = explode('\\', static::class);
        $tableName = end($classpath);

        $this->tablename = isset($_tablename) ? $_tablename : lcfirst(str_replace('Model', '', (string) $tableName));
        if ($this->tablename == 'Base') {
            $this->tablename = null;
        }

        if (!defined('DATABASE_SETTINGS') || !is_array(DATABASE_SETTINGS)) {
            throw new \RuntimeException('DATABASE_SETTINGS is not configured.');
        }

        // need to check if redbeans already started
        if (!isset($GLOBALS['redbeans'])) {
            // Freeze the schema by default: fluid mode (false) lets RedBean
            // ALTER tables at runtime, which is dangerous in production.
            // Set RedBeanPHP_Freeze=false explicitly for local development.
            $dbfreeze = APPLICATION_SETTINGS['RedBeanPHP_Freeze'] ?? true;
            foreach (DATABASE_SETTINGS as $key => $dbsettings) {
                if (!is_array($dbsettings) || !isset($dbsettings['type'], $dbsettings['server'])) {
                    throw new \RuntimeException("Invalid database settings for connection '{$key}'.");
                }
                // check if no existing key
                if (!isset(R::$toolboxes[$key])) {
                    if ($dbsettings['type'] == 'sqlite') {
                        R::addDatabase(
                            (string) $key,
                            $dbsettings['type'] . ':' . $dbsettings['server'],
                            $dbsettings['user'] ?? null,
                            $dbsettings['password'] ?? null,
                            (bool) $dbfreeze
                        );
                    } elseif ($dbsettings['type'] == 'postgresql' || $dbsettings['type'] == 'mysql') {
                        R::addDatabase(
                            (string) $key,
                            $dbsettings['type'] . ':host=' . $dbsettings['server'] . ';dbname=' . ($dbsettings['database'] ?? ''),
                            $dbsettings['user'] ?? null,
                            $dbsettings['password'] ?? null,
                            (bool) $dbfreeze
                        );
                    } elseif ($dbsettings['type'] == 'sqlsrv') {
                        R::addDatabase(
                            (string) $key,
                            $dbsettings['type'] . ':Server=' . $dbsettings['server'] . ';Database=' . ($dbsettings['database'] ?? ''),
                            $dbsettings['user'] ?? null,
                            $dbsettings['password'] ?? null,
                            (bool) $dbfreeze
                        );
                    } else {
                        R::addDatabase(
                            (string) $key,
                            $dbsettings['type'] . ':host=' . $dbsettings['server'] . ';dbname=' . ($dbsettings['database'] ?? ''),
                            $dbsettings['user'] ?? null,
                            $dbsettings['password'] ?? null,
                            (bool) $dbfreeze
                        );
                    }
                }
            }

            $GLOBALS['redbeans'] = true;

            $this->setConnection();
        }
    }

    public function __call(string $method, array $arguments): mixed
    {
        if (method_exists($this, $method)) {
            $this->setConnection();
            return $this->$method(...$arguments);
        }
        throw new \BadMethodCallException("Unknown model method: {$method}");
    }

    private function setConnection(?string $selectedDB = null): void
    {
        if (!isset($this->selectedDB)) {
            $this->selectedDB = 'default';
        }
        $name = $selectedDB ?? $this->selectedDB;
        if (!is_array(DATABASE_SETTINGS) || !array_key_exists($name, DATABASE_SETTINGS)) {
            throw new \InvalidArgumentException("Unknown database connection: '{$name}'.");
        }
        $this->dbType = DATABASE_SETTINGS[$name]['type'] ?? null;
        R::selectDatabase($name);
    }

    /**
     * Closes the RedBean connection without instantiating a dummy model.
     */
    public static function closeConnections(): void
    {
        R::close();
    }

    /**
     * Table names end up interpolated into raw SQL, so only plain
     * identifiers are accepted (blocks SQL injection via the constructor).
     */
    private function assertSafeTableName(?string $tablename): string
    {
        $tablename = $tablename ?? $this->tablename;
        if (!is_string($tablename) || preg_match('/^[A-Za-z0-9_]+$/', $tablename) !== 1) {
            throw new \Exception('Cannot create object, table name is unknown.', 50);
        }
        return $tablename;
    }

    private function close()
    {
        return R::close();
    }

    private function load(int|string $id, ?string $tablename = null)
    {
        $tablename = $this->assertSafeTableName($tablename);
        return R::load(strtolower($tablename), $id);
    }

    private function create(?string $tablename = null)
    {
        $tablename = $this->assertSafeTableName($tablename);
        return R::dispense(strtolower($tablename));
    }

    private function loadOrCreate(int|string $id, ?string $tablename = null)
    {
        $tablename = $this->assertSafeTableName($tablename);
        $redbeans = R::load(strtolower($tablename), $id);

        if (!isset($redbeans)) {
            $redbeans = R::dispense(strtolower($tablename));
        }
        return $redbeans;
    }

    private function find(string $parameter, array $parameterarray, ?string $tablename = null)
    {
        $tablename = $this->assertSafeTableName($tablename);
        return R::findOne($tablename, $parameter, $parameterarray);
    }

    private function findAll(string $parameter, array $parameterarray, ?string $tablename = null)
    {
        $tablename = $this->assertSafeTableName($tablename);
        return R::findAll($tablename, $parameter, $parameterarray);
    }

    private function findLike(array $parameterarray, ?string $tablename = null)
    {
        $tablename = $this->assertSafeTableName($tablename);
        return R::findLike($tablename, $parameterarray);
    }

    private function findOrCreate(array $parameterarray, ?string $tablename = null)
    {
        $tablename = $this->assertSafeTableName($tablename);
        return R::findOrCreate($tablename, $parameterarray);
    }

    private function findOneOrCreate(array $parameterarray, ?string $tablename = null)
    {
        $tablename = $this->assertSafeTableName($tablename);
        $redbeans = null;
        if (count($parameterarray) > 0) {
            $keys = [];
            $values = [];
            foreach ($parameterarray as $key => $value) {
                // Column names become raw SQL identifiers — allowlist only.
                if (preg_match('/^[A-Za-z0-9_]+$/', (string) $key) !== 1) {
                    throw new \InvalidArgumentException('Invalid column name in find condition.');
                }
                $keys[] = $key . ' = ?';
                $values[] = $value;
            }
            $keystring = implode(' and ', $keys);
            $redbeans = $this->find($keystring, $values, $tablename);
        }
        if ($redbeans == null) {
            $redbeans = $this->create($tablename);
        }
        return $redbeans;
    }

    private function save($redbeansdata = null)
    {
        if (isset($redbeansdata)) {
            return R::store($redbeansdata);
        }
        throw new \Exception('Cannot save data, object is empty.', 50);
    }

    private function saveAll($redbeansdata = null)
    {
        if (isset($redbeansdata)) {
            return R::storeAll($redbeansdata);
        }
        throw new \Exception('Cannot save data, object is empty.', 50);
    }

    private function trash($redbeansdata = null)
    {
        if (isset($redbeansdata)) {
            return R::trash($redbeansdata);
        }
        throw new \Exception('Cannot delete data, object is empty.', 50);
    }

    private function trashAll($redbeansdata = null)
    {
        if (isset($redbeansdata)) {
            return R::trashAll($redbeansdata);
        }
        throw new \Exception('Cannot delete data, object is empty.', 50);
    }

    private function getAll(?string $query = null, ?array $parameter = null)
    {
        if (isset($this->tablename)) {
            try {
                if (!isset($query)) {
                    $tablename = $this->assertSafeTableName(null);
                    // limit protection
                    $limit = '';
                    $appSettings = defined('APPLICATION_SETTINGS') && is_array(APPLICATION_SETTINGS)
                        ? APPLICATION_SETTINGS
                        : [];
                    if (isset($appSettings['RedBeanPHP_Rowlimit'])) {
                        if ((int) $appSettings['RedBeanPHP_Rowlimit'] > 0) {
                            // config limit
                            $limit = $this->dbType == 'postgresql' ? 'limit ' . (int) $appSettings['RedBeanPHP_Rowlimit'] : 'limit 0,' . (int) $appSettings['RedBeanPHP_Rowlimit'];
                        } elseif ((int) $appSettings['RedBeanPHP_Rowlimit'] == -1) {
                            // unlimited
                            $limit = '';
                        } else {
                            // default limit
                            $limit = $this->dbType == 'postgresql' ? 'limit 1000' : 'limit 0,1000';
                        }
                    } else {
                        $limit = $this->dbType == 'postgresql' ? 'limit 1000' : 'limit 0,1000';
                    }

                    $query = 'select * from ' . $tablename . ' ' . $limit;
                }
                    // NOTE: always use bound $parameter bindings here; never
                    // interpolate variables into $query (SQL injection).
                    return isset($parameter) ? R::getAll($query, $parameter) : R::getAll($query);
                } catch (\Throwable $err) {
                    error_log('[Model:getAll] ' . $err->getMessage());
                    throw new \Exception('Database operation failed.', 50);
                }
        }

        throw new \Exception('Cannot get object, table name is unknown.', 50);
    }

    private function getRow(string $query, ?array $parameter = null)
    {
        try {
            return isset($parameter) ? R::getRow($query, $parameter) : R::getRow($query);
        } catch (\Throwable $err) {
            error_log('[Model:getRow] ' . $err->getMessage());
            throw new \Exception('Database operation failed.', 50);
        }
    }

    private function getCell(string $query, ?array $parameter = null)
    {
        try {
            return isset($parameter) ? R::getCell($query, $parameter) : R::getCell($query);
        } catch (\Throwable $err) {
            error_log('[Model:getCell] ' . $err->getMessage());
            throw new \Exception('Database operation failed.', 50);
        }
    }

    private function execSql(string $query, ?array $parameter = null)
    {
        try {
            return isset($parameter) ? R::exec($query, $parameter) : R::exec($query);
        } catch (\Throwable $err) {
            error_log('[Model:execSql] ' . $err->getMessage());
            throw new \Exception('Database operation failed.', 50);
        }
    }

    private function getRowWithId(int|string $id)
    {
        if (isset($this->tablename)) {
            $tablename = $this->assertSafeTableName(null);
            return R::getRow("select * from {$tablename} where id = ?", [$id]);
        }
        throw new \Exception('Cannot load data, table name is unknown.', 50);
    }

    private function inspect(?string $tablename = null)
    {
        $tablename = $this->assertSafeTableName($tablename);
        return R::inspect(strtolower($tablename));
    }

    /**
     * Copies request data onto a bean. Pass $allowedFields to whitelist
     * mass assignment; `id` is never overwritten.
     *
     * SECURITY: $allowedFields is required — with no whitelist every key
     * in $newdata (e.g. privilege flags from a request) would be copied.
     *
     * @param object $olddata RedBean bean
     * @param array|object $newdata
     * @param list<string> $allowedFields
     */
    private function updateModel(object $olddata, array|object $newdata, array $allowedFields): object
    {
        foreach ($newdata as $key => $value) {
            if ($key === 'id' || $key === '_type') {
                continue;
            }
            if (!in_array((string) $key, $allowedFields, true)) {
                continue;
            }
            $olddata->$key = $value;
        }

        return $olddata;
    }

    private function import(array $array)
    {
        return R::import($array);
    }

    private function export($bean)
    {
        return R::export($bean);
    }

    private function exportAll($listbean)
    {
        return R::exportAll($listbean);
    }

    private function transaction(\Closure $function)
    {
        return R::transaction($function);
    }

    private function beginTrans()
    {
        R::begin();
    }

    private function commitTrans()
    {
        R::commit();
    }

    private function rollbackTrans()
    {
        R::rollback();
    }

    private function changedColumns($data)
    {
        $changedcolumn = [];
        foreach ($data as $columnname => $columnvalue) {
            if (is_object($data) && method_exists($data, 'hasChanged') && $data->hasChanged($columnname)) {
                $oldvalue = $data->old($columnname);
                $changedcolumn[$columnname] = [
                    'from' => $oldvalue,
                    'to' => $columnvalue,
                ];
            }
        }
        return $changedcolumn;
    }
}
