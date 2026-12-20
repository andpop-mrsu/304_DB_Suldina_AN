<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

$errorMessage = null;
$shift = null;
$employee = null;

try {
    $pdo = getDatabase();
    $shiftId = parsePositiveInt($_GET['id'] ?? $_POST['id'] ?? null);
    if ($shiftId === null) {
        throw new RuntimeException('Не указан корректный ID смены.');
    }

    $stmt = $pdo->prepare('SELECT * FROM schedules WHERE id = :id');
    $stmt->execute([':id' => $shiftId]);
    $shift = $stmt->fetch();
    if ($shift === false) {
        throw new RuntimeException("Смена с ID {$shiftId} не найдена.");
    }

    $employee = findEmployeeById($pdo, (int)$shift['employee_id']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $del = $pdo->prepare('DELETE FROM schedules WHERE id = :id');
        $del->execute([':id' => $shiftId]);
        redirectTo('schedules.php?employee_id=' . (int)$shift['employee_id'] . '&msg=deleted');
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
    <title>Удаление смены</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <?php if ($shift !== null): ?>
            <a class="back-link" href="schedules.php?employee_id=<?= escape($shift['employee_id']) ?>">← Назад к графику мастера</a>
        <?php else: ?>
            <a class="back-link" href="index.php">← Назад к списку мастеров</a>
        <?php endif; ?>

        <div class="page-header">
            <h1>Удаление смены</h1>
        </div>

        <?php if ($errorMessage !== null): ?>
            <div class="alert alert-error"><?= escape($errorMessage) ?></div>
        <?php elseif ($shift !== null): ?>
            <div class="info-box">
                <p><strong>Мастер:</strong> <?= escape($employee['full_name'] ?? ('ID ' . $shift['employee_id'])) ?></p>
                <p><strong>Дата:</strong> <?= escape($shift['work_date']) ?></p>
                <p><strong>Время:</strong> <?= escape($shift['start_time']) ?> — <?= escape($shift['end_time']) ?></p>
            </div>

            <p>Вы действительно хотите удалить эту смену из графика?</p>

            <form method="post" action="" class="form-actions">
                <input type="hidden" name="id" value="<?= escape($shift['id']) ?>">
                <button type="submit" class="btn btn-danger">Удалить</button>
                <a class="btn" href="schedules.php?employee_id=<?= escape($shift['employee_id']) ?>">Отмена</a>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
