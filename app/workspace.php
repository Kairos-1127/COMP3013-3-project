<?php
declare(strict_types=1);

function navigation(string $role): array
{
    $shared = ['overview' => 'Cluster overview', 'servers' => 'Server inventory'];
    return $shared + match ($role) {
        'student' => ['request' => 'Request GPUs', 'tasks' => 'My tasks'],
        'teacher' => ['projects' => 'Lab projects', 'new-project' => 'Create project', 'members' => 'Lab members', 'usage' => 'Usage report'],
        'admin' => ['operations' => 'Task operations', 'policy' => 'Lab policies', 'hardware' => 'Device images', 'usage' => 'Usage report'],
        default => ['login' => 'Sign in', 'register' => 'Student registration'],
    };
}

function numberField(string $name, int $min, int $max): int
{
    $v = filter_var(field($_POST, $name), FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if ($v === false) throw new RequestRejected('Enter a number within the displayed range.');
    return $v;
}

function notice(string $message, string $view): never
{
    $_SESSION['notice'] = $message;
    go('?view=' . $view);
}

function schedulePending(Database $db): int
{
    $started = 0;
    $now = campusNow();
    $policies = $db->query('SELECT * FROM LabPolicy ORDER BY priority,lab_id FOR UPDATE')->fetchAll();
    // For each lab, select the oldest request that can fit its actual free devices.
    // Recalculate eligibility after each successful dispatch.
    foreach ($policies as $policy) {
        $lab = $policy['lab_id'];
        while ($free = availableGpus($db, $lab)) {
            $running = $db->query("SELECT COUNT(*) FROM Task t JOIN LabProject p USING(project_id) WHERE p.lab_id=? AND t.status='Running'", [$lab])->fetchColumn();
            $occupied = $db->query("SELECT COUNT(*) FROM Allocation a JOIN Task t USING(task_id) JOIN LabProject p USING(project_id) WHERE p.lab_id=? AND a.released_at IS NULL", [$lab])->fetchColumn();
            $limit = min(count($free), $policy['max_gpu_count'] - $occupied);
            if ($running >= $policy['max_concurrent_tasks'] || $limit < 1) break;
            $candidates = $db->query("SELECT t.task_id,t.requested_gpu_count,t.requested_vram_gb,t.estimated_hours FROM Task t JOIN LabProject p USING(project_id) WHERE p.lab_id=? AND t.status='Pending' AND t.requested_gpu_count<=? AND t.requested_vram_gb<=? ORDER BY t.submitted_at,t.task_id", [$lab,$limit,max(array_column($free,'vram_gb'))]);
            $selected = false;
            $overBudget = [];
            foreach ($candidates as $task) {
                $count = (int)$task['requested_gpu_count'];
                $hours = (int)$task['estimated_hours'];
                $key = "$count/$hours";
                if (isset($overBudget[$key])) continue;
                $devices = array_slice(array_filter($free, fn($g) => $g['vram_gb'] >= $task['requested_vram_gb']), 0, $count);
                if (count($devices) < $count) continue;
                try { assertMonthlyQuota($db,$lab,(int)$policy['quota_hours'],$count,$hours,$now); }
                catch (RequestRejected) { $overBudget[$key] = true; continue; }
                $id = $task['task_id'];
                $db->query("UPDATE Task SET status='Running' WHERE task_id=? AND status='Pending'", [$id]);
                assignDevices($db,$id,$devices,sqlDate($now));
                $started++;
                $selected = true;
                break;
            }
            if (!$selected) break;
        }
    }
    return $started;
}

function operateQueue(Database $db, string $action, string $id): int
{
    $db->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $db->pdo->beginTransaction();
    try {
        $db->query('SELECT gpu_id FROM GPU FORCE INDEX (PRIMARY) ORDER BY gpu_id FOR UPDATE')->fetchAll();
        if ($action !== 'dispatch') {
            if (!in_array($action,['Completed','Failed'],true)) throw new RequestRejected('Unknown task outcome.');
            $task = $db->query('SELECT status FROM Task WHERE task_id=? FOR UPDATE',[$id])->fetchColumn();
            if ($task !== 'Running') throw new RequestRejected('Only a running task can be finished.');
            $now = sqlDate(campusNow());
            $alloc = $db->query('SELECT gpu_id,allocated_at FROM Allocation WHERE task_id=? AND released_at IS NULL',[$id])->fetchAll();
            foreach ($alloc as $a) {
                if ($a['allocated_at'] >= $now) throw new RequestRejected('Wait until the run has lasted at least one second.');
                $db->query("UPDATE GPU SET status='idle' WHERE gpu_id=? AND status='busy'",[$a['gpu_id']]);
            }
            $db->query('UPDATE Allocation SET released_at=? WHERE task_id=? AND released_at IS NULL',[$now,$id]);
            $db->query('UPDATE Task SET status=? WHERE task_id=?',[$action,$id]);
            $db->query("INSERT INTO TaskEvent(task_id,old_status,new_status,`timestamp`,remark) VALUES(?,'Running',?,?,?)",[$id,$action,$now,'Operator closed the run and released its GPUs.']);
        }
        $started = schedulePending($db);
        $db->pdo->commit();
        return $started;
    } catch (Throwable $error) {
        $db->pdo->rollBack();
        throw $error;
    }
}
