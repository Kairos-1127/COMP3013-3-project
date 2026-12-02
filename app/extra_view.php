<?php
function tokenInput(string $csrf): void { ?>
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
<?php }
function showTable(array $headings, array $rows): void { ?>
    <?php if (!$rows): ?><p class="panel">No records for this selection.</p><?php return; endif; ?>
    <div class="tablewrap" tabindex="0"><table><thead><tr>
    <?php foreach ($headings as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?>
    </tr></thead><tbody><?php foreach ($rows as $row): ?><tr>
    <?php foreach ($headings as $key=>$label): ?><td><?= e($row[$key]) ?></td><?php endforeach; ?>
    </tr><?php endforeach; ?></tbody></table></div>
<?php } ?>
<?php if ($view === 'overview'): ?>
<section class="hero"><div class="copy"><h2>Campus research cluster</h2><p>Find shared GPUs, request compute time and follow your task from queue to completion.</p><a class="btn" href="?view=<?= $role==='guest'?'login':($role==='student'?'request':($role==='teacher'?'projects':'operations')) ?>">Enter workspace →</a></div><svg aria-hidden="true" class="art" viewBox="0 0 420 210" preserveAspectRatio="xMidYMid slice">
              <g fill="none" stroke="#cbc3e1" stroke-width=".65">
                <path d="M-400 0l410 210 M-400 0l-410 210"/>
                <path d="M-375 0l410 210 M-375 0l-410 210"/>
                <path d="M-350 0l410 210 M-350 0l-410 210"/>
                <path d="M-325 0l410 210 M-325 0l-410 210"/>
                <path d="M-300 0l410 210 M-300 0l-410 210"/>
                <path d="M-275 0l410 210 M-275 0l-410 210"/>
                <path d="M-250 0l410 210 M-250 0l-410 210"/>
                <path d="M-225 0l410 210 M-225 0l-410 210"/>
                <path d="M-200 0l410 210 M-200 0l-410 210"/>
                <path d="M-175 0l410 210 M-175 0l-410 210"/>
                <path d="M-150 0l410 210 M-150 0l-410 210"/>
                <path d="M-125 0l410 210 M-125 0l-410 210"/>
                <path d="M-100 0l410 210 M-100 0l-410 210"/>
                <path d="M-75 0l410 210 M-75 0l-410 210"/>
                <path d="M-50 0l410 210 M-50 0l-410 210"/>
                <path d="M-25 0l410 210 M-25 0l-410 210"/>
                <path d="M0 0l410 210 M0 0l-410 210"/>
                <path d="M25 0l410 210 M25 0l-410 210"/>
                <path d="M50 0l410 210 M50 0l-410 210"/>
                <path d="M75 0l410 210 M75 0l-410 210"/>
                <path d="M100 0l410 210 M100 0l-410 210"/>
                <path d="M125 0l410 210 M125 0l-410 210"/>
                <path d="M150 0l410 210 M150 0l-410 210"/>
                <path d="M175 0l410 210 M175 0l-410 210"/>
                <path d="M200 0l410 210 M200 0l-410 210"/>
                <path d="M225 0l410 210 M225 0l-410 210"/>
                <path d="M250 0l410 210 M250 0l-410 210"/>
                <path d="M275 0l410 210 M275 0l-410 210"/>
                <path d="M300 0l410 210 M300 0l-410 210"/>
                <path d="M325 0l410 210 M325 0l-410 210"/>
                <path d="M350 0l410 210 M350 0l-410 210"/>
                <path d="M375 0l410 210 M375 0l-410 210"/>
                <path d="M400 0l410 210 M400 0l-410 210"/>
                <path d="M425 0l410 210 M425 0l-410 210"/>
                <path d="M450 0l410 210 M450 0l-410 210"/>
                <path d="M475 0l410 210 M475 0l-410 210"/>
                <path d="M500 0l410 210 M500 0l-410 210"/>
                <path d="M525 0l410 210 M525 0l-410 210"/>
                <path d="M550 0l410 210 M550 0l-410 210"/>
                <path d="M575 0l410 210 M575 0l-410 210"/>
                <path d="M600 0l410 210 M600 0l-410 210"/>
                <path d="M625 0l410 210 M625 0l-410 210"/>
                <path d="M650 0l410 210 M650 0l-410 210"/>
                <path d="M675 0l410 210 M675 0l-410 210"/>
                <path d="M700 0l410 210 M700 0l-410 210"/>
                <path d="M725 0l410 210 M725 0l-410 210"/>
                <path d="M750 0l410 210 M750 0l-410 210"/>
                <path d="M775 0l410 210 M775 0l-410 210"/>
                <path d="M800 0l410 210 M800 0l-410 210"/>
                <path d="M825 0l410 210 M825 0l-410 210"/>
              </g>
              <g fill="none" stroke="#a18ec5" stroke-width="1.3">
                <path d="m5 132 63-31 81 41 M25 176l65-33 39 19 M230 180l31 15 78-39 56 28 M280 107l55-27 49 24"/>
                <circle cx="5" cy="132" r="3"/>
                <circle cx="395" cy="184" r="3"/>
              </g>
              <g transform="translate(112 79)">
                <path d="m0 55 109 55 109-55-109-55Z" fill="#bab0df"/>
                <path d="m0 55 109 55v19L0 74Z" fill="#655680"/>
                <path d="m109 110 109-55v19l-109 55Z" fill="#82729d"/>
                <path d="m8 62 62 31" stroke="#c9b9de" stroke-width="3"/>
                <path d="m90 104 8 4" stroke="#a3f1d4" stroke-width="3"/>
                <path d="m125 108 66-33" stroke="#493c62" stroke-width="4"/>
              </g>
              <g transform="translate(112 52)">
                <path d="m0 55 109 55 109-55-109-55Z" fill="#bab0df"/>
                <path d="m0 55 109 55v19L0 74Z" fill="#655680"/>
                <path d="m109 110 109-55v19l-109 55Z" fill="#82729d"/>
                <path d="m8 62 62 31" stroke="#c9b9de" stroke-width="3"/>
                <path d="m90 104 8 4" stroke="#a3f1d4" stroke-width="3"/>
                <path d="m125 108 66-33" stroke="#493c62" stroke-width="4"/>
              </g>
              <g transform="translate(112 25)">
                <path d="m0 55 109 55 109-55-109-55Z" fill="#bab0df"/>
                <path d="m0 55 109 55v19L0 74Z" fill="#655680"/>
                <path d="m109 110 109-55v19l-109 55Z" fill="#82729d"/>
                <path d="m8 62 62 31" stroke="#c9b9de" stroke-width="3"/>
                <path d="m90 104 8 4" stroke="#a3f1d4" stroke-width="3"/>
                <path d="m125 108 66-33" stroke="#493c62" stroke-width="4"/>
                <path d="m38 49 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m43 46.5 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m48 44 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m53 41.5 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m58 39 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m63 36.5 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m68 34 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m73 31.5 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m78 29 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m83 26.5 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m88 24 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m93 21.5 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m98 19 69 35" stroke="#75698f" stroke-width="2"/>
                <path d="m134 66 20 10 23-12-20-10z" fill="#82729d"/>
              </g>
            </svg></section>
<div class="stats">
<?php foreach (['Servers'=>count($rows),'Installed GPUs'=>array_sum(array_column($rows,'devices')),'Available online'=>array_sum(array_column($rows,'available'))] as $k=>$v): ?>
<section class="stat"><span><?= e($k) ?></span><h2><?= e($v) ?></h2></section><?php endforeach; ?></div>
<h2>Server availability</h2><?php showTable(['hostname'=>'Server','status'=>'Status','devices'=>'GPUs','available'=>'Available'],$rows); ?>
<?php elseif ($view === 'servers'): ?>
<div class="tiles"><?php foreach ($rows as $r): ?><article class="card">
<?php if ($r['has_picture']): ?><img class="server-image" src="?view=photo&amp;id=<?= e($r['server_id']) ?>" alt="Device image for <?= e($r['hostname']) ?>"><?php endif; ?>
<h2><?= e($r['hostname']) ?></h2><p><?= e($r['models']) ?></p><dl><div><dt>Status</dt><dd><?= e($r['status']) ?></dd></div><div><dt>Available online</dt><dd><?= e($r['available']) ?> / <?= e($r['devices']) ?></dd></div></dl></article><?php endforeach; ?></div>
<?php elseif ($view === 'register'): ?>
<form method="post" class="panel login-panel"><?php tokenInput($csrf); ?>
<label class="field">Name<input name="name" required maxlength="40" autocomplete="name"></label>
<label class="field">Campus email<input name="email" type="email" required maxlength="80" autocomplete="email"></label>
<label class="field">Password (at least 8 characters)<input name="password" type="password" minlength="8" maxlength="72" required autocomplete="new-password"></label>
<label class="field">Research lab<select name="lab" required><option value="">Select lab</option><?php foreach ($labs as $l): ?><option value="<?= e($l['lab_id']) ?>"><?= e($l['lab_name']) ?></option><?php endforeach; ?></select></label>
<button>Create student account</button></form>
<?php elseif ($view === 'projects'): ?>
<p class="actions"><a class="btn" href="?view=new-project">Create project</a></p>
<?php showTable(['project_id'=>'ID','name'=>'Project','description'=>'Description','creator'=>'Created by'],$rows); ?>
<?php elseif ($view === 'new-project'): ?>
<form class="panel login-panel" method="post"><?php tokenInput($csrf); ?><label class="field">Project name<input name="name" maxlength="80" required></label><label class="field">Description<input name="description" maxlength="255"></label><button>Create project</button></form>
<?php elseif ($view === 'members'): showTable(['name'=>'Name','email'=>'Email','role'=>'Role'],$rows); ?>
<?php elseif ($view === 'usage'): ?>
<form class="panel" method="get"><input type="hidden" name="view" value="usage"><label class="field">Usage month<input type="month" name="month" required value="<?= e($month ?? '') ?>"></label><button>View usage</button></form><p class="note">GPU-hours count each allocated device separately, up to release or the current time. Two GPUs used for three hours contribute six GPU-hours.</p>
<?php showTable(['lab_name'=>'Lab','project'=>'Project','student'=>'Student','runs'=>'Tasks','hours'=>'GPU-hours'],$rows); ?>
<?php elseif ($view === 'operations'): ?>
<form class="actions" method="post"><?php tokenInput($csrf); ?><button name="action" value="dispatch">Check waiting tasks</button></form>
<h2>Running tasks</h2><div class="tablewrap"><table><thead><tr><th>Task</th><th>Project</th><th>GPUs</th><th>Finish run</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['task_id']) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['requested_gpu_count']) ?></td><td><form class="inline" method="post"><?php tokenInput($csrf); ?><input type="hidden" name="task" value="<?= e($r['task_id']) ?>"><button name="action" value="Completed">Complete</button><button class="secondary" name="action" value="Failed">Mark failed</button></form></td></tr><?php endforeach; ?></tbody></table></div>
<?php elseif ($view === 'policy'): ?>
<div class="tiles"><?php foreach ($rows as $r): ?><form class="panel" method="post"><?php tokenInput($csrf); ?><h2><?= e($r['lab_name']) ?></h2><input name="lab" type="hidden" value="<?= e($r['lab_id']) ?>">
<?php foreach ([['gpus','max_gpu_count','Concurrent GPUs',64],['tasks','max_concurrent_tasks','Concurrent tasks',64],['quota','quota_hours','Monthly GPU-hours',1000000],['priority','priority','Queue priority (1 first)',4]] as [$name,$key,$label,$max]): ?><label class="field"><?= e($label) ?><input type="number" name="<?= e($name) ?>" min="1" max="<?= e($max) ?>" value="<?= e($r[$key]) ?>" required></label><?php endforeach; ?>
<button>Save policy</button></form><?php endforeach; ?></div>
<?php elseif ($view === 'hardware'): ?>
<form class="panel login-panel" method="post" enctype="multipart/form-data"><?php tokenInput($csrf); ?>
<label class="field">Server<select name="server"><?php foreach ($rows as $r): ?><option value="<?= e($r['server_id']) ?>"><?= e($r['hostname']) ?></option><?php endforeach; ?></select></label>
<label class="field">Device image (PNG, up to 1 MB)<input type="file" name="picture" accept="image/png" required></label><button>Save image</button></form>
<?php endif; ?>
