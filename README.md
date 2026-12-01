# Campus GPU Cluster Management System

The PHP student workspace loads lab projects and quota from MariaDB. Submitting a GPU request creates a task and records its outcome. The ZIP contains the earlier static walkthrough and its design reference.

## Run locally with XAMPP

1. Start MariaDB in XAMPP. If you need a fresh demo database, import `schema.sql`, `seed.sql`, and `insert.sql` in that order. The last file is optional for a smaller demo dataset. Use a fresh database instance for the import if an existing `campus_gpu` contains work you want to keep.
2. In phpMyAdmin, run the following as an administrator. Replace the sample password and use the same password in the Apache configuration below.

   ```sql
   CREATE USER 'campus_gpu_web'@'127.0.0.1' IDENTIFIED BY 'replace-with-a-local-password';
   GRANT SELECT ON campus_gpu.* TO 'campus_gpu_web'@'127.0.0.1';
   GRANT INSERT ON campus_gpu.Task TO 'campus_gpu_web'@'127.0.0.1';
   GRANT INSERT ON campus_gpu.TaskEvent TO 'campus_gpu_web'@'127.0.0.1';
   GRANT INSERT ON campus_gpu.Allocation TO 'campus_gpu_web'@'127.0.0.1';
   GRANT UPDATE (status) ON campus_gpu.GPU TO 'campus_gpu_web'@'127.0.0.1';
   ```

3. Add an alias to XAMPP's local Apache configuration. Replace both paths with the absolute path to the repository's `web` directory. Only `web` should be exposed through Apache. Enable the `pdo_mysql` PHP extension and the Apache `env` module.

   ```apache
   Alias /campus-gpu/ "D:/path/to/COMP3013-3-project/web/"
   <Directory "D:/path/to/COMP3013-3-project/web/">
       Require local
       Options -Indexes
       DirectoryIndex index.php
       SetEnv GPU_DB_DSN "mysql:host=127.0.0.1;port=3306;dbname=campus_gpu;charset=utf8mb4"
       SetEnv GPU_DB_USER "campus_gpu_web"
       SetEnv GPU_DB_PASSWORD "replace-with-a-local-password"
   </Directory>
   ```

4. Restart Apache and open `http://localhost/campus-gpu/`. Sign in with a local seed student such as `lina@campus.edu` (password `123456`), choose **Request GPUs**, and submit a request. **My tasks** shows the saved status and allocation history. For a seed-only demo, choose `P001` and request two 40 GB GPUs for one hour to see an allocation. A 100 GB request shows the queue. The full dataset starts with all online GPUs occupied. Seed accounts use the project's existing SHA-256 demo credentials and are intended for local coursework.

## Request rules

- Students can submit requests for projects in their lab. The submitted GPU count, minimum memory per GPU, and duration are stored in `Task`.
- Requests exceeding the lab's GPU limit or available monthly GPU-hours are rejected. Each month is charged for the part of a requested run in that month. Released GPUs count for actual time and active allocations reserve their estimated run time or elapsed time, whichever is longer. Dates use Asia/Shanghai.
- Requests within quota enter `Pending` if they would exceed the lab's concurrent limits or if too few eligible GPUs are free. When all requested GPUs can be assigned, one transaction records the task as `Running`, writes the per-GPU allocations and task events, and marks the cards busy. Allocations are simulated in the database for coursework. `Pending` tasks remain queued until acted on by a future workflow.
