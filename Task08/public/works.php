<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

$errorMessage = null;
$employee = null;
$works = [];
$totalSum = 0.0;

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
        'SELECT w.id, w.work_date, s.name AS service_name, w.actual_price, w.is_paid
         FROM works w
         INNER JOIN services s ON w.service_id = s.id
         WHERE w.employee_id = :employee_id
         ORDER BY w.work_date DESC, w.id DESC'
    );
    $stmt->execute([':employee_id' => $employeeId]);
    $works = $stmt->fetchAll();

    foreach ($works as $work) {
        $totalSum += (float)$work['actual_price'];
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
    <title>Выполненные работы мастера</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <a class="back-link" href="index.php">← Назад к списку мастеров</a>

        <div class="page-header">
            <h1>
                Выполненные работы<?php if ($employee !== null): ?>: <?= escape($employee['full_name']) ?><?php endif; ?>
            </h1>
        </div>

        <?php if ($errorMessage !== null): ?>
            <div class="alert alert-error"><?= escape($errorMessage) ?></div>
        <?php elseif (count($works) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th class="numeric">ID</th>
                        <th>Дата работы</th>
                        <th>Услуга</th>
                        <th class="numeric">Стоимость</th>
                        <th>Оплата</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($works as $work): ?>
                        <tr>
                            <td class="numeric"><?= escape($work['id']) ?></td>
                            <td><?= escape($work['work_date']) ?></td>
                            <td><?= escape($work['service_name']) ?></td>
                            <td class="numeric"><?= escape(formatMoney($work['actual_price'])) ?></td>
                            <td>
                                <?php if ((int)$work['is_paid'] === 1): ?>
                                    <span class="badge badge-active">Оплачено</span>
                                <?php else: ?>
                                    <span class="badge badge-inactive">Не оплачено</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="table-footer">
                <span class="summary">Всего услуг: <?= escape(count($works)) ?></span>
                <span class="summary">Итого: <?= escape(formatMoney($totalSum)) ?></span>
            </div>
        <?php else: ?>
            <p>У этого мастера пока нет выполненных работ.</p>
        <?php endif; ?>
    </div>
</body>
</html>
