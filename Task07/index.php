<?php

declare(strict_types=1);

$dbPath = __DIR__ . '/car_wash.db';
$errorMessage = null;
$validationError = null;
$employees = [];
$completedWorks = [];
$selectedEmployeeId = null;

function escape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function connectDatabase(string $dbPath): PDO
{
    if (!is_file($dbPath)) {
        throw new RuntimeException("Файл базы данных не найден: {$dbPath}. Создайте его командой: sqlite3 car_wash.db < db_init.sql");
    }

    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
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

try {
    $pdo = connectDatabase($dbPath);
    $employees = fetchEmployees($pdo);
    $validEmployeeIds = array_map(static fn(array $row): int => (int)$row['id'], $employees);

    $rawEmployeeId = isset($_GET['employee_id']) && is_string($_GET['employee_id'])
        ? trim($_GET['employee_id'])
        : '';

    if ($rawEmployeeId !== '') {
        if (!ctype_digit($rawEmployeeId)) {
            $validationError = 'Указан некорректный номер мастера.';
        } else {
            $candidateId = (int)$rawEmployeeId;
            if (!in_array($candidateId, $validEmployeeIds, true)) {
                $validationError = "Мастера с номером {$candidateId} нет в базе данных.";
            } else {
                $selectedEmployeeId = $candidateId;
            }
        }
    }

    if ($validationError === null) {
        $completedWorks = fetchCompletedWorks($pdo, $selectedEmployeeId);
    }
} catch (Throwable $e) {
    $errorMessage = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Услуги мастеров — Автомойка</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif;
            margin: 32px auto;
            max-width: 960px;
            padding: 0 16px;
            color: #1f2937;
            background: #f9fafb;
        }
        h1 {
            margin-bottom: 16px;
            font-size: 24px;
        }
        .filter-form {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
            margin-bottom: 20px;
            padding: 14px 16px;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
        }
        select, button {
            padding: 7px 12px;
            font-size: 14px;
            border-radius: 6px;
            border: 1px solid #d1d5db;
        }
        button {
            background: #2563eb;
            color: #ffffff;
            border-color: #2563eb;
            cursor: pointer;
        }
        button:hover {
            background: #1d4ed8;
        }
        .alert {
            padding: 12px 14px;
            border-radius: 6px;
            margin-bottom: 16px;
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            overflow: hidden;
        }
        th, td {
            padding: 10px 12px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            font-size: 14px;
        }
        th {
            background: #f3f4f6;
            font-weight: 600;
        }
        tbody tr:last-child td {
            border-bottom: none;
        }
        tbody tr:hover {
            background: #f9fafb;
        }
        .numeric {
            text-align: right;
            white-space: nowrap;
        }
        .summary {
            margin-top: 12px;
            font-weight: 600;
            color: #374151;
        }
    </style>
</head>
<body>
    <h1>Список услуг, оказанных мастерами</h1>

    <?php if ($errorMessage !== null): ?>
        <div class="alert">
            Ошибка загрузки данных: <?= escape($errorMessage) ?>
        </div>
    <?php else: ?>
        <form class="filter-form" method="get" action="">
            <label for="employee_id">Мастер:</label>
            <select name="employee_id" id="employee_id">
                <option value="">Все мастера</option>
                <?php foreach ($employees as $employee): ?>
                    <?php $empId = (int)$employee['id']; ?>
                    <option value="<?= escape($empId) ?>"<?= ($selectedEmployeeId === $empId) ? ' selected' : '' ?>>
                        <?= escape($empId) ?> — <?= escape($employee['full_name']) ?><?= $employee['termination_date'] !== null ? ' (уволен)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Показать</button>
        </form>

        <?php if ($validationError !== null): ?>
            <div class="alert">
                <?= escape($validationError) ?>
            </div>
        <?php elseif (count($completedWorks) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th class="numeric">Номер мастера</th>
                        <th>ФИО</th>
                        <th>Дата работы</th>
                        <th>Услуга</th>
                        <th class="numeric">Стоимость</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($completedWorks as $row): ?>
                        <tr>
                            <td class="numeric"><?= escape($row['employee_id']) ?></td>
                            <td><?= escape($row['full_name']) ?></td>
                            <td><?= escape($row['work_date']) ?></td>
                            <td><?= escape($row['service_name']) ?></td>
                            <td class="numeric"><?= escape(number_format((float)$row['actual_price'], 2, '.', ' ')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="summary">Всего записей: <?= escape(count($completedWorks)) ?></p>
        <?php else: ?>
            <p>Оказанных услуг по выбранному фильтру не найдено.</p>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>