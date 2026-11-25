<?php

namespace App\Database;

use Illuminate\Database\MySqlConnection;

/**
 * MotoTrack: MySQL connection for a web server that reads from its own copy of the main database
 * (DB_READ_HOST in .env, see config/database.php).
 *
 * Laravel asks "does this table / column exist?" (Schema::hasTable, hasColumn, getColumnListing) with an
 * information_schema query that names the MAIN database (DB_HOST / web_database), but it would run it on the read
 * connection - the local copy, whose database names can differ. Those questions therefore go to the main database;
 * everything else is unchanged. Without a read connection (DB_READ_HOST not set) this class changes nothing.
 */
class ReadCopyMySqlConnection extends MySqlConnection
{
    public function select($query, $bindings = [], $useReadPdo = true)
    {
        if ($useReadPdo && $this->readPdo !== null && stripos((string) $query, 'information_schema') !== false) {
            $useReadPdo = false;
        }

        return parent::select($query, $bindings, $useReadPdo);
    }
}
