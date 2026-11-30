-- =====================================================================
-- COMP3013 2026 Fall - Group 8
-- Campus GPU Cluster Management System
-- schema.sql : the 10 tables of the ER model
--
-- How to run
--   command line :  mysql -u root -p < schema.sql
--   phpMyAdmin   :  open the SQL tab, paste this whole file, press Go
--
-- Table order matters: a table is created after the tables it references.
--   Lab -> LabPolicy, User, Project, LabServerAccess
--   Server -> GPU -> Allocation
--   Project -> Task -> Allocation, TaskEvent
-- =====================================================================

CREATE DATABASE IF NOT EXISTS campus_gpu
    DEFAULT CHARACTER SET utf8mb4
    DEFAULT COLLATE utf8mb4_general_ci;

USE campus_gpu;

-- ---------------------------------------------------------------------
-- 1. Lab  (research group)
-- ---------------------------------------------------------------------
CREATE TABLE Lab (
    lab_id      CHAR(3)      NOT NULL,          -- L01 ... L05
    lab_name    VARCHAR(60)  NOT NULL,
    description VARCHAR(255) NULL,
    PRIMARY KEY (lab_id),
    UNIQUE KEY uq_lab_name (lab_name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. LabPolicy  (exactly one current policy per lab, 1:1 with Lab)
-- ---------------------------------------------------------------------
CREATE TABLE LabPolicy (
    policy_id            INT      NOT NULL AUTO_INCREMENT,
    lab_id               CHAR(3)  NOT NULL,
    max_gpu_count        SMALLINT NOT NULL,     -- ER: max_gpu_count
    max_concurrent_tasks SMALLINT NOT NULL,
    quota_hours          INT      NOT NULL,
    priority             TINYINT  NOT NULL,
    PRIMARY KEY (policy_id),
    UNIQUE KEY uq_policy_lab (lab_id),          -- one policy per lab
    CONSTRAINT fk_policy_lab FOREIGN KEY (lab_id)
        REFERENCES Lab (lab_id) ON DELETE CASCADE,
    CONSTRAINT ck_policy_gpus  CHECK (max_gpu_count        BETWEEN 1 AND 64),
    CONSTRAINT ck_policy_tasks CHECK (max_concurrent_tasks BETWEEN 1 AND 64),
    CONSTRAINT ck_policy_hours CHECK (quota_hours >= 1),
    CONSTRAINT ck_policy_prio  CHECK (priority BETWEEN 1 AND 4)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. User  (note: USER is a keyword, always write `User` with backticks)
--    A teacher or a student belongs to exactly one lab; an admin may
--    have no lab, which is enforced by ck_user_lab.
-- ---------------------------------------------------------------------
CREATE TABLE `User` (
    user_id       CHAR(5)     NOT NULL,         -- U0001 ...
    lab_id        CHAR(3)     NULL,             -- NULL only for admin
    name          VARCHAR(40) NOT NULL,
    email         VARCHAR(80) NOT NULL,
    password_hash CHAR(64)    NOT NULL,         -- SHA2(password, 256)
    role          ENUM('admin','teacher','student') NOT NULL,
    created_at    DATETIME    NOT NULL,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_user_email (email),
    KEY idx_user_lab (lab_id),
    KEY idx_user_role (role),
    CONSTRAINT fk_user_lab FOREIGN KEY (lab_id)
        REFERENCES Lab (lab_id) ON DELETE SET NULL,
    CONSTRAINT ck_user_lab CHECK (role = 'admin' OR lab_id IS NOT NULL)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. Server
-- ---------------------------------------------------------------------
CREATE TABLE Server (
    server_id  CHAR(3)     NOT NULL,            -- S01 ... S04
    hostname   VARCHAR(40) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    status     ENUM('online','maintenance','offline') NOT NULL DEFAULT 'online',
    PRIMARY KEY (server_id),
    UNIQUE KEY uq_server_host (hostname)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. GPU  (belongs to one server)
-- ---------------------------------------------------------------------
CREATE TABLE GPU (
    gpu_id    CHAR(5)     NOT NULL,             -- G0101 = node01 gpu 01
    server_id CHAR(3)     NOT NULL,
    model     VARCHAR(30) NOT NULL,
    vram_gb   SMALLINT    NOT NULL,
    status    ENUM('idle','busy','offline') NOT NULL DEFAULT 'idle',
    PRIMARY KEY (gpu_id),
    KEY idx_gpu_server (server_id),
    KEY idx_gpu_status (status),
    CONSTRAINT fk_gpu_server FOREIGN KEY (server_id)
        REFERENCES Server (server_id) ON DELETE CASCADE,
    CONSTRAINT ck_gpu_vram CHECK (vram_gb > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. LabServerAccess  (which lab may use which server, composite key)
-- ---------------------------------------------------------------------
CREATE TABLE LabServerAccess (
    lab_id       CHAR(3) NOT NULL,
    server_id    CHAR(3) NOT NULL,
    access_level ENUM('read','read-write') NOT NULL,
    PRIMARY KEY (lab_id, server_id),
    CONSTRAINT fk_lsa_lab FOREIGN KEY (lab_id)
        REFERENCES Lab (lab_id) ON DELETE CASCADE,
    CONSTRAINT fk_lsa_server FOREIGN KEY (server_id)
        REFERENCES Server (server_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. Project  (belongs to one lab, created by a teacher)
-- ---------------------------------------------------------------------
CREATE TABLE Project (
    project_id  CHAR(4)      NOT NULL,          -- P001 ...
    lab_id      CHAR(3)      NOT NULL,
    created_by  CHAR(5)      NOT NULL,
    name        VARCHAR(80)  NOT NULL,
    description VARCHAR(255) NULL,
    created_at  DATETIME     NOT NULL,
    PRIMARY KEY (project_id),
    KEY idx_project_lab (lab_id),
    KEY idx_project_creator (created_by),
    CONSTRAINT fk_project_lab FOREIGN KEY (lab_id)
        REFERENCES Lab (lab_id) ON DELETE CASCADE,
    CONSTRAINT fk_project_creator FOREIGN KEY (created_by)
        REFERENCES `User` (user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. Task  (current state only; the history is in TaskEvent)
-- ---------------------------------------------------------------------
CREATE TABLE Task (
    task_id             CHAR(8)  NOT NULL,      -- T1042 ...
    project_id          CHAR(4)  NOT NULL,
    submitted_by        CHAR(5)  NOT NULL,
    requested_gpu_count TINYINT  NOT NULL,
    requested_vram_gb   SMALLINT NOT NULL,
    estimated_hours     SMALLINT NOT NULL,
    status              ENUM('Pending','Running','Completed','Failed')
                        NOT NULL DEFAULT 'Pending',
    submitted_at        DATETIME NOT NULL,
    PRIMARY KEY (task_id),
    KEY idx_task_project (project_id),
    KEY idx_task_submitter (submitted_by),
    KEY idx_task_status_time (status, submitted_at),   -- queue queries
    CONSTRAINT fk_task_project FOREIGN KEY (project_id)
        REFERENCES Project (project_id) ON DELETE CASCADE,
    CONSTRAINT fk_task_user FOREIGN KEY (submitted_by)
        REFERENCES `User` (user_id) ON DELETE RESTRICT,
    CONSTRAINT ck_task_gpus  CHECK (requested_gpu_count BETWEEN 1 AND 8),
    CONSTRAINT ck_task_vram  CHECK (requested_vram_gb > 0),
    CONSTRAINT ck_task_hours CHECK (estimated_hours BETWEEN 1 AND 168)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 9. Allocation  (one task uses one GPU for one time interval)
--    active_gpu is a generated column used to guarantee that a GPU has
--    at most one open allocation. Released rows get NULL, and NULL
--    values do not conflict in a UNIQUE index.
-- ---------------------------------------------------------------------
CREATE TABLE Allocation (
    allocation_id BIGINT   NOT NULL AUTO_INCREMENT,
    task_id       CHAR(8)  NOT NULL,
    gpu_id        CHAR(5)  NOT NULL,
    allocated_at  DATETIME NOT NULL,
    released_at   DATETIME NULL,                -- NULL = still in use
    active_gpu    CHAR(5)  GENERATED ALWAYS AS
                  (IF(released_at IS NULL, gpu_id, NULL)) STORED,
    PRIMARY KEY (allocation_id),
    UNIQUE KEY uq_alloc_one_active (active_gpu),
    KEY idx_alloc_task (task_id),
    KEY idx_alloc_gpu_time (gpu_id, allocated_at),
    CONSTRAINT fk_alloc_task FOREIGN KEY (task_id)
        REFERENCES Task (task_id) ON DELETE CASCADE,
    CONSTRAINT fk_alloc_gpu FOREIGN KEY (gpu_id)
        REFERENCES GPU (gpu_id) ON DELETE CASCADE,
    CONSTRAINT ck_alloc_time CHECK (released_at IS NULL OR released_at > allocated_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 10. TaskEvent  (every status change of a task, never overwritten)
--     The column is `timestamp` as in the ER diagram. TIMESTAMP is a type
--     name in SQL, so always write it with backticks: `timestamp`
-- ---------------------------------------------------------------------
CREATE TABLE TaskEvent (
    event_id    BIGINT  NOT NULL AUTO_INCREMENT,
    task_id     CHAR(8) NOT NULL,
    old_status  ENUM('Pending','Running','Completed','Failed') NULL,
    new_status  ENUM('Pending','Running','Completed','Failed') NOT NULL,
    `timestamp` DATETIME NOT NULL,              -- ER: timestamp
    remark      VARCHAR(255) NULL,
    PRIMARY KEY (event_id),
    KEY idx_event_task_time (task_id, `timestamp`),
    CONSTRAINT fk_event_task FOREIGN KEY (task_id)
        REFERENCES Task (task_id) ON DELETE CASCADE,
    CONSTRAINT ck_event_change CHECK (old_status IS NULL OR old_status <> new_status)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Check that everything was created
-- ---------------------------------------------------------------------
-- SHOW TABLES;                       -- must list 10 tables
-- SELECT COUNT(*) FROM Lab;          -- 5 after seed.sql
-- =====================================================================
