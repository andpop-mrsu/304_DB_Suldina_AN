<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

$errorMessage = null;
$validationErrors = [];
$successBooking = null;

$services = [];
$cars = [];
$appointments = [];
$availableBays = [];
$availableMasters = [];
$selectedService = null;
$selectedCar = null;
$estimatedPrice = null;
$computedStart = null;
$computedEnd = null;
$readyToBook = false;

$form = [
    'service_id' => parsePositiveInt($_POST['service_id'] ?? $_GET['service_id'] ?? null),
    'car_id' => parsePositiveInt($_POST['car_id'] ?? $_GET['car_id'] ?? null),
    'date' => trim((string)($_POST['date'] ?? $_GET['date'] ?? date('Y-m-d'))),
    'start_time' => trim((string)($_POST['start_time'] ?? $_GET['start_time'] ?? '10:00')),
    'bay_id' => parsePositiveInt($_POST['bay_id'] ?? null),
];

function findAvailableBays(PDO $pdo, string $startDt, string $endDt): array
{
    $stmt = $pdo->prepare(
        "SELECT b.id, b.name
         FROM bays b
         WHERE b.status = 'Работает'
           AND NOT EXISTS (
               SELECT 1
               FROM appointments a
               WHERE a.bay_id = b.id
                 AND a.status = 'Запланирована'
                 AND a.start_time < :end_dt
                 AND a.end_time > :start_dt
           )
         ORDER BY b.name, b.id"
    );
    $stmt->execute([
        ':start_dt' => $startDt,
        ':end_dt' => $endDt,
    ]);
    return $stmt->fetchAll();
}

function findAvailableMasters(
    PDO $pdo,
    int $serviceId,
    string $workDate,
    string $startTime,
    string $endTime,
    string $startDt,
    string $endDt
): array {
    $stmt = $pdo->prepare(
        "SELECT
             e.id,
             e.full_name,
             (
                 SELECT COUNT(*)
                 FROM appointments a2
                 WHERE a2.employee_id = e.id
                   AND a2.status = 'Запланирована'
                   AND substr(a2.start_time, 1, 10) = :load_date
             ) AS day_load
         FROM employees e
         INNER JOIN master_services ms
             ON ms.employee_id = e.id
            AND ms.service_id = :service_id
         INNER JOIN schedules s
             ON s.employee_id = e.id
            AND s.work_date = :work_date
            AND s.start_time <= :start_time
            AND s.end_time >= :end_time
         WHERE e.termination_date IS NULL
           AND NOT EXISTS (
               SELECT 1
               FROM appointments a
               WHERE a.employee_id = e.id
                 AND a.status = 'Запланирована'
                 AND a.start_time < :end_dt
                 AND a.end_time > :start_dt
           )
         ORDER BY day_load ASC, e.full_name ASC, e.id ASC"
    );
    $stmt->execute([
        ':load_date' => $workDate,
        ':service_id' => $serviceId,
        ':work_date' => $workDate,
        ':start_time' => $startTime,
        ':end_time' => $endTime,
        ':start_dt' => $startDt,
        ':end_dt' => $endDt,
    ]);
    return $stmt->fetchAll();
}

try {
    $pdo = getDatabase();

    $services = $pdo->query('SELECT id, name, duration_minutes FROM services ORDER BY name')->fetchAll();
    $cars = $pdo->query(
        'SELECT c.id, c.brand, c.license_plate, c.category_id, cc.name AS category_name, cl.full_name AS client_name
         FROM cars c
         INNER JOIN car_categories cc ON c.category_id = cc.id
         INNER JOIN clients cl ON c.client_id = cl.id
         ORDER BY cl.full_name, c.brand'
    )->fetchAll();

    if ($form['car_id'] === null && !empty($cars)) {
        $form['car_id'] = (int)$cars[0]['id'];
    }

    $action = (string)($_POST['action'] ?? ($_GET['check'] ?? '') === '1' ? 'check' : '');

    if ($form['service_id'] !== null && ($action === 'check' || $action === 'book')) {
        foreach ($services as $service) {
            if ((int)$service['id'] === $form['service_id']) {
                $selectedService = $service;
                break;
            }
        }
        foreach ($cars as $car) {
            if ((int)$car['id'] === $form['car_id']) {
                $selectedCar = $car;
                break;
            }
        }

        if ($selectedService === null) {
            $validationErrors[] = 'Выберите услугу из списка.';
        }
        if ($selectedCar === null) {
            $validationErrors[] = 'Выберите автомобиль.';
        }
        if (!isValidDate($form['date'])) {
            $validationErrors[] = 'Укажите корректную дату (ГГГГ-ММ-ДД).';
        }
        if (!isValidTime($form['start_time'])) {
            $validationErrors[] = 'Укажите корректное время начала (ЧЧ:ММ).';
        }

        if (empty($validationErrors)) {
            $startObj = DateTimeImmutable::createFromFormat('Y-m-d H:i', $form['date'] . ' ' . $form['start_time']);
            if ($startObj === false) {
                $validationErrors[] = 'Не удалось разобрать дату и время.';
            } else {
                $durationMinutes = (int)$selectedService['duration_minutes'];
                $endObj = $startObj->modify('+' . $durationMinutes . ' minutes');

                if ($endObj->format('Y-m-d') !== $startObj->format('Y-m-d')) {
                    $validationErrors[] = 'Услуга переходит на следующие сутки. Выберите более раннее время начала.';
                } else {
                    $computedStart = $startObj->format('Y-m-d H:i:s');
                    $computedEnd = $endObj->format('Y-m-d H:i:s');
                    $startHm = $startObj->format('H:i');
                    $endHm = $endObj->format('H:i');

                    $priceStmt = $pdo->prepare(
                        'SELECT price FROM service_prices WHERE service_id = :service_id AND category_id = :category_id'
                    );
                    $priceStmt->execute([
                        ':service_id' => $selectedService['id'],
                        ':category_id' => $selectedCar['category_id'],
                    ]);
                    $priceRow = $priceStmt->fetchColumn();
                    $estimatedPrice = $priceRow !== false ? (float)$priceRow : null;

                    $availableBays = findAvailableBays($pdo, $computedStart, $computedEnd);
                    $availableMasters = findAvailableMasters(
                        $pdo,
                        (int)$selectedService['id'],
                        $form['date'],
                        $startHm,
                        $endHm,
                        $computedStart,
                        $computedEnd
                    );
                    $readyToBook = true;

                    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'book') {
                        if ($form['bay_id'] === null) {
                            $validationErrors[] = 'Выберите доступный бокс.';
                        } else {
                            $pdo->beginTransaction();
                            try {
                                $recheckedBays = findAvailableBays($pdo, $computedStart, $computedEnd);
                                $chosenBay = null;
                                foreach ($recheckedBays as $bay) {
                                    if ((int)$bay['id'] === $form['bay_id']) {
                                        $chosenBay = $bay;
                                        break;
                                    }
                                }

                                if ($chosenBay === null) {
                                    throw new RuntimeException('Выбранный бокс уже занят в это время. Выберите другой.');
                                }

                                $recheckedMasters = findAvailableMasters(
                                    $pdo,
                                    (int)$selectedService['id'],
                                    $form['date'],
                                    $startHm,
                                    $endHm,
                                    $computedStart,
                                    $computedEnd
                                );

                                if (empty($recheckedMasters)) {
                                    throw new RuntimeException('На выбранное время нет свободного мастера по графику для этой услуги.');
                                }

                                $assignedMaster = $recheckedMasters[0];

                                $insStmt = $pdo->prepare(
                                    "INSERT INTO appointments (car_id, bay_id, employee_id, service_id, start_time, end_time, status)
                                     VALUES (:car_id, :bay_id, :employee_id, :service_id, :start_time, :end_time, 'Запланирована')"
                                );
                                $insStmt->execute([
                                    ':car_id' => $selectedCar['id'],
                                    ':bay_id' => $chosenBay['id'],
                                    ':employee_id' => $assignedMaster['id'],
                                    ':service_id' => $selectedService['id'],
                                    ':start_time' => $computedStart,
                                    ':end_time' => $computedEnd,
                                ]);

                                $pdo->commit();

                                $successBooking = [
                                    'id' => (int)$pdo->lastInsertId(),
                                    'service' => $selectedService['name'],
                                    'car' => $selectedCar['brand'] . ' (' . $selectedCar['license_plate'] . ')',
                                    'client' => $selectedCar['client_name'],
                                    'bay' => $chosenBay['name'],
                                    'master' => $assignedMaster['full_name'],
                                    'start' => $computedStart,
                                    'end' => $computedEnd,
                                    'price' => $estimatedPrice,
                                ];
                                $readyToBook = false;
                            } catch (Throwable $txError) {
                                if ($pdo->inTransaction()) {
                                    $pdo->rollBack();
                                }
                                $validationErrors[] = $txError->getMessage();
                            }
                        }
                    }
                }
            }
        }
    } elseif ($action === 'check' || $action === 'book') {
        $validationErrors[] = 'Сначала выберите услугу из раскрывающегося списка.';
    }

    $appointments = $pdo->query(
        "SELECT
             a.id,
             a.start_time,
             a.end_time,
             a.status,
             s.name AS service_name,
             b.name AS bay_name,
             e.full_name AS employee_name,
             c.brand,
             c.license_plate,
             cl.full_name AS client_name
         FROM appointments a
         INNER JOIN services s ON a.service_id = s.id
         INNER JOIN bays b ON a.bay_id = b.id
         INNER JOIN employees e ON a.employee_id = e.id
         INNER JOIN cars c ON a.car_id = c.id
         INNER JOIN clients cl ON c.client_id = cl.id
         ORDER BY a.start_time DESC, a.id DESC"
    )->fetchAll();
} catch (Throwable $e) {
    $errorMessage = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Предварительная запись</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container">
        <a class="back-link" href="index.php">← Назад к списку мастеров</a>

        <div class="page-header">
            <h1>Предварительная запись к мастеру</h1>
        </div>

        <?php if ($errorMessage !== null): ?>
            <div class="alert alert-error"><?= escape($errorMessage) ?></div>
        <?php else: ?>
            <?php if ($successBooking !== null): ?>
                <div class="alert alert-success">
                    <strong>Запись #<?= escape($successBooking['id']) ?> создана!</strong><br>
                    Услуга: <?= escape($successBooking['service']) ?><br>
                    Автомобиль: <?= escape($successBooking['car']) ?> — <?= escape($successBooking['client']) ?><br>
                    Время: <?= escape($successBooking['start']) ?> — <?= escape($successBooking['end']) ?><br>
                    Бокс: <?= escape($successBooking['bay']) ?><br>
                    Автоматически назначен мастер: <strong><?= escape($successBooking['master']) ?></strong>
                    <?php if ($successBooking['price'] !== null): ?>
                        <br>Стоимость: <?= escape(formatMoney($successBooking['price'])) ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($validationErrors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($validationErrors as $err): ?>
                        <div><?= escape($err) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form class="form-grid" method="get" action="appointment.php">
                <input type="hidden" name="check" value="1">

                <div class="form-group">
                    <label for="service_id">1. Выберите услугу *</label>
                    <select id="service_id" name="service_id" required>
                        <option value="">— Выберите услугу —</option>
                        <?php foreach ($services as $service): ?>
                            <?php $sid = (int)$service['id']; ?>
                            <option value="<?= escape($sid) ?>"<?= $form['service_id'] === $sid ? ' selected' : '' ?>>
                                <?= escape($service['name']) ?> (<?= escape($service['duration_minutes']) ?> мин)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="car_id">Автомобиль клиента *</label>
                    <select id="car_id" name="car_id" required>
                        <?php foreach ($cars as $car): ?>
                            <?php $cid = (int)$car['id']; ?>
                            <option value="<?= escape($cid) ?>"<?= $form['car_id'] === $cid ? ' selected' : '' ?>>
                                <?= escape($car['client_name']) ?> — <?= escape($car['brand']) ?> (<?= escape($car['license_plate']) ?>, <?= escape($car['category_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="date">2. Дата визита *</label>
                    <input type="date" id="date" name="date" required value="<?= escape($form['date']) ?>">
                </div>

                <div class="form-group">
                    <label for="start_time">Время начала *</label>
                    <input type="time" id="start_time" name="start_time" required value="<?= escape($form['start_time']) ?>">
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Подобрать бокс и мастера</button>
                </div>
            </form>

            <?php if ($readyToBook): ?>
                <div class="info-box" style="margin-top: 20px;">
                    <p><strong>Услуга:</strong> <?= escape($selectedService['name']) ?> (<?= escape($selectedService['duration_minutes']) ?> мин)</p>
                    <p><strong>Интервал:</strong> <?= escape($computedStart) ?> — <?= escape($computedEnd) ?></p>
                    <?php if ($estimatedPrice !== null): ?>
                        <p><strong>Расчётная стоимость:</strong> <?= escape(formatMoney($estimatedPrice)) ?></p>
                    <?php endif; ?>
                    <p>
                        <strong>Свободные мастера по графику:</strong>
                        <?php if (!empty($availableMasters)): ?>
                            <?= escape(implode(', ', array_column($availableMasters, 'full_name'))) ?>
                            (назначится автоматически: <strong><?= escape($availableMasters[0]['full_name']) ?></strong>)
                        <?php else: ?>
                            нет свободных мастеров в указанное время.
                        <?php endif; ?>
                    </p>
                </div>

                <?php if (!empty($availableBays) && !empty($availableMasters)): ?>
                    <form class="form-grid" method="post" action="appointment.php">
                        <input type="hidden" name="action" value="book">
                        <input type="hidden" name="service_id" value="<?= escape($form['service_id']) ?>">
                        <input type="hidden" name="car_id" value="<?= escape($form['car_id']) ?>">
                        <input type="hidden" name="date" value="<?= escape($form['date']) ?>">
                        <input type="hidden" name="start_time" value="<?= escape($form['start_time']) ?>">

                        <div class="form-group">
                            <label for="bay_id">3. Выберите доступный бокс *</label>
                            <select id="bay_id" name="bay_id" required>
                                <?php foreach ($availableBays as $bay): ?>
                                    <?php $bid = (int)$bay['id']; ?>
                                    <option value="<?= escape($bid) ?>"<?= $form['bay_id'] === $bid ? ' selected' : '' ?>>
                                        <?= escape($bay['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small>Мастер будет назначен автоматически с учётом графика работы и текущей загрузки.</small>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Подтвердить запись</button>
                        </div>
                    </form>
                <?php elseif (empty($availableBays)): ?>
                    <div class="alert alert-error">В выбранное время нет свободных боксов. Попробуйте другое время.</div>
                <?php endif; ?>
            <?php endif; ?>

            <h2>Текущие записи</h2>
            <?php if (count($appointments) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th class="numeric">ID</th>
                            <th>Начало</th>
                            <th>Окончание</th>
                            <th>Услуга</th>
                            <th>Авто / клиент</th>
                            <th>Бокс</th>
                            <th>Мастер</th>
                            <th>Статус</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $app): ?>
                            <tr>
                                <td class="numeric"><?= escape($app['id']) ?></td>
                                <td><?= escape($app['start_time']) ?></td>
                                <td><?= escape($app['end_time']) ?></td>
                                <td><?= escape($app['service_name']) ?></td>
                                <td><?= escape($app['brand']) ?> (<?= escape($app['license_plate']) ?>), <?= escape($app['client_name']) ?></td>
                                <td><?= escape($app['bay_name']) ?></td>
                                <td><?= escape($app['employee_name']) ?></td>
                                <td>
                                    <?php if ($app['status'] === 'Выполнена'): ?>
                                        <span class="badge badge-active"><?= escape($app['status']) ?></span>
                                    <?php elseif ($app['status'] === 'Запланирована'): ?>
                                        <span class="badge badge-planned"><?= escape($app['status']) ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-inactive"><?= escape($app['status']) ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>Записей пока нет.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
