<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

$errorMessage = null;
$validationErrors = [];
$employee = null;
$isEdit = false;

$shift = [
    'id' => null,
    'employee_id' => null,
    'work_date' => date('Y-m-d'),
    'start_time' => '09:00',
    'end_time' => '18:00',
];

try {
    $pdo = getDatabase();

    $shiftId = parsePositiveInt($_GET['id'] ?? $_POST['id'] ?? null);
    if ($shiftId !== null) {
        $stmt = $pdo->prepare('SELECT * FROM schedules WHERE id = :id');
        $stmt->execute([':id' => $shiftId]);
        $found = $stmt->fetch();
        if ($found === false) {
            throw new RuntimeException("Запись графика с ID {$shiftId} не найдена.");
        }
        $isEdit = true;
        $shift = [
            'id' => (int)$found['id'],
            'employee_id' => (int)$found['employee_id'],
            'work_date' => (string)$found['work_date'],
            'start_time' => (string)$found['start_time'],
            'end_time' => (string)$found['end_time'],
        ];
    } else {
        $empId = parsePositiveInt($_GET['employee_id'] ?? $_POST['employee_id'] ?? null);
        if ($empId === null) {
            throw new RuntimeException('Не указан корректный ID мастера.');
        }
        $shift['employee_id'] = $empId;
    }

    $employee = findEmployeeById($pdo, (int)$shift['employee_id']);
    if ($employee === null) {
        throw new RuntimeException("Мастер с ID {$shift['employee_id']} не найден.");
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $shift['work_date'] = trim((string)($_POST['work_date'] ?? ''));
        $shift['start_time'] = trim((string)($_POST['start_time'] ?? ''));
        $shift['end_time'] = trim((string)($_POST['end_time'] ?? ''));

        if (!isValidDate($shift['work_date'])) {
            $validationErrors[] = 'Некорректная дата (нужен формат ГГГГ-ММ-ДД).';
        }
        if (!isValidTime($shift['start_time'])) {
            $validationErrors[] = 'Некорректное время начала (нужен формат ЧЧ:ММ).';
        }
        if (!isValidTime($shift['end_time'])) {
            $validationErrors[] = 'Некорректное время окончания (нужен формат ЧЧ:ММ).';
        }
        if (empty($validationErrors) && $shift['end_time'] <= $shift['start_time']) {
            $validationErrors[] = 'Время окончания должно быть позже времени начала.';
        }

        if (empty($validationErrors)) {
            $overlapSql = '
                SELECT COUNT(*) FROM schedules
                WHERE employee_id = :employee_id
                  AND work_date = :work_date
                  AND start_time < :end_time
                  AND end_time > :start_time
            ';
            $overlapParams = [
                ':employee_id' => $shift['employee_id'],
                ':work_date' => $shift['work_date'],
                ':start_time' => $shift['start_time'],
                ':end_time' => $shift['end_time'],
            ];
            if ($isEdit) {
                $overlapSql .= ' AND id != :id';
                $overlapParams[':id'] = $shift['id'];
            }

            $overlapStmt = $pdo->prepare($overlapSql);
            $overlapStmt->execute($overlapParams);
            if ((int)$overlapStmt->fetchColumn() > 0) {
                $validationErrors[] = 'Эта смена пересекается с уже существующей сменой мастера.';
            }
        }

        if (empty($validationErrors)) {
            if ($isEdit) {
                $stmt = $pdo->prepare(
                    'UPDATE schedules
                     SET work_date = :work_date,
                         start_time = :start_time,
                         end_time = :end_time
                     WHERE id = :id'
                );
                $stmt->execute([
                    ':work_date' => $shift['work_date'],
                    ':start_time' => $shift['start_time'],
                    ':end_time' => $shift['end_time'],
                    ':id' => $shift['id'],
                ]);
                redirectTo('schedules.php?employee_id=' . $shift['employee_id'] . '&msg=updated');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO schedules (employee_id, work_date, start_time, end_time)
                     VALUES (:employee_id, :work_date, :start_time, :end_time)'
                );
                $stmt->execute([
                    ':employee_id' => $shift['employee_id'],
                    ':work_date' => $shift['work_date'],
                    ':start_time' => $shift['start_time'],
                    ':end_time' => $shift['end_time'],
                ]);
                redirectTo('schedules.php?employee_id=' . $shift['employee_id'] . '&msg=created');
            }
        }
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
    <title><?= $isEdit ? 'Редактировать смену' : 'Добавить смену' ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <?php if ($employee !== null): ?>
            <a class="back-link" href="schedules.php?employee_id=<?= escape($employee['id']) ?>">← Назад к графику мастера</a>
        <?php else: ?>
            <a class="back-link" href="index.php">← Назад к списку мастеров</a>
        <?php endif; ?>

        <div class="page-header">
            <h1>
                <?= $isEdit ? 'Редактирование смены' : 'Добавление смены' ?>
                <?php if ($employee !== null): ?>— <?= escape($employee['full_name']) ?><?php endif; ?>
            </h1>
        </div>

        <?php if ($errorMessage !== null): ?>
            <div class="alert alert-error"><?= escape($errorMessage) ?></div>
        <?php else: ?>
            <?php if (!empty($validationErrors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($validationErrors as $err): ?>
                        <div><?= escape($err) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form class="form-grid" method="post" action="">
                <?php if ($isEdit): ?>
                    <input type="hidden" name="id" value="<?= escape($shift['id']) ?>">
                <?php else: ?>
                    <input type="hidden" name="employee_id" value="<?= escape($shift['employee_id']) ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="work_date">Дата смены *</label>
                    <input type="date" id="work_date" name="work_date" required
                           value="<?= escape($shift['work_date']) ?>">
                </div>

                <div class="form-group">
                    <label for="start_time">Время начала *</label>
                    <input type="time" id="start_time" name="start_time" required
                           value="<?= escape($shift['start_time']) ?>">
                </div>

                <div class="form-group">
                    <label for="end_time">Время окончания *</label>
                    <input type="time" id="end_time" name="end_time" required
                           value="<?= escape($shift['end_time']) ?>">
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Сохранить изменения' : 'Добавить смену' ?></button>
                    <a class="btn" href="schedules.php?employee_id=<?= escape($employee['id']) ?>">Отмена</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
