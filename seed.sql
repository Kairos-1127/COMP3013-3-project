-- =====================================================================
-- COMP3013 2026 Fall - Group 8
-- Campus GPU Cluster Management System
-- seed.sql : the small fixed tables + a few demo rows
--
-- Run AFTER schema.sql:
--   mysql -u root -p campus_gpu < seed.sql
--
-- The demo account password of every user below is:  123456
-- stored as SHA2('123456', 256).
-- =====================================================================

USE campus_gpu;

-- ---------------------------------------------------------------------
-- Labs
-- ---------------------------------------------------------------------
INSERT INTO Lab (lab_id, lab_name, description) VALUES
('L01', 'AI Vision Lab',      'Image segmentation, object detection and video analysis'),
('L02', 'NLP Lab',            'Large language models and Chinese text processing'),
('L03', 'Data Systems Lab',   'Database engines, query optimisation and storage'),
('L04', 'Robotics Lab',       'Robot perception and reinforcement learning'),
('L05', 'HPC Lab',            'Numerical simulation and parallel computing');

-- ---------------------------------------------------------------------
-- One policy per lab
-- quota_hours is set from the measured November usage, so that every lab
-- stays inside its limit (L01 and L02 are close to the cap on purpose).
-- ---------------------------------------------------------------------
INSERT INTO LabPolicy (lab_id, max_gpu_count, max_concurrent_tasks, quota_hours, priority) VALUES
('L01', 8, 6, 1300, 1),
('L02', 6, 4, 1500, 2),
('L03', 4, 3,  600, 3),
('L04', 4, 3,  600, 4),
('L05', 8, 6, 1500, 2);

-- ---------------------------------------------------------------------
-- Servers
-- ---------------------------------------------------------------------
INSERT INTO Server (server_id, hostname, ip_address, status) VALUES
('S01', 'gpu-node01', '10.20.1.11', 'online'),
('S02', 'gpu-node02', '10.20.1.12', 'online'),
('S03', 'gpu-node03', '10.20.1.13', 'maintenance'),
('S04', 'gpu-node04', '10.20.1.14', 'offline');

-- ---------------------------------------------------------------------
-- GPUs (24 in total)
-- ---------------------------------------------------------------------
INSERT INTO GPU (gpu_id, server_id, model, vram_gb, status) VALUES
('G0101', 'S01', 'A100',     80, 'busy'),
('G0102', 'S01', 'A100',     80, 'busy'),
('G0103', 'S01', 'A100',     80, 'idle'),
('G0104', 'S01', 'A100',     80, 'idle'),
('G0105', 'S01', 'A100',     40, 'idle'),
('G0106', 'S01', 'A100',     40, 'idle'),
('G0107', 'S01', 'A100',     40, 'idle'),
('G0108', 'S01', 'A100',     40, 'idle'),
('G0201', 'S02', 'A100',     80, 'busy'),
('G0202', 'S02', 'A100',     80, 'busy'),
('G0203', 'S02', 'A100',     80, 'busy'),
('G0204', 'S02', 'A100',     80, 'busy'),
('G0205', 'S02', 'V100',     32, 'idle'),
('G0206', 'S02', 'V100',     32, 'idle'),
('G0207', 'S02', 'V100',     32, 'idle'),
('G0208', 'S02', 'V100',     32, 'idle'),
('G0301', 'S03', 'RTX 4090', 24, 'idle'),
('G0302', 'S03', 'RTX 4090', 24, 'idle'),
('G0303', 'S03', 'RTX 4090', 24, 'idle'),
('G0304', 'S03', 'RTX 4090', 24, 'idle'),
('G0401', 'S04', 'V100',     32, 'offline'),
('G0402', 'S04', 'V100',     32, 'offline'),
('G0403', 'S04', 'V100',     32, 'offline'),
('G0404', 'S04', 'V100',     32, 'offline');

-- ---------------------------------------------------------------------
-- Which lab may use which server
-- ---------------------------------------------------------------------
INSERT INTO LabServerAccess (lab_id, server_id, access_level) VALUES
('L01', 'S01', 'read-write'),
('L01', 'S02', 'read-write'),
('L02', 'S02', 'read-write'),
('L03', 'S04', 'read'),
('L04', 'S03', 'read'),
('L05', 'S01', 'read-write');

-- ---------------------------------------------------------------------
-- Users (password = 123456)
-- ---------------------------------------------------------------------
INSERT INTO `User` (user_id, lab_id, name, email, password_hash, role, created_at) VALUES
('U0001', NULL,    'System Admin', 'admin@campus.edu',   SHA2('123456', 256), 'admin',   '2026-09-01 08:00:00'),
('U0002', 'L01',   'Zhang Wei',    'zhangwei@campus.edu', SHA2('123456', 256), 'teacher', '2026-09-02 09:10:00'),
('U0003', 'L01',   'Li Na',        'lina@campus.edu',     SHA2('123456', 256), 'student', '2026-09-05 14:20:00'),
('U0004', 'L02',   'Chen Hao',     'chenhao@campus.edu',  SHA2('123456', 256), 'teacher', '2026-09-02 09:30:00'),
('U0005', 'L02',   'Wang Lei',     'wanglei@campus.edu',  SHA2('123456', 256), 'student', '2026-09-06 10:00:00'),
('U0006', 'L03',   'Zhao Min',     'zhaomin@campus.edu',  SHA2('123456', 256), 'student', '2026-09-06 10:15:00'),
('U0007', 'L03',   'Liu Yang',     'liuyang@campus.edu',  SHA2('123456', 256), 'teacher', '2026-09-03 08:40:00');

-- ---------------------------------------------------------------------
-- Projects
-- ---------------------------------------------------------------------
INSERT INTO Project (project_id, lab_id, created_by, name, description, created_at) VALUES
('P001', 'L01', 'U0002', 'Medical Image Segmentation', 'U-Net experiments on CT images',        '2026-09-03 10:15:00'),
('P002', 'L02', 'U0004', 'Chinese LLM Fine-tuning',    'Fine-tune small language models',        '2026-09-10 11:00:00'),
('P003', 'L03', 'U0007', 'Query Optimizer Study',      'Measure join orders on large tables',    '2026-09-15 09:20:00'),
('P004', 'L01', 'U0002', 'Traffic Video Analytics',    'Detect vehicles in campus camera video', '2026-10-01 15:30:00');

-- ---------------------------------------------------------------------
-- A few tasks (the generator will add about 60,000)
-- ---------------------------------------------------------------------
INSERT INTO Task (task_id, project_id, submitted_by, requested_gpu_count,
                  requested_vram_gb, estimated_hours, status, submitted_at) VALUES
('T1039', 'P003', 'U0006', 1, 24,  3, 'Completed', '2026-11-23 13:50:00'),
('T1041', 'P004', 'U0003', 2, 40,  8, 'Completed', '2026-11-23 20:10:00'),
('T1042', 'P001', 'U0003', 2, 40,  6, 'Running',   '2026-11-24 09:12:00'),
('T1043', 'P001', 'U0003', 1, 24,  2, 'Pending',   '2026-11-24 10:40:00'),
('T1044', 'P002', 'U0005', 4, 80, 12, 'Running',   '2026-11-24 10:05:00');

-- ---------------------------------------------------------------------
-- Allocations (released_at = NULL means the GPU is still in use)
-- ---------------------------------------------------------------------
INSERT INTO Allocation (task_id, gpu_id, allocated_at, released_at) VALUES
('T1039', 'G0301', '2026-11-23 14:00:00', '2026-11-23 17:02:00'),
('T1041', 'G0105', '2026-11-23 20:15:00', '2026-11-24 04:10:00'),
('T1041', 'G0106', '2026-11-23 20:15:00', '2026-11-24 04:10:00'),
('T1042', 'G0101', '2026-11-24 09:20:00', NULL),
('T1042', 'G0102', '2026-11-24 09:20:00', NULL),
('T1044', 'G0201', '2026-11-24 10:05:00', NULL),
('T1044', 'G0202', '2026-11-24 10:05:00', NULL),
('T1044', 'G0203', '2026-11-24 10:05:00', NULL),
('T1044', 'G0204', '2026-11-24 10:05:00', NULL);

-- ---------------------------------------------------------------------
-- Status history
-- ---------------------------------------------------------------------
INSERT INTO TaskEvent (task_id, old_status, new_status, `timestamp`, remark) VALUES
('T1039', NULL,      'Pending',   '2026-11-23 13:50:00', 'Task created'),
('T1039', 'Pending', 'Running',   '2026-11-23 14:00:00', 'Allocated G0301'),
('T1039', 'Running', 'Completed', '2026-11-23 17:02:00', 'Finished normally'),
('T1041', NULL,      'Pending',   '2026-11-23 20:10:00', 'Task created'),
('T1041', 'Pending', 'Running',   '2026-11-23 20:15:00', 'Allocated G0105, G0106'),
('T1041', 'Running', 'Completed', '2026-11-24 04:10:00', 'Finished normally'),
('T1042', NULL,      'Pending',   '2026-11-24 09:12:00', 'Task created'),
('T1042', 'Pending', 'Running',   '2026-11-24 09:20:00', 'Allocated G0101, G0102'),
('T1043', NULL,      'Pending',   '2026-11-24 10:40:00', 'Task created, waiting for a GPU'),
('T1044', NULL,      'Pending',   '2026-11-24 10:05:00', 'Task created'),
('T1044', 'Pending', 'Running',   '2026-11-24 10:05:00', 'Allocated G0201 to G0204');

-- ---------------------------------------------------------------------
-- Quick checks
-- ---------------------------------------------------------------------
-- SELECT COUNT(*) FROM Lab;          -- 5
-- SELECT COUNT(*) FROM GPU;          -- 24
-- SELECT COUNT(*) FROM Task;         -- 5
-- SELECT COUNT(*) FROM Allocation;   -- 9
-- SELECT * FROM Allocation WHERE released_at IS NULL;   -- 6 rows in use
