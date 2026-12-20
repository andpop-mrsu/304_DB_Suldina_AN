<?php

declare(strict_types=1);

function getDatabase(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dataDir = dirname(__DIR__) . '/data';
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0777, true);
    }

    $dbPath = $dataDir . '/car_wash.db';
    $initSqlPath = $dataDir . '/db_init.sql';

    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $tableExists = (int)$pdo->query(
        "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'employees'"
    )->fetchColumn();

    if ($tableExists === 0 && is_file($initSqlPath)) {
        $sql = file_get_contents($initSqlPath);
        if ($sql !== false) {
            $pdo->exec($sql);
        }
    }

    return $pdo;
}

function escape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirectTo(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function parsePositiveInt(mixed $value): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $str = trim((string)$value);
    if ($str === '' || !ctype_digit($str)) {
        return null;
    }
    $num = (int)$str;
    return $num > 0 ? $num : null;
}

function findEmployeeById(PDO $pdo, int $employeeId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM employees WHERE id = :id');
    $stmt->execute([':id' => $employeeId]);
    $row = $stmt->fetch();
    return $row !== false ? $row : null;
}

function isValidDate(string $date): bool
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function isValidTime(string $time): bool
{
    $dt = DateTimeImmutable::createFromFormat('H:i', $time);
    return $dt !== false && $dt->format('H:i') === $time;
}

function formatMoney(float|int|string $amount): string
{
    return number_format((float)$amount, 2, '.', ' ') . ' ₽';
}
