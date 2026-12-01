#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
COMP3013 2026 Fall - Group 8
gen_data.py : generate the bulk data for the campus GPU cluster database.

Idea (same as the course sample generator.c):
  loop N times -> pick random values inside the allowed domain -> print INSERT.

What is different from the sample:
  1. the values must respect the foreign keys (project belongs to a lab,
     task belongs to a project, allocation points to a real GPU),
  2. one GPU can serve many tasks over time, but its allocation intervals
     must never overlap,
  3. Task.status must agree with the last TaskEvent row.

Run:
    python gen_data.py
It writes insert.sql next to this file. Then import it:
    C:\\xampp\\mysql\\bin\\mysql -u root campus_gpu < insert.sql
"""

import random
import datetime as dt
import os
import sys

random.seed(8)

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, 'insert.sql')

# ----------------------------------------------------------------------
# time window of the generated history
# ----------------------------------------------------------------------
START = dt.datetime(2024, 1, 1, 0, 0, 0)
END = dt.datetime(2026, 11, 30, 0, 0, 0)
NOW = dt.datetime(2026, 11, 30, 20, 0, 0)

# ----------------------------------------------------------------------
# fixed reference data (must be the same as seed.sql)
# ----------------------------------------------------------------------
LABS = ['L01', 'L02', 'L03', 'L04', 'L05']
LAB_WEIGHT = [0.30, 0.22, 0.18, 0.15, 0.15]

# gpu_id, server_id, vram_gb
GPUS = [
    ('G0101', 'S01', 80), ('G0102', 'S01', 80), ('G0103', 'S01', 80), ('G0104', 'S01', 80),
    ('G0105', 'S01', 40), ('G0106', 'S01', 40), ('G0107', 'S01', 40), ('G0108', 'S01', 40),
    ('G0201', 'S02', 80), ('G0202', 'S02', 80), ('G0203', 'S02', 80), ('G0204', 'S02', 80),
    ('G0205', 'S02', 32), ('G0206', 'S02', 32), ('G0207', 'S02', 32), ('G0208', 'S02', 32),
    ('G0301', 'S03', 24), ('G0302', 'S03', 24), ('G0303', 'S03', 24), ('G0304', 'S03', 24),
    ('G0401', 'S04', 32), ('G0402', 'S04', 32), ('G0403', 'S04', 32), ('G0404', 'S04', 32),
]

# servers a lab may use (read-write in seed.sql).  A lab with no read-write
# server falls back to the two online servers, so the generator never dies.
ACCESS = {
    'L01': {'S01', 'S02'},
    'L02': {'S02'},
    'L03': set(),
    'L04': set(),
    'L05': {'S01'},
}
ONLINE = {'S01', 'S02'}
for lab in LABS:
    if not ACCESS[lab]:
        ACCESS[lab] = set(ONLINE)

USABLE_GPUS = [g for g in GPUS if g[1] in ONLINE]

FIRST = ['Li', 'Wang', 'Zhang', 'Liu', 'Chen', 'Yang', 'Zhao', 'Huang', 'Zhou', 'Wu',
         'Xu', 'Sun', 'Ma', 'Zhu', 'Hu', 'Guo', 'He', 'Gao', 'Lin', 'Luo']
LAST = ['Na', 'Wei', 'Lei', 'Min', 'Jie', 'Hao', 'Yan', 'Tao', 'Peng', 'Xin',
        'Yu', 'Qing', 'Bo', 'Fang', 'Kai', 'Rui', 'Shan', 'Ming', 'Lan', 'Jun']

SUBJECTS = ['Image Classification', 'Object Detection', 'Medical Segmentation',
            'Text Classification', 'Language Model', 'Query Optimisation',
            'Robot Control', 'Speech Recognition', 'Graph Neural Network',
            'Video Understanding', 'Molecular Simulation', 'Recommendation']

N_USERS = 2000
N_PROJECTS = 200
N_TASKS = 60000
N_RUNNING = 15
N_PENDING = 5


def rand_time(a, b):
    """random datetime in [a, b)"""
    secs = int((b - a).total_seconds())
    return a + dt.timedelta(seconds=random.randrange(secs))


def sql_dt(t):
    return "'" + t.strftime('%Y-%m-%d %H:%M:%S') + "'"


# ----------------------------------------------------------------------
# 1. users
# ----------------------------------------------------------------------
users = []            # user_id, lab_id, name, email, role, created_at
users_by_lab = {lab: [] for lab in LABS}
teachers_by_lab = {lab: [] for lab in LABS}

uids = 8
for i in range(N_USERS):
    lab = random.choices(LABS, weights=LAB_WEIGHT)[0]
    uid = 'U%04d' % uids
    uids += 1
    name = random.choice(FIRST) + ' ' + random.choice(LAST)
    email = uid.lower() + '@campus.edu'
    role = 'teacher' if random.random() < 0.10 else 'student'
    created = rand_time(START, START + dt.timedelta(days=120))
    users.append((uid, lab, name, email, role, created))
    users_by_lab[lab].append(uid)
    if role == 'teacher':
        teachers_by_lab[lab].append(uid)

# every lab needs at least one teacher so a project can be created
for lab in LABS:
    if not teachers_by_lab[lab]:
        teacher = random.choice(users_by_lab[lab])
        idx = next(i for i, u in enumerate(users) if u[0] == teacher)
        u = list(users[idx])
        u[4] = 'teacher'
        users[idx] = tuple(u)
        teachers_by_lab[lab].append(teacher)
        users_by_lab[lab].append(teacher)

# ----------------------------------------------------------------------
# 2. projects
# ----------------------------------------------------------------------
projects = []          # project_id, lab_id, created_by, name, created_at
projects_by_lab = {lab: [] for lab in LABS}

pid = 5
for i in range(N_PROJECTS):
    lab = random.choices(LABS, weights=LAB_WEIGHT)[0]
    p = 'P%03d' % pid
    pid += 1
    creator = random.choice(teachers_by_lab[lab])
    name = random.choice(SUBJECTS) + ' ' + random.choice(['Study', 'Project', 'Benchmark', 'Experiment'])
    created = rand_time(START, START + dt.timedelta(days=300))
    projects.append((p, lab, creator, name, created))
    projects_by_lab[lab].append(p)

project_lab = {p[0]: p[1] for p in projects}
project_created = {p[0]: p[4] for p in projects}

# ----------------------------------------------------------------------
# 3. tasks + allocations + events
# ----------------------------------------------------------------------
# next_free[gpu] = the first moment the GPU is free again
next_free = {g[0]: START for g in USABLE_GPUS}

# seed.sql already holds some GPUs: T1042 and T1044 are still running, so
# G0101, G0102 and G0201..G0204 must never be handed out again, otherwise
# the unique key uq_alloc_one_active stops the import.
SEED_BUSY = ['G0101', 'G0102', 'G0201', 'G0202', 'G0203', 'G0204']
for gid in SEED_BUSY:
    if gid in next_free:
        next_free[gid] = dt.datetime(9999, 1, 1)

# released demo allocations only block the time before their release
for gid, released in [('G0105', dt.datetime(2026, 11, 24, 4, 10)),
                      ('G0106', dt.datetime(2026, 11, 24, 4, 10))]:
    if gid in next_free:
        next_free[gid] = released

# GPUs that seed keeps busy for ever are not part of the free pool
BUSY = set(SEED_BUSY)
POOL = [gid for gid in next_free if gid not in BUSY]
gpu_vram = {g[0]: g[2] for g in USABLE_GPUS}
gpu_server = {g[0]: g[1] for g in USABLE_GPUS}

VRAM_CHOICES = [(24, 0.40), (32, 0.20), (40, 0.25), (80, 0.15)]
GPU_COUNT_CHOICES = [(1, 0.80), (2, 0.15), (3, 0.04), (4, 0.01)]

tasks = []             # task_id, project, user, gpus, vram, hours, status, submitted
allocations = []       # task_id, gpu_id, allocated_at, released_at
events = []            # task_id, old, new, time, remark

# reserve the last tasks for the Running / Pending states
special = [('Running', N_RUNNING), ('Pending', N_PENDING)]
special_ids = set()
for status, n in special:
    for _ in range(n):
        special_ids.add(('special', status))

task_rows = []
for i in range(N_TASKS):
    tid = 'T%06d' % (100000 + i)
    project = random.choice(projects)[0]
    lab = project_lab[project]
    submitter = random.choice(users_by_lab[lab])
    n_gpu = random.choices([c[0] for c in GPU_COUNT_CHOICES],
                           weights=[c[1] for c in GPU_COUNT_CHOICES])[0]
    vram = random.choices([c[0] for c in VRAM_CHOICES],
                          weights=[c[1] for c in VRAM_CHOICES])[0]
    hours = round(random.uniform(0.5, 2.5), 1)
    submitted = rand_time(START + dt.timedelta(days=1), END - dt.timedelta(days=1))
    task_rows.append([tid, project, submitter, n_gpu, vram, hours, 'Completed', submitted, lab])

task_rows.sort(key=lambda r: r[7])

# the last N tasks are Running / Pending, so they are the newest ones
for idx, row in enumerate(task_rows):
    if idx >= N_TASKS - (N_RUNNING + N_PENDING):
        row[6] = 'Running' if idx < N_TASKS - N_PENDING else 'Pending'

for row in task_rows:
    tid, project, submitter, n_gpu, vram, hours, status, submitted, lab = row

    if status == 'Pending':
        tasks.append((tid, project, submitter, n_gpu, vram, hours, status, submitted))
        events.append((tid, None, 'Pending', submitted, 'Task created, waiting for a GPU'))
        continue

    # candidate GPUs: same lab access, enough VRAM
    allowed_servers = ACCESS[lab]
    cand = [gid for gid in POOL if gpu_server[gid] in allowed_servers
            and gpu_vram[gid] >= vram]
    if len(cand) < n_gpu:                       # relax the vram requirement
        cand = [gid for gid in POOL if gpu_server[gid] in allowed_servers]
    if len(cand) < n_gpu:                       # relax the lab access too
        cand = [gid for gid in POOL if gpu_vram[gid] >= vram] or list(POOL)
    if not cand:
        cand = list(POOL)

    # earliest free GPUs, then wait until all of them are free at the same time
    cand.sort(key=lambda g: next_free[g])
    chosen = cand[:n_gpu]
    start = max(next_free[g] for g in chosen)
    if start < submitted:
        start = submitted
    duration = dt.timedelta(hours=hours)

    # a task can never start in the future: if the cluster is still full,
    # it stays in the queue instead of getting an impossible date
    if start + duration > NOW:
        tasks.append((tid, project, submitter, n_gpu, vram, hours, 'Pending', submitted))
        events.append((tid, None, 'Pending', submitted, 'Task created, waiting for a GPU'))
        continue

    if status == 'Running':
        continue        # handled after the loop, they must hold a GPU right now

    released = start + duration
    gap = dt.timedelta(minutes=random.randint(5, 40))
    for g in chosen:
        next_free[g] = released + gap

    for g in chosen:
        allocations.append((tid, g, start, released))

    final = 'Completed' if random.random() < 0.95 else 'Failed'
    tasks.append((tid, project, submitter, n_gpu, vram, hours, final, submitted))
    events.append((tid, None, 'Pending', submitted, 'Task created'))
    events.append((tid, 'Pending', 'Running', start, 'Allocated ' + ', '.join(chosen)))
    if released is not None:
        remark = 'Finished normally' if final == 'Completed' else 'Process stopped with an error'
        events.append((tid, 'Running', final, released, remark))

# ----------------------------------------------------------------------
# 3b. the Running tasks: each one holds one GPU right now
# ----------------------------------------------------------------------
running_used = set()
for row in task_rows:
    if row[6] != 'Running':
        continue
    tid, project, submitter, n_gpu, vram, hours, status, submitted, lab = row
    cand = [g for g in POOL
            if gpu_server[g] in ACCESS[lab]
            and gpu_vram[g] >= vram
            and g not in running_used
            and next_free[g] < NOW]
    if not cand:
        # no free GPU: the task is still waiting
        tasks.append((tid, project, submitter, 1, vram, hours, 'Pending', submitted))
        events.append((tid, None, 'Pending', submitted, 'Task created, waiting for a GPU'))
        continue
    g = cand[0]
    start = NOW - dt.timedelta(minutes=random.randint(40, 180))
    if start < next_free[g]:
        start = next_free[g] + dt.timedelta(minutes=5)
    running_used.add(g)
    next_free[g] = NOW + dt.timedelta(days=3650)
    allocations.append((tid, g, start, None))
    tasks.append((tid, project, submitter, 1, vram, hours, 'Running', submitted))
    events.append((tid, None, 'Pending', submitted, 'Task created'))
    events.append((tid, 'Pending', 'Running', start, 'Allocated ' + g))

# ----------------------------------------------------------------------
# 3c. self check: the invariants must hold before we write the file
# ----------------------------------------------------------------------
from collections import defaultdict

by_gpu = defaultdict(list)
for tid, gid, s, r in allocations:
    by_gpu[gid].append((s, r if r else dt.datetime(9999, 1, 1)))

overlaps = 0
for gid in by_gpu:
    iv = sorted(by_gpu[gid])
    for (s1, e1), (s2, e2) in zip(iv, iv[1:]):
        if s2 < e1:
            overlaps += 1

active = defaultdict(int)
for tid, gid, s, r in allocations:
    if r is None:
        active[gid] += 1

task_submit = {t[0]: t[7] for t in tasks}
task_status = {t[0]: t[6] for t in tasks}
user_lab = {u[0]: u[1] for u in users}
proj_lab = {p[0]: p[1] for p in projects}

bad_time = sum(1 for tid, gid, s, r in allocations
               if s < task_submit[tid] or (r is not None and r <= s))
bad_status = 0
last = {}
for tid, old, new, when, remark in events:
    last[tid] = new
for tid, st in task_status.items():
    if last.get(tid) != st:
        bad_status += 1

bad_lab = sum(1 for tid, project, submitter, *rest in tasks
              if user_lab[submitter] != proj_lab[project])

# the GPUs that seed.sql keeps busy must never appear in the generated file
bad_seed = sum(1 for tid, gid, s, r in allocations if gid in BUSY)

# nothing may happen in the future
future_alloc = sum(1 for tid, gid, s, r in allocations
                   if s > NOW or (r is not None and r > NOW))
future_event = sum(1 for tid, old, new, when, remark in events if when > NOW)

errors = []
if overlaps:
    errors.append('overlapping allocations: %d' % overlaps)
if any(v > 1 for v in active.values()):
    errors.append('GPU with more than one active allocation')
if bad_time:
    errors.append('allocation outside the task time: %d' % bad_time)
if bad_status:
    errors.append('task status != last event: %d' % bad_status)
if bad_lab:
    errors.append('submitter not in the project lab: %d' % bad_lab)
if bad_seed:
    errors.append('allocation on a GPU that seed already holds: %d' % bad_seed)
if future_alloc:
    errors.append('allocation in the future: %d' % future_alloc)
if future_event:
    errors.append('event in the future: %d' % future_event)

if errors:
    for e in errors:
        print('INVARIANT FAILED:', e)
    sys.exit(1)
print('self check  : OK (no overlap, one active allocation per GPU, status and lab consistent)')

# ----------------------------------------------------------------------
# 4. write the SQL file
# ----------------------------------------------------------------------
def write_batch(fh, table, columns, rows, batch=500):
    for i in range(0, len(rows), batch):
        chunk = rows[i:i + batch]
        fh.write('INSERT INTO %s (%s) VALUES\n' % (table, columns))
        fh.write(',\n'.join(chunk))
        fh.write(';\n')


def val(x):
    if x is None:
        return 'NULL'
    if isinstance(x, dt.datetime):
        return sql_dt(x)
    if isinstance(x, (int, float)):
        return str(x)
    return "'" + str(x).replace("'", "''") + "'"


user_rows = []
for uid, lab, name, email, role, created in users:
    user_rows.append('(%s,%s,%s,%s,SHA2(%s,256),%s,%s)' % (
        val(uid), val(lab), val(name), val(email), val('123456'), val(role), val(created)))

project_rows = []
for p, lab, creator, name, created in projects:
    project_rows.append('(%s,%s,%s,%s,%s)' % (
        val(p), val(lab), val(creator), val(name), val(created)))

task_rows_sql = []
for tid, project, submitter, n_gpu, vram, hours, status, submitted in tasks:
    task_rows_sql.append('(%s,%s,%s,%d,%d,%.1f,%s,%s)' % (
        val(tid), val(project), val(submitter), n_gpu, vram, hours, val(status), val(submitted)))

alloc_rows = []
for tid, gid, start, released in allocations:
    alloc_rows.append('(%s,%s,%s,%s)' % (val(tid), val(gid), val(start), val(released)))

event_rows = []
for tid, old, new, when, remark in events:
    event_rows.append('(%s,%s,%s,%s,%s)' % (
        val(tid), val(old), val(new), val(when), val(remark)))

with open(OUT, 'w', encoding='utf-8', newline='\n') as fh:
    fh.write('-- generated by gen_data.py, do not edit by hand\n')
    fh.write('USE campus_gpu;\n')
    fh.write('SET autocommit = 0;\n\n')

    write_batch(fh, '`User`',
                'user_id, lab_id, name, email, password_hash, role, created_at', user_rows)
    write_batch(fh, 'Project',
                'project_id, lab_id, created_by, name, created_at', project_rows)
    write_batch(fh, 'Task',
                'task_id, project_id, submitted_by, requested_gpu_count, '
                'requested_vram_gb, estimated_hours, status, submitted_at', task_rows_sql)
    write_batch(fh, 'Allocation',
                'task_id, gpu_id, allocated_at, released_at', alloc_rows)
    write_batch(fh, 'TaskEvent',
                'task_id, old_status, new_status, `timestamp`, remark', event_rows)

    fh.write('\nCOMMIT;\n')

print('users      : %d' % len(users))
print('projects   : %d' % len(projects))
print('tasks      : %d' % len(tasks))
print('allocations: %d' % len(allocations))
print('events     : %d' % len(events))
print('total rows : %d' % (len(users) + len(projects) + len(tasks) + len(allocations) + len(events)))
print('written    : %s (%.1f MB)' % (OUT, os.path.getsize(OUT) / 1024.0 / 1024.0))
