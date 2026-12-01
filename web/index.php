<?php
declare(strict_types=1);

require __DIR__ . '/../app/database.php';
require __DIR__ . '/../app/gpu_requests.php';

ini_set('session.use_strict_mode', '1');
session_name('campus_gpu_session');
session_set_cookie_params([
    'httponly' => true,
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function field(array $source, string $name): string
{
    return is_string($source[$name] ?? null) ? trim($source[$name]) : '';
}

function go(string $target): never
{
    header('Location: ' . $target, true, 303);
    exit;
}

function csrfValid(string $token): bool
{
    return hash_equals($token, field($_POST, 'csrf'));
}

$view = field($_GET, 'view') ?: 'tasks';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$student = null;
$error = null;
$email = '';
$values = ['project' => '', 'count' => '1', 'vram' => '24', 'hours' => '1'];
$submitQueryMs = null;

try {
    $db = new Database();
    if (isset($_SESSION['student'])) {
        $student = $db->query(
            "SELECT u.user_id, u.name, u.lab_id, l.lab_name FROM `User` u JOIN Lab l ON l.lab_id = u.lab_id
             WHERE u.user_id = ? AND u.role = 'student'",
            [$_SESSION['student']],
        )->fetch() ?: null;
    }

    if ($post && $view === 'logout') {
        if (!csrfValid($csrf)) {
            http_response_code(403);
            $error = 'This session form has expired.';
            $view = $student ? 'tasks' : 'login';
        } else {
            $_SESSION = [];
            session_regenerate_id(true);
            go('?view=login');
        }
    }

    if (!$student) {
        unset($_SESSION['student']);
        if ($view !== 'login') {
            go('?view=login');
        }
        if ($post) {
            $email = field($_POST, 'email');
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            if (!csrfValid($csrf)) {
                http_response_code(403);
                $error = 'This sign-in form has expired. Please try again.';
            } else {
                $account = $db->query('SELECT user_id, role, password_hash FROM `User` WHERE email = ?', [$email])->fetch();
                // The course seed stores SHA-256 hashes; sign in with those existing student accounts.
                if (!$account || $account['role'] !== 'student' || !hash_equals($account['password_hash'], hash('sha256', $password))) {
                    http_response_code(401);
                    $error = 'Use a valid student email and password.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION = ['student' => $account['user_id']];
                    go('?view=tasks');
                }
            }
        }
    } else {
        if ($view === 'login') {
            go('?view=tasks');
        }
        switch ($view) {
            case 'request':
                $requestToken = $_SESSION['request_token'] ??= bin2hex(random_bytes(32));
                if ($post) {
                    foreach (array_keys($values) as $key) {
                        $values[$key] = field($_POST, $key);
                    }
                    if (!csrfValid($csrf)) {
                        http_response_code(403);
                        $error = 'This request form has expired.';
                    } elseif (!hash_equals($requestToken, field($_POST, 'request_token'))) {
                        http_response_code(409);
                        $error = 'This form has already been submitted. Check My tasks before submitting again.';
                    } else {
                        $count = filter_var($values['count'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 8]]);
                        $vram = filter_var($values['vram'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 32767]]);
                        $hours = filter_var($values['hours'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 168]]);
                        try {
                            if (!$count || !$vram || !$hours || $values['project'] === '' || strlen($values['project']) > 4) {
                                throw new RequestRejected('Select a project and enter a valid GPU count, memory and duration.');
                            }
                            $before = $db->queryMs;
                            $taskId = recordRequest($db, $student, $values['project'], $count, $vram, $hours);
                            unset($_SESSION['request_token']);
                            $_SESSION['submitted'] = ['id' => $taskId, 'query_ms' => $db->queryMs - $before];
                            go('?view=task&id=' . rawurlencode($taskId));
                        } catch (RequestRejected $rejection) {
                            http_response_code(422);
                            $error = $rejection->getMessage();
                        }
                    }
                }
                $projects = $db->query('SELECT project_id, name FROM Project WHERE lab_id = ? ORDER BY name, project_id', [$student['lab_id']])->fetchAll();
                $policy = $db->query('SELECT max_gpu_count, max_concurrent_tasks, quota_hours FROM LabPolicy WHERE lab_id = ?', [$student['lab_id']])->fetch();
                $freeDevices = availableGpus($db, $student['lab_id']);
                $now = campusNow();
                $month = monthStart($now);
                $gpuHours = monthlyGpuSeconds($db, $student['lab_id'], $month, $now) / 3600;
                break;
            case 'tasks':
                $tasks = $db->query(
                    'SELECT t.task_id, p.name AS project, t.status, t.requested_gpu_count, t.submitted_at
                     FROM Task t JOIN Project p ON p.project_id = t.project_id
                     WHERE t.submitted_by = ? ORDER BY t.submitted_at DESC, t.task_id DESC LIMIT 50',
                    [$student['user_id']],
                )->fetchAll();
                break;
            case 'task':
                $taskId = field($_GET, 'id');
                $task = $db->query(
                    'SELECT t.*, p.name AS project FROM Task t JOIN Project p ON p.project_id = t.project_id
                     WHERE t.task_id = ? AND t.submitted_by = ?',
                    [$taskId, $student['user_id']],
                )->fetch();
                if (!$task) {
                    http_response_code(404);
                    $error = 'That task is unavailable in your workspace.';
                    $view = 'unavailable';
                    break;
                }
                $allocations = $db->query(
                    'SELECT g.gpu_id, g.model, g.vram_gb, s.hostname, a.allocated_at, a.released_at
                     FROM Allocation a JOIN GPU g ON g.gpu_id = a.gpu_id JOIN Server s ON s.server_id = g.server_id
                     WHERE a.task_id = ? ORDER BY a.allocated_at, a.allocation_id',
                    [$taskId],
                )->fetchAll();
                $events = $db->query('SELECT new_status, `timestamp`, remark FROM TaskEvent WHERE task_id = ? ORDER BY `timestamp`, event_id', [$taskId])->fetchAll();
                if (($_SESSION['submitted']['id'] ?? null) === $taskId) {
                    $submitQueryMs = $_SESSION['submitted']['query_ms'];
                }
                break;
            default:
                http_response_code(404);
                $error = 'That page is unavailable.';
                $view = 'unavailable';
        }
    }
} catch (Throwable $failure) {
    error_log((string) $failure);
    http_response_code(503);
    $error = 'The workspace could not reach its database. Please try again.';
    $view = 'unavailable';
}

require __DIR__ . '/../app/view.php';
