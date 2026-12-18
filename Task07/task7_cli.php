<?php

declare(strict_types=1);

$dbPath = __DIR__ . '/car_wash.db';

function connectDatabase(string $dbPath): PDO
{
    if (!is_file($dbPath)) {
        fwrite(STDERR, "Ошибка: файл базы данных не найден по пути {$dbPath}\n");
        fwrite(STDERR, "Создайте его командой: sqlite3 car_wash.db < db_init.sql\n");
        exit(1);
    }

    try {
        $pdo = new PDO('sqlite:' . $dbPath);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    } catch (PDOException $e) {
        fwrite(STDERR, "Ошибка подключения к БД: " . $e->getMessage() . "\n");
        exit(1);
    }
}

function textLength(string $text): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($text, 'UTF-8');
    }

    $count = preg_match_all('/./us', $text);
    return $count !== false ? $count : strlen($text);
}

function padText(string $text, int $width, string $align = 'left'): string
{
    $padding = max(0, $width - textLength($text));
    if ($align === 'right') {
        return str_repeat(' ', $padding) . $text;
    }

    return $text . str_repeat(' ', $padding);
}

function buildBorder(array $widths, string $left, string $mid, string $right, string $fill = '─'): string
{
    $segments = [];
    foreach ($widths as $width) {
        $segments[] = str_repeat($fill, $width + 2);
    }

    return $left . implode($mid, $segments) . $right . "\n";
}

function renderTable(array $headers, array $rows, array $alignments): void
{
    $widths = [];
    foreach ($headers as $index => $header) {
        $widths[$index] = textLength($header);
    }

    foreach ($rows as $row) {
        foreach ($row as $index => $cell) {
            $cellLength = textLength((string)$cell);
            if ($cellLength > $widths[$index]) {
                $widths[$index] = $cellLength;
            }
        }
    }

    echo buildBorder($widths, '┌', '┬', '┐');

    $headerCells = [];
    foreach ($headers as $index => $header) {
        $headerCells[] = ' ' . padText($header, $widths[$index], 'left') . ' ';
    }
    echo '│' . implode('│', $headerCells) . "│\n";

    echo buildBorder($widths, '├', '┼', '┤');

    foreach ($rows as $row) {
        $lineCells = [];
        foreach ($row as $index => $cell) {
            $align = $alignments[$index] ?? 'left';
            $lineCells[] = ' ' . padText((string)$cell, $widths[$index], $align) . ' ';
        }
        echo '│' . implode('│', $lineCells) . "│\n";
    }

    echo buildBorder($widths, '└', '┴', '┘');
}

function fetchEmployees(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT id, full_name, termination_date FROM employees ORDER BY full_name, id'
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

function fetchCompletedWorks(PDO $pdo, ?int $employeeId): array
{
    $sql = '
        SELECT
            e.id AS employee_id,
            e.full_name,
            w.work_date,
            s.name AS service_name,
            w.actual_price
        FROM works w
        INNER JOIN employees e ON w.employee_id = e.id
        INNER JOIN services s ON w.service_id = s.id
    ';

    $params = [];
    if ($employeeId !== null) {
        $sql .= ' WHERE e.id = :employee_id';
        $params[':employee_id'] = $employeeId;
    }

    $sql .= ' ORDER BY e.full_name, w.work_date, w.id';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

$pdo = connectDatabase($dbPath);
$employees = fetchEmployees($pdo);

if (empty($employees)) {
    echo "В базе данных нет мастеров.\n";
    exit(0);
}

$validEmployeeIds = [];
echo "Список мастеров:\n";
foreach ($employees as $employee) {
    $id = (int)$employee['id'];
    $validEmployeeIds[] = $id;
    $statusNote = $employee['termination_date'] !== null ? ' (уволен)' : '';
    echo "  {$id} — {$employee['full_name']}{$statusNote}\n";
}

echo "\nВведите номер мастера (или нажмите Enter для вывода всех): ";
$rawInput = fgets(STDIN);
$input = $rawInput !== false ? trim($rawInput) : '';

$selectedEmployeeId = null;
if ($input !== '') {
    if (!ctype_digit($input)) {
        fwrite(STDERR, "Ошибка: номер мастера должен быть целым положительным числом.\n");
        exit(1);
    }

    $candidateId = (int)$input;
    if (!in_array($candidateId, $validEmployeeIds, true)) {
        fwrite(STDERR, "Ошибка: мастера с номером {$candidateId} нет в базе данных.\n");
        exit(1);
    }

    $selectedEmployeeId = $candidateId;
}

$records = fetchCompletedWorks($pdo, $selectedEmployeeId);

if (empty($records)) {
    echo "\nПо выбранному запросу оказанных услуг не найдено.\n";
    exit(0);
}

$headers = ['Номер мастера', 'ФИО', 'Дата работы', 'Услуга', 'Стоимость'];
$alignments = ['right', 'left', 'left', 'left', 'right'];
$tableRows = [];

foreach ($records as $record) {
    $tableRows[] = [
        (string)$record['employee_id'],
        (string)$record['full_name'],
        (string)$record['work_date'],
        (string)$record['service_name'],
        number_format((float)$record['actual_price'], 2, '.', ' '),
    ];
}

echo "\n";
renderTable($headers, $tableRows, $alignments);
echo "\nВсего записей: " . count($tableRows) . "\n";