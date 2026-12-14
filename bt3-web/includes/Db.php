<?php

/**
 * Lớp truy cập CSDL mỏng bọc PDO.
 * - Luôn dùng prepared statement thật (không giả lập) và ném exception khi lỗi.
 * - Tham số truyền dạng mảng ['ten' => giá trị], tương ứng :ten trong câu SQL.
 *   Lưu ý: với prepared statement thật, mỗi tên tham số chỉ được dùng MỘT lần
 *   trong một câu SQL.
 */
final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = config('db');
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $c['host'],
                $c['port'],
                $c['name'],
                $c['charset']
            );
            // Đồng bộ múi giờ MySQL với PHP để CURDATE() trong view khớp với today() của PHP.
            $offset = (new DateTimeImmutable('now'))->format('P');
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, time_zone = '" . $offset . "'",
            ]);
        }
        return self::$pdo;
    }

    private static function run(string $sql, array $params): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        foreach ($params as $name => $value) {
            if (is_int($value) || is_bool($value)) {
                $type = PDO::PARAM_INT;
                $value = (int) $value;
            } elseif ($value === null) {
                $type = PDO::PARAM_NULL;
            } else {
                $type = PDO::PARAM_STR;
                $value = (string) $value;
            }
            $stmt->bindValue(':' . ltrim((string) $name, ':'), $value, $type);
        }
        $stmt->execute();
        return $stmt;
    }

    /** Nhiều dòng. */
    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /** Một dòng hoặc null. */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** Một giá trị (cột đầu của dòng đầu). */
    public static function val(string $sql, array $params = [])
    {
        $value = self::run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** INSERT/UPDATE/DELETE, trả về số dòng bị ảnh hưởng. */
    public static function exec(string $sql, array $params = []): int
    {
        return self::run($sql, $params)->rowCount();
    }

    /** INSERT và trả về id tự tăng. */
    public static function insert(string $sql, array $params = []): int
    {
        self::run($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    /** Chạy $fn trong một transaction; lỗi thì rollback rồi ném lại. */
    public static function transaction(callable $fn)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Mã lỗi MySQL của một PDOException (1062 trùng khóa, 1451/1452 khóa ngoại, 3819 CHECK...). */
    public static function errno(PDOException $e): int
    {
        return (int) ($e->errorInfo[1] ?? 0);
    }
}
