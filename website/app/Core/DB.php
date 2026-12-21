<?php
namespace App\Core;

use PDO;

/** Thin PDO wrapper. Values are always bound, never put into the SQL string. */
class DB
{
    private static ?PDO $pdo = null;
    private static int $depth = 0;

    public static function pdo(): PDO
    {
        if (!self::$pdo) {
            $c = $GLOBALS['config']['db'];
            self::$pdo = self::connect($c['host'], $c['port'], $c['name'], $c['user'], $c['pass']);
        }
        return self::$pdo;
    }

    public static function connect(string $host, $port, string $name, string $user, string $pass): PDO
    {
        $pdo = new PDO("mysql:host=$host;port=" . (int)$port . ";dbname=$name;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+05:30', sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
        return $pdo;
    }

    public static function use(PDO $pdo): void { self::$pdo = $pdo; }

    public static function run(string $sql, array $p = []): \PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        foreach (array_values($p) as $i => $v) {
            $st->bindValue($i + 1, is_bool($v) ? (int)$v : $v, is_int($v) || is_bool($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
        }
        $st->execute();
        return $st;
    }

    public static function all(string $sql, array $p = []): array { return self::run($sql, $p)->fetchAll(); }
    public static function row(string $sql, array $p = []): ?array { return self::run($sql, $p)->fetch() ?: null; }
    public static function val(string $sql, array $p = []) { return self::run($sql, $p)->fetchColumn(); }
    public static function col(string $sql, array $p = []): array { return self::run($sql, $p)->fetchAll(PDO::FETCH_COLUMN); }
    public static function pairs(string $sql, array $p = []): array { return self::run($sql, $p)->fetchAll(PDO::FETCH_KEY_PAIR); }

    private static function name(string $n): string
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $n)) { throw new \InvalidArgumentException('Bad column name'); }
        return "`$n`";
    }

    public static function insert(string $table, array $data): int
    {
        $cols = implode(',', array_map([self::class, 'name'], array_keys($data)));
        self::run('INSERT INTO ' . self::name($table) . " ($cols) VALUES (" . implode(',', array_fill(0, count($data), '?')) . ')', $data);
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $p = []): int
    {
        $set = implode(',', array_map(fn($c) => self::name($c) . '=?', array_keys($data)));
        return self::run('UPDATE ' . self::name($table) . " SET $set WHERE $where", array_merge(array_values($data), $p))->rowCount();
    }

    /** Runs $fn in a transaction. Nested calls join the outer one. */
    public static function tx(callable $fn)
    {
        if (self::$depth > 0) { return $fn(); }
        self::pdo()->beginTransaction();
        self::$depth++;
        try {
            $r = $fn();
            self::pdo()->commit();
            return $r;
        } catch (\Throwable $e) {
            if (self::pdo()->inTransaction()) { self::pdo()->rollBack(); }
            throw $e;
        } finally {
            self::$depth--;
        }
    }

    /** @return array{rows:array,total:int,page:int,pages:int} */
    public static function paginate(string $select, string $from, array $p, string $order, int $per = 20): array
    {
        $total = (int)self::val("SELECT COUNT(*) FROM $from", $p);
        $pages = max(1, (int)ceil($total / $per));
        $page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
        $rows = self::all("SELECT $select FROM $from ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), $p);
        return compact('rows', 'total', 'page', 'pages');
    }
}
