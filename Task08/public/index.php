<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

$errorMessage = null;
$flashMessage = null;
$employees = [];

$flashMap = [
    'employee_created' => 'Мастер успешно добавлен.',
    'employee_updated' => 'Данные мастера обновлены.',
    'employee_deleted' => 'Мастер удалён из базы данных.',
    'employee_terminated' => 'Мастер отмечен как уволенный, история его работ сохранена.',
];
if (isset($_GET['msg']) && is_string($_GET['msg']) && isset($flashMap[$_GET['msg']])) {
    $flashMessage = $flashMap[$_GET['msg']];
}

try {
    $pdo = getDatabase();
    $stmt = $pdo->prepare(
        'SELECT id, full_name, position, hire_date, termination_date, salary_percent, phone
         FROM employees
         ORDER BY full_name, id'
    );
    $stmt->execute();
    $employees = $stmt->fetchAll();
} catch (Throwable $e) {
    $errorMessage = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Мастера автомойки</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <div class="page-header">
            <h1>Мастера автомойки</h1>
            <div class="nav-links">
                <a class="btn btn-primary" href="appointment.php">Предварительная запись</a>
            </div>
        </div>

        <?php if ($flashMessage !== null): ?>
            <div class="alert alert-success"><?= escape($flashMessage) ?></div>
        <?php endif; ?>

        <?php if ($errorMessage !== null): ?>
            <div class="alert alert-error">Ошибка подключения к БД: <?= escape($errorMessage) ?></div>
        <?php elseif (count($employees) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th class="numeric">ID</th>
                        <th>ФИО</th>
                        <th>Должность</th>
                        <th>Телефон</th>
                        <th class="numeric">% ЗП</th>
                        <th>Статус</th>
                        <th>Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($employees as $employee): ?>
                        <?php $empId = (int)$employee['id']; ?>
                        <tr>
                            <td class="numeric"><?= escape($empId) ?></td>
                            <td><?= escape($employee['full_name']) ?></td>
                            <td><?= escape($employee['position']) ?></td>
                            <td><?= escape($employee['phone'] ?? '—') ?></td>
                            <td class="numeric"><?= escape(number_format((float)$employee['salary_percent'], 1, '.', '')) ?>%</td>
                            <td>
                                <?php if ($employee['termination_date'] === null): ?>
                                    <span class="badge badge-active">Работает</span>
                                <?php else: ?>
                                    <span class="badge badge-inactive">Уволен (<?= escape($employee['termination_date']) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <a class="btn btn-sm" href="employee_form.php?id=<?= escape($empId) ?>">Редактировать</a>
                                <a class="btn btn-sm btn-danger" href="employee_delete.php?id=<?= escape($empId) ?>">Удалить</a>
                                <a class="btn btn-sm" href="schedules.php?employee_id=<?= escape($empId) ?>">График</a>
                                <a class="btn btn-sm" href="works.php?employee_id=<?= escape($empId) ?>">Выполненные работы</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="table-footer">
                <span class="summary">Всего мастеров: <?= escape(count($employees)) ?></span>
                <a class="btn btn-primary" href="employee_form.php">Добавить</a>
            </div>
        <?php else: ?>
            <p>В базе данных пока нет мастеров.</p>
            <div class="table-footer">
                <a class="btn btn-primary" href="employee_form.php">Добавить</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
