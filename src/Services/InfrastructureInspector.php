<?php

namespace Ahinest\LaravelPermissionManager\Services;

use Ahinest\LaravelPermissionManager\Support\Models;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

/**
 * Diagnostica tablas, motores y coordinación sin reparar automáticamente el esquema.
 */
class InfrastructureInspector
{
    /**
     * Devuelve errores de tablas ausentes, motores no InnoDB y fila de coordinación inexistente.
     *
     * Incluye tablas Spatie, usuario, extensión y tablas declaradas por anfitrión/auditoría.
     * No repara el esquema ni verifica cada columna o restricción posible; errores de
     * configuración o del adaptador pueden propagarse como excepciones.
     */
    public function inspect(): array
    {
        $connection = DB::connection();
        $auditTables = app(AuthorityAuditTrail::class)->store($connection)?->tables() ?? [];
        $tables = array_unique([
            Models::user()->getModel()->getTable(),
            ...array_values(config('permission.table_names')),
            'lpm_delegation_policies', 'lpm_policy_permission', 'lpm_write_locks', 'lpm_schema_columns',
            ...config('permission-manager.transaction_tables', []),
            ...$auditTables,
        ]);
        $mysql = in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
        $metadata = $this->tableMetadata($connection, $tables);
        $errors = [];
        foreach ($tables as $table) {
            $exists = $metadata === null ? Schema::hasTable($table) : isset($metadata[$table]);
            if (! $exists) {
                $errors[] = 'Missing table: '.$table;

                continue;
            }
            if ($mysql) {
                $innodb = $metadata[$table] ?? $this->isInnoDB($connection->selectOne(
                    'SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
                    [$connection->getDatabaseName(), $connection->getTablePrefix().$table]
                ));
                if (! $innodb) {
                    $errors[] = 'InnoDB required: '.$table;
                }
            }
        }
        $hasLockTable = $metadata === null ? Schema::hasTable('lpm_write_locks') : isset($metadata['lpm_write_locks']);
        if ($hasLockTable && ! $connection->table('lpm_write_locks')->where('id', 1)->exists()) {
            $errors[] = 'Missing coordination row.';
        }

        return $errors;
    }

    /**
     * Indexa solo tablas comprobadas en esta inspección, por su nombre lógico.
     * Devuelve null para conservar la resolución individual de Laravel cuando
     * hay esquemas explícitos, PDO separados o un controlador sin optimizar.
     *
     * @return array<string, bool>|null Solo tablas presentes. El valor indica si el motor es compatible.
     */
    private function tableMetadata(Connection $connection, array $tables): ?array
    {
        $driver = $connection->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true) || $connection->getRawReadPdo() !== null) {
            return null;
        }

        $names = [];
        foreach ($tables as $table) {
            if (! is_string($table) || str_contains($table, '.')) {
                return null;
            }
            $names[$table] = $connection->getTablePrefix().$table;
        }

        $metadata = [];
        // Mantiene cada consulta por debajo del límite clásico de parámetros de SQLite.
        foreach (array_chunk($names, 500, true) as $batch) {
            $placeholders = implode(', ', array_fill(0, count($batch), '?'));
            if ($driver === 'sqlite') {
                $rows = $connection->select(
                    "SELECT name FROM main.sqlite_master WHERE type = 'table' AND name IN ($placeholders)",
                    array_values($batch)
                );
                $checked = array_fill_keys(array_column($rows, 'name'), true);
            } else {
                $database = $connection->getDatabaseName();
                [$active, $checked] = $this->mysqlTables($connection, $database, $batch, $placeholders);
                $active ??= $connection->scalar('SELECT SCHEMA()');
                // Laravel resuelve los nombres sin calificar en el esquema activo, incluso tras USE.
                if ($active !== $database) {
                    $configured = $checked;
                    [, $checked] = $this->mysqlTables($connection, $active, $batch, $placeholders);
                    foreach ($checked as $name => $innodb) {
                        $checked[$name] = $innodb && ($configured[$name] ?? false);
                    }
                }
            }
            foreach ($batch as $table => $name) {
                if (isset($checked[$name])) {
                    $metadata[$table] = $checked[$name];
                }
            }
        }

        return $metadata;
    }

    /**
     * Resuelve cada nombre físico en un único esquema. Solo una comparación del
     * servidor puede acreditar una coincidencia con distinta capitalización.
     *
     * @return array{?string, array<string, bool>} Esquema activo observado y compatibilidad por nombre físico.
     */
    private function mysqlTables(Connection $connection, ?string $schema, array $names, string $placeholders): array
    {
        $sql = "SELECT TABLE_NAME AS name, ENGINE AS engine, SCHEMA() AS active_schema, @@lower_case_table_names AS name_mode
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = ? AND TABLE_TYPE IN ('BASE TABLE', 'SYSTEM VERSIONED') AND TABLE_NAME";
        $rows = $connection->select("$sql IN ($placeholders)", [$schema, ...array_values($names)]);
        if ($rows === []) {
            return [null, []];
        }

        $byName = array_column($rows, null, 'name');
        $lowercase = (int) $rows[0]->name_mode === 1;
        $tables = [];
        foreach ($names as $name) {
            $row = $byName[$name] ?? null;
            // En modo 1 el catálogo ya almacena los identificadores ASCII en minúsculas.
            if (! $row && (! $lowercase || ! preg_match('/^[a-z0-9_]+$/D', $name))) {
                $row = $connection->selectOne("$sql = ?", [$schema, $name]);
            }
            if ($row) {
                $tables[$name] = $this->isInnoDB($row);
            }
        }

        return [$rows[0]->active_schema, $tables];
    }

    /**
     * Exige que el catálogo confirme InnoDB incluso si falta la fila o el motor.
     */
    private function isInnoDB(?object $row): bool
    {
        return strtolower($row->engine ?? '') === 'innodb';
    }

    /**
     * Rechaza la operación si el diagnóstico encuentra infraestructura incompatible.
     *
     * @throws LogicException Si inspect informa uno o varios errores.
     */
    public function assertReady(): void
    {
        $errors = $this->inspect();
        if ($errors) {
            throw new LogicException(implode(' ', $errors));
        }
    }
}
