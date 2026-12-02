<?php
declare(strict_types=1);

final class RequestRejected extends DomainException {}

function campusNow(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Asia/Shanghai'));
}

function sqlDate(DateTimeImmutable $date): string
{
    return $date->format('Y-m-d H:i:s');
}

function monthStart(DateTimeImmutable $date): DateTimeImmutable
{
    return $date->modify('first day of this month')->setTime(0, 0);
}

function monthlyGpuSeconds(Database $db, string $labId, DateTimeImmutable $month, DateTimeImmutable $now): int
{
    $start = sqlDate($month);
    $end = sqlDate($month->modify('+1 month'));
    return (int) $db->query(
        'SELECT COALESCE(SUM(GREATEST(0, TIMESTAMPDIFF(SECOND, GREATEST(a.allocated_at, ?),
                    LEAST(?, COALESCE(a.released_at,
                        GREATEST(?, TIMESTAMPADD(HOUR, t.estimated_hours, a.allocated_at))))))), 0)
         FROM LabProject p JOIN Task t ON t.project_id = p.project_id
         JOIN Allocation a ON a.task_id = t.task_id
         WHERE p.lab_id = ? AND a.allocated_at < ? AND (a.released_at IS NULL OR a.released_at > ?)',
        [$start, $end, sqlDate($now), $labId, $end, $start],
    )->fetchColumn();
}

function availableGpus(Database $db, string $labId, int $vram = 1): array
{
    return $db->query(
        "SELECT g.gpu_id, g.model, g.vram_gb, s.hostname
         FROM LabServerAccess x JOIN Server s ON s.server_id = x.server_id
         JOIN GPU g ON g.server_id = s.server_id
         LEFT JOIN Allocation a ON a.active_gpu = g.gpu_id
         WHERE x.lab_id = ? AND x.access_level = 'read-write' AND s.status = 'online'
           AND g.status <> 'offline' AND g.vram_gb >= ? AND a.allocation_id IS NULL
         ORDER BY g.vram_gb, g.gpu_id",
        [$labId, $vram],
    )->fetchAll();
}

function assertMonthlyQuota(Database $db, string $labId, int $quota, int $count, int $hours, DateTimeImmutable $now): void
{
    $endsAt = $now->modify("+$hours hours");
    for ($month = monthStart($now); $month < $endsAt; $month = $nextMonth) {
        $nextMonth = $month->modify('+1 month');
        $seconds = min($nextMonth, $endsAt)->getTimestamp() - max($month, $now)->getTimestamp();
        $used = monthlyGpuSeconds($db, $labId, $month, $now);
        if ($used + $seconds * $count > $quota * 3600) {
            throw new RequestRejected(sprintf(
                '%s quota exceeded. This request needs %.2f GPU-hours in that month and %.2f remain.',
                $month->format('F Y'), $seconds * $count / 3600, max(0, $quota * 3600 - $used) / 3600,
            ));
        }
    }
}

function recordRequest(Database $db, array $student, string $project, int $count, int $vram, int $hours): string
{
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        try {
            $db->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $db->pdo->beginTransaction();
            $taskId = allocateRequest($db, $student, $project, $count, $vram, $hours);
            $db->pdo->commit();
            return $taskId;
        } catch (Throwable $error) {
            if ($db->pdo->inTransaction()) {
                $db->pdo->rollBack();
            }
            $retryable = $error instanceof PDOException && in_array((int) ($error->errorInfo[1] ?? 0), [1205, 1213], true);
            if (!$retryable || $attempt === 3) {
                throw $error;
            }
        }
    }
    throw new LogicException('Request retry loop exited without a result.');
}

function allocateRequest(Database $db, array $student, string $project, int $count, int $vram, int $hours): string
{
    $labId = $student['lab_id'];
    $projectId = $db->query('SELECT project_id FROM LabProject WHERE project_id = ? AND lab_id = ?', [$project, $labId])->fetchColumn();
    if (!$projectId) {
        throw new RequestRejected('Choose a project that belongs to your lab.');
    }
    // Labs share servers. Lock the small GPU inventory in one order before allocating any device.
    $db->query('SELECT gpu_id FROM GPU FORCE INDEX (PRIMARY) ORDER BY gpu_id FOR UPDATE')->fetchAll();
    $policy = $db->query('SELECT * FROM LabPolicy WHERE lab_id = ? FOR UPDATE', [$labId])->fetch();
    if (!$policy) {
        throw new RequestRejected('Your lab has no GPU policy.');
    }
    if ($count > (int) $policy['max_gpu_count']) {
        throw new RequestRejected('This request exceeds your lab’s concurrent GPU limit.');
    }

    $now = campusNow();
    $timestamp = sqlDate($now);
    assertMonthlyQuota($db, $labId, (int) $policy['quota_hours'], $count, $hours, $now);
    [$devices, $reason] = chooseDevices($db, $labId, $policy, $count, $vram);
    $status = count($devices) === $count ? 'Running' : 'Pending';

    do {
        $taskId = 'R' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
    } while ($db->query('SELECT 1 FROM Task WHERE task_id = ?', [$taskId])->fetchColumn());
    $db->query(
        'INSERT INTO Task (task_id, project_id, submitted_by, requested_gpu_count, requested_vram_gb, estimated_hours, status, submitted_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$taskId, $projectId, $student['user_id'], $count, $vram, $hours, $status, $timestamp],
    );
    $db->query(
        "INSERT INTO TaskEvent (task_id, old_status, new_status, `timestamp`, remark) VALUES (?, NULL, 'Pending', ?, ?)",
        [$taskId, $timestamp, $status === 'Pending' ? $reason : 'GPU request submitted.'],
    );
    if ($status === 'Running') {
        assignDevices($db, $taskId, $devices, $timestamp);
    }
    return $taskId;
}

function chooseDevices(Database $db, string $labId, array $policy, int $count, int $vram): array
{
    $usage = $db->query(
        "SELECT COUNT(DISTINCT CASE WHEN t.status = 'Running' THEN t.task_id END) AS tasks,
                COUNT(a.active_gpu) AS gpus
         FROM LabProject p JOIN Task t ON t.project_id = p.project_id
         LEFT JOIN Allocation a ON a.task_id = t.task_id AND a.released_at IS NULL
         WHERE p.lab_id = ? AND (t.status = 'Running' OR a.active_gpu IS NOT NULL)",
        [$labId],
    )->fetch();

    $devices = [];
    if ((int) $usage['tasks'] >= (int) $policy['max_concurrent_tasks'] || (int) $usage['gpus'] + $count > (int) $policy['max_gpu_count']) {
        $reason = 'Waiting for capacity within the lab’s concurrent task and GPU limits.';
    } else {
        $devices = array_slice(availableGpus($db, $labId, $vram), 0, $count);
        $reason = 'Waiting for enough eligible GPUs on online servers with lab write access.';
    }
    return [$devices, $reason];
}

function assignDevices(Database $db, string $taskId, array $devices, string $timestamp): void
{
    foreach ($devices as $device) {
        $db->query('INSERT INTO Allocation (task_id, gpu_id, allocated_at) VALUES (?, ?, ?)', [$taskId, $device['gpu_id'], $timestamp]);
        $db->query("UPDATE GPU SET status = 'busy' WHERE gpu_id = ?", [$device['gpu_id']]);
    }
    $db->query(
        "INSERT INTO TaskEvent (task_id, old_status, new_status, `timestamp`, remark) VALUES (?, 'Pending', 'Running', ?, ?)",
        [$taskId, $timestamp, 'Allocated ' . implode(', ', array_column($devices, 'gpu_id')) . '.'],
    );
}
