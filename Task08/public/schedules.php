<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

$errorMessage = null;
$flashMessage = null;
$employee = null;
$schedules = [];

$flashMap = [
    'created' => 'Смена добавлена в график.',
    'updated' => 'Смена обновлена.',
    'deleted' => 'Смена удалена из графика.',
];
if (isset($_GET['msg']) && is_string($_GET['msg']) && isset($flashMap[$_GET['msg']])) {
    $flashMessage = $flashMap[$_GET['msg']];
}

try {
    $pdo = getDatabase();
    $employeeId = parsePositiveInt($_GET['employee_id'] ?? null);
    if ($employeeId === null) {
        throw new RuntimeException('Не указан корректный ID мастера.');
    }

    $employee = findEmployeeById($pdo, $employeeId);
    if ($employee === null) {
        throw new RuntimeException("Мастер с ID {$employeeId} не найден.");
    }

    $stmt = $pdo->prepare(
        'SELECT id, work_date, start_time, end_time
         FROM schedules
         WHERE employee_id = :employee_id
         ORDER BY work_date, start_time, id'
    );
    $stmt->execute([':employee_id' => $employeeId]);
    $schedules = $stmt->fetchAll();
} catch (Throwable $e) {
    $errorMessage = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>График работы мастера</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <a class="back-link" href="index.php">← Назад к списку мастеров</a>

        <div class="page-header">
            <h1>
                График работы<?php if ($employee !== null): ?>: <?= escape($employee['full_name']) ?><?php endif; ?>
            </h1>
        </div>

        <?php if ($flashMessage !== null): ?>
            <div class="alert alert-success"><?= escape($flashMessage) ?></div>
        <?php endif; ?>

        <?php if ($errorMessage !== null): ?>
            <div class="alert alert-error"><?= escape($errorMessage) ?></div>
        <?php else: ?>
            <?php if (count($schedules) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th class="numeric">ID</th>
                            <th>Дата</th>
                            <th>Начало смены</th>
                            <th>Окончание смены</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($schedules as $shift): ?>
                            <?php $shiftId = (int)$shift['id']; ?>
                            <tr>
                                <td class="numeric"><?= escape($shiftId) ?></td>
                                <td><?= escape($shift['work_date']) ?></td>
                                <td><?= escape($shift['start_time']) ?></td>
                                <td><?= escape($shift['end_time']) ?></td>
                                <td class="actions">
                                    <a class="btn btn-sm" href="schedule_form.php?id=<?= escape($shiftId) ?>&employee_id=<?= escape($employee['id']) ?>">Редактировать</a>
                                    <a class="btn btn-sm btn-danger" href="schedule_delete.php?id=<?= escape($shiftId) ?>">Удалить</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>Для этого мастера смены пока не заданы.</p>
            <?php endif; ?>

            <div class="table-footer">
                <span class="summary">Всего смен: <?= escape(count($schedules)) ?></span>
                <a class="btn btn-primary" href="schedule_form.php?employee_id=<?= escape($employee['id']) ?>">Добавить смену</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
