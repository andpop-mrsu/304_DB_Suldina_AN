<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

$errorMessage = null;
$employee = null;
$worksCount = 0;
$appointmentsCount = 0;

try {
    $pdo = getDatabase();
    $employeeId = parsePositiveInt($_GET['id'] ?? $_POST['id'] ?? null);
    if ($employeeId === null) {
        throw new RuntimeException('Не указан корректный ID мастера.');
    }

    $employee = findEmployeeById($pdo, $employeeId);
    if ($employee === null) {
        throw new RuntimeException("Мастер с ID {$employeeId} не найден.");
    }

    $stmtWorks = $pdo->prepare('SELECT COUNT(*) FROM works WHERE employee_id = :id');
    $stmtWorks->execute([':id' => $employeeId]);
    $worksCount = (int)$stmtWorks->fetchColumn();

    $stmtApp = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE employee_id = :id');
    $stmtApp->execute([':id' => $employeeId]);
    $appointmentsCount = (int)$stmtApp->fetchColumn();

    $hasHistory = ($worksCount > 0 || $appointmentsCount > 0);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'terminate') {
            $termDate = date('Y-m-d');
            if ($termDate < (string)$employee['hire_date']) {
                $termDate = (string)$employee['hire_date'];
            }
            $upd = $pdo->prepare('UPDATE employees SET termination_date = :termination_date WHERE id = :id');
            $upd->execute([
                ':termination_date' => $termDate,
                ':id' => $employeeId,
            ]);
            redirectTo('index.php?msg=employee_terminated');
        }

        if ($action === 'delete') {
            if ($hasHistory) {
                $errorMessage = 'Нельзя физически удалить мастера, у которого есть выполненные работы или записи. Используйте увольнение, чтобы сохранить историю.';
            } else {
                $del = $pdo->prepare('DELETE FROM employees WHERE id = :id');
                $del->execute([':id' => $employeeId]);
                redirectTo('index.php?msg=employee_deleted');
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
    <title>Удаление мастера</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <a class="back-link" href="index.php">← Назад к списку мастеров</a>

        <div class="page-header">
            <h1>Удаление мастера</h1>
        </div>

        <?php if ($errorMessage !== null): ?>
            <div class="alert alert-error"><?= escape($errorMessage) ?></div>
        <?php endif; ?>

        <?php if ($employee !== null): ?>
            <div class="info-box">
                <p><strong>ID:</strong> <?= escape($employee['id']) ?></p>
                <p><strong>ФИО:</strong> <?= escape($employee['full_name']) ?></p>
                <p><strong>Должность:</strong> <?= escape($employee['position']) ?></p>
                <p><strong>Дата приёма:</strong> <?= escape($employee['hire_date']) ?></p>
                <p><strong>Телефон:</strong> <?= escape($employee['phone'] ?? '—') ?></p>
            </div>

            <?php if ($worksCount > 0 || $appointmentsCount > 0): ?>
                <div class="alert alert-info">
                    У этого мастера есть история в базе данных:
                    выполненных работ — <strong><?= escape($worksCount) ?></strong>,
                    записей — <strong><?= escape($appointmentsCount) ?></strong>.
                    Полное удаление запрещено ограничением ссылочной целостности (<code>ON DELETE RESTRICT</code>).
                    Вы можете отметить мастера как уволенного, чтобы сохранить все исторические данные.
                </div>

                <form method="post" action="" class="form-actions">
                    <input type="hidden" name="id" value="<?= escape($employee['id']) ?>">
                    <?php if ($employee['termination_date'] === null): ?>
                        <button type="submit" name="action" value="terminate" class="btn btn-warning">
                            Уволить (сегодняшней датой)
                        </button>
                    <?php endif; ?>
                    <a class="btn" href="index.php">Отмена</a>
                </form>
            <?php else: ?>
                <p>Вы действительно хотите удалить этого мастера из базы данных?</p>
                <form method="post" action="" class="form-actions">
                    <input type="hidden" name="id" value="<?= escape($employee['id']) ?>">
                    <button type="submit" name="action" value="delete" class="btn btn-danger">Удалить</button>
                    <a class="btn" href="index.php">Отмена</a>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
