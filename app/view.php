<?php
declare(strict_types=1);

function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function chip(string $status): string
{
    $color = ['Pending' => 'amber', 'Completed' => 'violet', 'Failed' => 'gray'][$status] ?? '';
    return '<span class="chip ' . $color . '">' . e($status) . '</span>';
}

$title = $view === 'task' ? 'Task ' . ($taskId ?? '') : ($navigation[$view] ?? 'Workspace unavailable');
$tab = $view === 'task' ? 'tasks' : $view;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Campus GPU</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<a href="#main" class="skip">Skip navigation</a>
<div class="shell">
    <aside>
        <a class="brand" href="./"><span class="mark" aria-hidden="true">◈</span>Campus GPU</a>
        <nav aria-label="Workspace">
            <?php foreach ($navigation as $route => $label): ?>
                <a class="navlink<?= $route === $tab ? ' active' : '' ?>" href="?view=<?= e($route) ?>"<?= $route === $tab ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </aside>
    <div>
        <header class="top">
            <div class="crumb">
                <details class="mobile">
                    <summary>Menu</summary>
                    <nav aria-label="Mobile workspace">
                        <?php foreach ($navigation as $route => $label): ?>
                            <a class="navlink<?= $route === $tab ? ' active' : '' ?>" href="?view=<?= e($route) ?>"<?= $route === $tab ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                        <?php endforeach; ?>
                    </nav>
                </details>
                <span>Campus GPU</span><b>/</b><?= e(ucfirst($role)) ?> workspace
            </div>
            <?php if ($actor): ?>
                <form action="?view=logout" method="post">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <button class="sign-out" type="submit">Sign out</button>
                </form>
            <?php endif; ?>
        </header>
        <main id="main">
            <div class="head">
                <div>
                    <h1><?= e($title) ?></h1>
                    <?php if ($actor): ?><p class="subtitle"><?= e($actor['name']) ?> · <?= e($actor['lab_name'] ?? 'Cluster administration') ?></p><?php endif; ?>
                </div>
                <?php if ($view === 'tasks'): ?><a class="btn" href="?view=request">Request GPUs</a><?php endif; ?>
                <?php if ($view === 'task'): ?><a class="btn secondary" href="?view=tasks">Back to my tasks</a><?php endif; ?>
            </div>

            <?php if ($error): ?><p role="alert" class="form-error"><?= e($error) ?></p><?php endif; ?>

            <?php if (!empty($_SESSION['notice'])): ?><p class="note" role="status"><?= e($_SESSION['notice']) ?></p><?php unset($_SESSION['notice']); endif; ?>
            <?php if ($view === 'login'): ?>
                <section class="panel login-panel">
                    <form action="?view=login" method="post">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <label class="field">Campus email <input name="email" type="email" autocomplete="username" maxlength="80" value="<?= e($email) ?>" required></label>
                        <label class="field">Password <input name="password" type="password" autocomplete="current-password" required></label>
                        <button type="submit">Sign in</button>
                    </form>
                </section>
            <?php elseif ($view === 'request'): ?>
                <div class="pair">
                    <section class="panel">
                        <h2>Compute request</h2>
                        <?php if (!$projects || !$policy): ?>
                            <p><?= $policy ? 'Your lab does not have any projects.' : 'Your lab does not have a GPU policy.' ?></p>
                        <?php else: ?>
                            <form action="?view=request" method="post">
                                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                <input type="hidden" name="request_token" value="<?= e($requestToken) ?>">
                                <label class="field">Project
                                    <select name="project" required>
                                        <option value="">Choose a project</option>
                                        <?php foreach ($projects as $project): ?>
                                            <option value="<?= e($project['project_id']) ?>"<?= $project['project_id'] === $values['project'] ? ' selected' : '' ?>><?= e($project['name']) ?> (<?= e($project['project_id']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="field">GPU count <input name="count" type="number" min="1" max="8" step="1" value="<?= e($values['count']) ?>" required></label>
                                <label class="field">Minimum memory per GPU (GB) <input name="vram" type="number" min="1" max="32767" step="1" value="<?= e($values['vram']) ?>" required></label>
                                <label class="field">Estimated duration (hours) <input name="hours" type="number" min="1" max="168" step="1" value="<?= e($values['hours']) ?>" required></label>
                                <button type="submit">Submit request</button>
                            </form>
                        <?php endif; ?>
                    </section>
                    <section class="panel">
                        <h2>Available to your lab</h2>
                        <dl>
                            <div><dt>Idle GPUs on writable online servers</dt><dd><?= count($freeDevices) ?></dd></div>
                            <?php if ($policy): ?>
                                <div><dt>Concurrent GPU limit</dt><dd><?= e($policy['max_gpu_count']) ?></dd></div>
                                <div><dt>Concurrent task limit</dt><dd><?= e($policy['max_concurrent_tasks']) ?></dd></div>
                                <div><dt><?= e($month->format('F')) ?> GPU-hours available</dt><dd><?= e(number_format(max(0, $policy['quota_hours'] - $gpuHours), 2)) ?> / <?= e($policy['quota_hours']) ?></dd></div>
                            <?php endif; ?>
                        </dl>
                        <p class="note">Every assigned GPU must meet the memory requirement. If the full request cannot fit available capacity, it stays in the queue.</p>
                    </section>
                </div>
            <?php elseif ($view === 'tasks'): ?>
                <?php if ($tasks): ?>
                    <div class="tablewrap" tabindex="0" role="region" aria-label="Recent tasks">
                        <table>
                            <thead><tr><th scope="col">Task</th><th scope="col">Project</th><th scope="col">Status</th><th scope="col">GPUs</th><th scope="col">Submitted</th></tr></thead>
                            <tbody>
                            <?php foreach ($tasks as $row): ?>
                                <tr>
                                    <td><a href="?view=task&amp;id=<?= e(rawurlencode($row['task_id'])) ?>"><?= e($row['task_id']) ?></a></td>
                                    <td><?= e($row['project']) ?></td><td><?= chip($row['status']) ?></td>
                                    <td><?= e($row['requested_gpu_count']) ?></td><td><?= e($row['submitted_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="panel">You have no GPU requests yet.</p>
                <?php endif; ?>
            <?php elseif ($view === 'task'): ?>
                <div class="pair task-summary">
                    <section class="panel">
                        <h2>Request summary</h2>
                        <dl>
                            <div><dt>Status</dt><dd><?= chip($task['status']) ?></dd></div>
                            <div><dt>Project</dt><dd><?= e($task['project']) ?></dd></div>
                            <div><dt>GPU count</dt><dd><?= e($task['requested_gpu_count']) ?></dd></div>
                            <div><dt>Minimum memory per GPU</dt><dd><?= e($task['requested_vram_gb']) ?> GB</dd></div>
                            <div><dt>Estimated duration</dt><dd><?= e($task['estimated_hours']) ?> h</dd></div>
                        </dl>
                        <?php if ($task['status'] === 'Pending'): ?><p class="note">This request is queued. GPUs will appear here after allocation.</p><?php endif; ?>
                    </section>
                    <section class="panel">
                        <h2>Task history</h2>
                        <?php foreach ($events as $event): ?>
                            <div class="step"><time><?= e($event['timestamp']) ?></time><div><?= chip($event['new_status']) ?> <span><?= e($event['remark']) ?></span></div></div>
                        <?php endforeach; ?>
                    </section>
                </div>
                <?php if ($allocations): ?>
                    <div class="sectionhead"><h2>Assigned GPUs</h2></div>
                    <div class="tablewrap" tabindex="0" role="region" aria-label="Assigned GPUs">
                        <table>
                            <thead><tr><th scope="col">GPU</th><th scope="col">Server</th><th scope="col">Model</th><th scope="col">Memory</th><th scope="col">Allocated</th><th scope="col">Released</th></tr></thead>
                            <tbody>
                            <?php foreach ($allocations as $device): ?>
                                <tr><td><?= e($device['gpu_id']) ?></td><td><?= e($device['hostname']) ?></td><td><?= e($device['model']) ?></td><td><?= e($device['vram_gb']) ?> GB</td><td><?= e($device['allocated_at']) ?></td><td><?= e($device['released_at'] ?? 'In use') ?></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php elseif ($view !== 'unavailable'): require __DIR__ . '/extra_view.php'; ?>
            <?php endif; ?>

            <footer>
                <span>Campus GPU Cluster Management System</span>
                <?php if ($view !== 'unavailable'): ?>
                    <span>Page database queries <?= e(number_format($db->queryMs, 2)) ?> ms<?= $submitQueryMs === null ? '' : ' · Submission queries ' . e(number_format($submitQueryMs, 2)) . ' ms' ?></span>
                <?php endif; ?>
            </footer>
        </main>
    </div>
</div>
</body>
</html>
