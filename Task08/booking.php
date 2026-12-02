<?php

declare(strict_types=1);

function serviceMasters(PDO $database, int $serviceId): array
{
    $statement = $database->prepare(<<<'SQL'
        SELECT e.id, e.full_name
        FROM employee_services AS es
        JOIN employees AS e ON e.id = es.employee_id
        JOIN services AS s ON s.id = es.service_id
        WHERE s.id = :service_id AND s.is_active = 1 AND e.is_active = 1
        ORDER BY e.full_name
        SQL);
    $statement->execute(['service_id' => $serviceId]);

    return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
}

function clockMinutes(string $time): int
{
    return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
}

function formatClock(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

function availableSlots(PDO $database, int $serviceId, int $masterId, DateTimeImmutable $day): array
{
    $date = $day->format('Y-m-d');
    $now = new DateTimeImmutable();
    $today = $now->format('Y-m-d');
    if ($date < $today) {
        return [];
    }

    $statement = $database->prepare(<<<'SQL'
        SELECT w.start_time, w.end_time, s.duration_min
        FROM work_schedules AS w
        JOIN employees AS e ON e.id = w.employee_id
        JOIN employee_services AS es ON es.employee_id = e.id
        JOIN services AS s ON s.id = es.service_id
        WHERE e.id = :master_id AND w.day_of_week = :weekday AND s.id = :service_id
          AND e.is_active = 1 AND s.is_active = 1
        SQL);
    $statement->execute([
        'master_id' => $masterId,
        'weekday' => $day->format('N'),
        'service_id' => $serviceId,
    ]);
    $shift = $statement->fetch();
    if ($shift === false) {
        return [];
    }

    $statement = $database->prepare(<<<'SQL'
        SELECT start_time, end_time
        FROM appointments
        WHERE employee_id = :master_id AND appointment_date = :date
          AND status IN ('scheduled', 'completed')
        SQL);
    $statement->execute(['master_id' => $masterId, 'date' => $date]);
    $busyTimes = $statement->fetchAll();
    $shiftEnd = clockMinutes($shift['end_time']);
    $duration = (int) $shift['duration_min'];
    $earliestStart = $date === $today ? clockMinutes($now->format('H:i')) + 1 : 0;
    $slots = [];

    for ($start = clockMinutes($shift['start_time']); $start + $duration <= $shiftEnd; $start += 15) {
        if ($start < $earliestStart) {
            continue;
        }

        $startTime = formatClock($start);
        $endTime = formatClock($start + $duration);
        foreach ($busyTimes as $busy) {
            if ($startTime < $busy['end_time'] && $endTime > $busy['start_time']) {
                continue 2;
            }
        }

        $slots[$startTime] = $endTime;
    }

    return $slots;
}

function bookAppointment(
    PDO $database,
    int $serviceId,
    int $masterId,
    DateTimeImmutable $date,
    string $startTime,
    int $clientId,
    string $notes
): void {
    writeTransaction($database, static function () use ($database, $serviceId, $masterId, $date, $startTime, $clientId, $notes): void {
        $slots = availableSlots($database, $serviceId, $masterId, $date);
        if (!isset($slots[$startTime])) {
            throw new DomainException('Это время уже недоступно. Выберите время из обновлённого списка.');
        }

        $statement = $database->prepare(<<<'SQL'
            INSERT INTO appointments (client_id, employee_id, appointment_date, start_time, end_time, notes)
            VALUES (:client_id, :master_id, :date, :start_time, :end_time, :notes)
            SQL);
        $statement->execute([
            'client_id' => $clientId,
            'master_id' => $masterId,
            'date' => $date->format('Y-m-d'),
            'start_time' => $startTime,
            'end_time' => $slots[$startTime],
            'notes' => $notes,
        ]);

        $statement = $database->prepare(<<<'SQL'
            INSERT INTO appointment_services (appointment_id, service_id)
            VALUES (:appointment_id, :service_id)
            SQL);
        $statement->execute(['appointment_id' => $database->lastInsertId(), 'service_id' => $serviceId]);
    });
}
