# Campus GPU Cluster Management System

The current Group 8 demo combines the PHP site in `web/`, the application code in `app/`, and the single-file MariaDB export `CampusGPU.sql`. It includes public cluster inventory, student registration and requests, teacher project and usage pages, and administrator operations and policy editing.

## Start the demo on Windows

1. Install XAMPP with Apache, PHP and MariaDB. Download or clone the repository and keep the files together.
2. Double-click **Open Campus GPU.cmd**. The first launch creates a private local database, imports `CampusGPU.sql`, and opens the site. Subsequent launches reuse this copy's saved state. The launcher uses separate loopback ports and does not require changes to XAMPP's existing configuration.
3. If the launcher cannot find XAMPP, or you want to see the URL without opening a tab, run this from the repository folder:

   ```powershell
   powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\Open-CampusGPU.ps1 -Xampp 'D:\xampp' -NoBrowser
   ```

By default, the launcher stores data and settings for this directory under `%LOCALAPPDATA%\CampusGPU-Group8`. Use `-StateRoot` to choose a different parent directory. A manual installation can run `setup.php` from the PHP command line with MariaDB running. Serve only `web/` in Apache. The manual installer creates `campus_gpu_g8` and writes a local account configuration outside `web/`.

## Demo walkthrough

| Role | Account | Workflow |
| --- | --- | --- |
| Student | `maya@campus.edu` | Request 2 GPUs with 24 GB each for 3 hours on project `D001`. The first request uses `G0501` and `G0502`. A second request waits until the cards are free. |
| Teacher | `alex@campus.edu` | Create a project and view the lab's members and usage. |
| Administrator | `admin@campus.edu` | Use **Task operations** to complete the first run and release its cards. The waiting request starts when the released cards meet its requirements. |

All three demo accounts use `123456`. Use separate browser profiles or an incognito window for simultaneous roles. Finish the demo runs in **Task operations** to free the cards for the next walkthrough.

## Earlier versions

The original PRE and static-page ZIPs preserve their submitted snapshots. `legacy/student-demo/` contains the earlier student-only database scripts and generator. Those scripts target the older `campus_gpu` schema. Use `CampusGPU.sql` for the current `campus_gpu_g8` application.
