<?php

namespace App\Database;

use Illuminate\Database\MySqlConnection;

/**
 * MotoTrack: MySQL connection for a web server that reads from its own copy of the main database
 * (DB_READ_HOST in .env, see config/database.php).
 *
 * Laravel asks "does this table / column exist?" (Schema::hasTable, hasColumn, getColumnListing) with an
 * information_schema query that names the MAIN database (DB_HOST / web_database).
 *
 * During HTTP requests on a server with a local read replica whose schema name differs (e.g. mototrack_portal ->
 * gpswox_web), rewrite the schema name to the local replica's database and answer from the local read replica in
 * <5 ms instead of crossing the WAN to the main database. CLI / migrations / transactions / post-write requests
 * still query the main database directly.
 */
class ReadCopyMySqlConnection extends MySqlConnection
{
    public function select($query, $bindings = [], $useReadPdo = true)
    {
        if ($this->readPdo !== null && stripos((string) $query, 'information_schema') !== false) {
            $connName = $this->getConfig('name');
            $readDb = $connName ? config("database.connections.{$connName}.read.database") : null;

            if (
                $readDb
                && !app()->runningInConsole()
                && !$this->recordsModified
                && $this->transactions === 0
            ) {
                $useReadPdo = true;

                if ($readDb !== $this->database) {
                    foreach ($bindings as $k => $v) {
                        if ($v === $this->database) {
                            $bindings[$k] = $readDb;
                        }
                    }
                    $query = str_replace("'" . $this->database . "'", "'" . $readDb . "'", (string) $query);
                }
            } else {
                $useReadPdo = false;
            }
        }

        return parent::select($query, $bindings, $useReadPdo);
    }
}
