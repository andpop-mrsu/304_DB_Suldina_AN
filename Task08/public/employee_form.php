<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

$errorMessage = null;
$validationErrors = [];
$services = [];
$selectedServiceIds = [];
$isEdit = false;

$employee = [
    'id' => null,
    'full_name' => '',
    'position' => 'Мастер',
    'hire_date' => date('Y-m-d'),
    'termination_date' => '',
    'salary_percent' => '30',
    'phone' => '',
];

try {
    $pdo = getDatabase();

    $servicesStmt = $pdo->prepare('SELECT id, name FROM services ORDER BY name');
    $servicesStmt->execute();
    $services = $servicesStmt->fetchAll();

    $editId = parsePositiveInt($_GET['id'] ?? $_POST['id'] ?? null);
    if ($editId !== null) {
        $found = findEmployeeById($pdo, $editId);
        if ($found === null) {
            throw new RuntimeException("Мастер с ID {$editId} не найден.");
        }
        $isEdit = true;
        $employee = [
            'id' => (int)$found['id'],
            'full_name' => (string)$found['full_name'],
            'position' => (string)$found['position'],
            'hire_date' => (string)$found['hire_date'],
            'termination_date' => (string)($found['termination_date'] ?? ''),
            'salary_percent' => (string)$found['salary_percent'],
            'phone' => (string)($found['phone'] ?? ''),
        ];

        $msStmt = $pdo->prepare('SELECT service_id FROM master_services WHERE employee_id = :id');
        $msStmt->execute([':id' => $editId]);
        $selectedServiceIds = array_map(static fn(array $r): int => (int)$r['service_id'], $msStmt->fetchAll());
    } elseif (isset($_GET['id']) && $_GET['id'] !== '') {
        throw new RuntimeException('Указан некорректный ID мастера.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $employee['full_name'] = trim((string)($_POST['full_name'] ?? ''));
        $employee['position'] = trim((string)($_POST['position'] ?? 'Мастер'));
        $employee['hire_date'] = trim((string)($_POST['hire_date'] ?? ''));
        $employee['termination_date'] = trim((string)($_POST['termination_date'] ?? ''));
        $employee['salary_percent'] = trim((string)($_POST['salary_percent'] ?? ''));
        $employee['phone'] = trim((string)($_POST['phone'] ?? ''));

        $rawServices = $_POST['service_ids'] ?? [];
        $selectedServiceIds = [];
        if (is_array($rawServices)) {
            $validServiceIds = array_map(static fn(array $s): int => (int)$s['id'], $services);
            foreach ($rawServices as $sid) {
                $parsed = parsePositiveInt($sid);
                if ($parsed !== null && in_array($parsed, $validServiceIds, true)) {
                    $selectedServiceIds[] = $parsed;
                }
            }
            $selectedServiceIds = array_values(array_unique($selectedServiceIds));
        }

        if ($employee['full_name'] === '') {
            $validationErrors[] = 'Поле «ФИО» обязательно для заполнения.';
        }
        if ($employee['position'] === '') {
            $validationErrors[] = 'Поле «Должность» обязательно для заполнения.';
        }
        if (!isValidDate($employee['hire_date'])) {
            $validationErrors[] = 'Некорректная дата приёма (нужен формат ГГГГ-ММ-ДД).';
        }
        if ($employee['termination_date'] !== '') {
            if (!isValidDate($employee['termination_date'])) {
                $validationErrors[] = 'Некорректная дата увольнения (нужен формат ГГГГ-ММ-ДД).';
            } elseif (isValidDate($employee['hire_date']) && $employee['termination_date'] < $employee['hire_date']) {
                $validationErrors[] = 'Дата увольнения не может быть раньше даты приёма.';
            }
        }

        $salaryValue = str_replace(',', '.', $employee['salary_percent']);
        if (!is_numeric($salaryValue) || (float)$salaryValue < 0 || (float)$salaryValue > 100) {
            $validationErrors[] = 'Процент от выручки должен быть числом от 0 до 100.';
        }

        if (empty($validationErrors)) {
            $pdo->beginTransaction();
            try {
                $params = [
                    ':full_name' => $employee['full_name'],
                    ':position' => $employee['position'],
                    ':hire_date' => $employee['hire_date'],
                    ':termination_date' => $employee['termination_date'] !== '' ? $employee['termination_date'] : null,
                    ':salary_percent' => (float)$salaryValue,
                    ':phone' => $employee['phone'] !== '' ? $employee['phone'] : null,
                ];

                if ($isEdit) {
                    $params[':id'] = $employee['id'];
                    $stmt = $pdo->prepare(
                        'UPDATE employees
                         SET full_name = :full_name,
                             position = :position,
                             hire_date = :hire_date,
                             termination_date = :termination_date,
                             salary_percent = :salary_percent,
                             phone = :phone
                         WHERE id = :id'
                    );
                    $stmt->execute($params);
                    $savedEmployeeId = (int)$employee['id'];
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO employees (full_name, position, hire_date, termination_date, salary_percent, phone)
                         VALUES (:full_name, :position, :hire_date, :termination_date, :salary_percent, :phone)'
                    );
                    $stmt->execute($params);
                    $savedEmployeeId = (int)$pdo->lastInsertId();
                }

                $delMs = $pdo->prepare('DELETE FROM master_services WHERE employee_id = :employee_id');
                $delMs->execute([':employee_id' => $savedEmployeeId]);

                if (!empty($selectedServiceIds)) {
                    $insMs = $pdo->prepare(
                        'INSERT INTO master_services (employee_id, service_id) VALUES (:employee_id, :service_id)'
                    );
                    foreach ($selectedServiceIds as $serviceId) {
                        $insMs->execute([
                            ':employee_id' => $savedEmployeeId,
                            ':service_id' => $serviceId,
                        ]);
                    }
                }

                $pdo->commit();
                redirectTo('index.php?msg=' . ($isEdit ? 'employee_updated' : 'employee_created'));
            } catch (PDOException $e) {
                $pdo->rollBack();
                if (str_contains($e->getMessage(), 'UNIQUE constraint failed: employees.phone')) {
                    $validationErrors[] = 'Сотрудник с таким номером телефона уже существует.';
                } else {
                    throw $e;
                }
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
    <title><?= $isEdit ? 'Редактировать мастера' : 'Добавить мастера' ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <a class="back-link" href="index.php">← Назад к списку мастеров</a>

        <div class="page-header">
            <h1><?= $isEdit ? 'Редактирование данных мастера' : 'Добавление нового мастера' ?></h1>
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
                    <input type="hidden" name="id" value="<?= escape($employee['id']) ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="full_name">ФИО *</label>
                    <input type="text" id="full_name" name="full_name" required
                           value="<?= escape($employee['full_name']) ?>">
                </div>

                <div class="form-group">
                    <label for="position">Должность *</label>
                    <input type="text" id="position" name="position" required
                           value="<?= escape($employee['position']) ?>">
                </div>

                <div class="form-group">
                    <label for="phone">Телефон</label>
                    <input type="text" id="phone" name="phone" placeholder="+79001234567"
                           value="<?= escape($employee['phone']) ?>">
                </div>

                <div class="form-group">
                    <label for="salary_percent">Процент от выручки (0–100) *</label>
                    <input type="number" id="salary_percent" name="salary_percent" step="0.1" min="0" max="100" required
                           value="<?= escape($employee['salary_percent']) ?>">
                </div>

                <div class="form-group">
                    <label for="hire_date">Дата приёма *</label>
                    <input type="date" id="hire_date" name="hire_date" required
                           value="<?= escape($employee['hire_date']) ?>">
                </div>

                <div class="form-group">
                    <label for="termination_date">Дата увольнения</label>
                    <input type="date" id="termination_date" name="termination_date"
                           value="<?= escape($employee['termination_date']) ?>">
                    <small>Оставьте пустым, если мастер работает.</small>
                </div>

                <div class="form-group">
                    <label>Услуги, которые выполняет мастер</label>
                    <div class="checkbox-list">
                        <?php foreach ($services as $service): ?>
                            <?php $sid = (int)$service['id']; ?>
                            <label>
                                <input type="checkbox" name="service_ids[]" value="<?= escape($sid) ?>"
                                    <?= in_array($sid, $selectedServiceIds, true) ? 'checked' : '' ?>>
                                <?= escape($service['name']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Сохранить изменения' : 'Добавить мастера' ?></button>
                    <a class="btn" href="index.php">Отмена</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
