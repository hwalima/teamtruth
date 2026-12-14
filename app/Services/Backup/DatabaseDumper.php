<?php

namespace App\Services\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * Writes the whole database to one .sql file that can be imported with
 * `mysql` or phpMyAdmin. mysqldump is used when the host allows it; otherwise
 * each table is written from PHP (structure, then its rows in batches).
 */
class DatabaseDumper
{
    private const BATCH = 200;

    /** @return array{method: string, tables: array<int, string>} */
    public function dump(string $path, ?Connection $connection = null): array
    {
        $connection ??= DB::connection();
        $tables = $this->tables($connection);

        if ($connection->getDriverName() === 'mysql' && config('backup.mysqldump') && $this->mysqldump($connection, $path)) {
            return ['method' => 'mysqldump', 'tables' => $tables];
        }

        $this->phpDump($connection, $tables, $path);

        return ['method' => 'php', 'tables' => $tables];
    }

    /** @return array<int, string> */
    public function tables(Connection $connection): array
    {
        $rows = match ($connection->getDriverName()) {
            'mysql', 'mariadb' => array_map(fn ($row) => array_values((array) $row)[0], $connection->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")),
            'sqlite' => array_map(fn ($row) => $row->name, $connection->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")),
            default => throw new RuntimeException('Backups support MySQL and SQLite only.'),
        };
        sort($rows);

        return array_values($rows);
    }

    private function mysqldump(Connection $connection, string $path): bool
    {
        $config = $connection->getConfig();
        $command = [
            (string) config('backup.mysqldump'),
            '--single-transaction', '--quick', '--no-tablespaces', '--routines', '--triggers',
            '--default-character-set=utf8mb4',
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? 3306),
            '--user='.($config['username'] ?? ''),
            '--result-file='.$path,
            (string) $config['database'],
        ];

        try {
            // The password goes in the environment, never on the command line.
            $result = Process::timeout(3600)->env(['MYSQL_PWD' => (string) ($config['password'] ?? '')])->run($command);
        } catch (Throwable) {
            return false;
        }

        if (! $result->successful() || ! is_file($path) || filesize($path) === 0) {
            @unlink($path);

            return false;
        }

        // A finished dump ends with "-- Dump completed".
        $handle = fopen($path, 'r');
        fseek($handle, max(0, filesize($path) - 200));
        $tail = (string) fread($handle, 200);
        fclose($handle);

        if (! str_contains($tail, 'Dump completed')) {
            @unlink($path);

            return false;
        }

        return true;
    }

    /** @param array<int, string> $tables */
    private function phpDump(Connection $connection, array $tables, string $path): void
    {
        $mysql = $connection->getDriverName() !== 'sqlite';
        $pdo = $connection->getPdo();
        $wrap = fn (string $name): string => $mysql ? '`'.str_replace('`', '``', $name).'`' : '"'.str_replace('"', '""', $name).'"';

        $out = fopen($path, 'w');
        if ($out === false) {
            throw new RuntimeException("Cannot write {$path}.");
        }

        fwrite($out, '-- Database backup written '.now()->toDateTimeString()." (PHP dump)\n");
        if ($mysql) {
            fwrite($out, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n");
        } else {
            fwrite($out, "PRAGMA foreign_keys = OFF;\n");
        }

        foreach ($tables as $table) {
            $create = $mysql
                ? (array) $connection->selectOne('SHOW CREATE TABLE '.$wrap($table))
                : ['Create Table' => $connection->selectOne('SELECT sql FROM sqlite_master WHERE type = ? AND name = ?', ['table', $table])->sql];

            fwrite($out, "\n-- Table {$table}\nDROP TABLE IF EXISTS {$wrap($table)};\n".($create['Create Table'] ?? array_values($create)[1]).";\n");

            $columns = null;
            $batch = [];
            $flush = function () use (&$batch, &$columns, $out, $table, $wrap): void {
                if ($batch === []) {
                    return;
                }
                fwrite($out, 'INSERT INTO '.$wrap($table).' ('.implode(', ', array_map($wrap, $columns)).") VALUES\n".implode(",\n", $batch).";\n");
                $batch = [];
            };

            $query = $connection->table($table);
            $rows = in_array('id', $connection->getSchemaBuilder()->getColumnListing($table), true)
                ? $query->lazyById(1000)
                : $query->cursor();

            foreach ($rows as $row) {
                $row = (array) $row;
                $columns ??= array_keys($row);
                $batch[] = '('.implode(', ', array_map(fn ($value): string => match (true) {
                    $value === null => 'NULL',
                    is_bool($value) => $value ? '1' : '0',
                    is_int($value), is_float($value) => (string) $value,
                    default => $pdo->quote((string) $value),
                }, $row)).')';
                if (count($batch) >= self::BATCH) {
                    $flush();
                }
            }
            $flush();
        }

        fwrite($out, $mysql ? "\nSET FOREIGN_KEY_CHECKS = 1;\n" : "\nPRAGMA foreign_keys = ON;\n");
        fwrite($out, "-- Dump completed\n");
        fclose($out);
    }
}
