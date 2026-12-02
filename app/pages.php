<?php
declare(strict_types=1);

switch ($view) {
    case 'login':
        if (!$post) break;
        $email = field($_POST,'email');
        $lookup = $db->query('CALL find_login(?)',[$email]);
        $account = $lookup->fetch();
        $lookup->closeCursor();
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $stored = $account['password_hash'] ?? '';
        $valid = strlen($stored) === 64 && ctype_xdigit($stored)
            ? hash_equals($stored,hash('sha256',$password)) : password_verify($password,$stored);
        if (!$account || !$valid) throw new RequestRejected('Check your email and password.');
        session_regenerate_id(true);
        $_SESSION = ['uid'=>$account['user_id'],'role'=>$account['role']];
        go('?view=' . ['student'=>'tasks','teacher'=>'projects','admin'=>'operations'][$account['role']]);
    case 'register':
        $labs = $db->query('SELECT lab_id,lab_name FROM Lab ORDER BY lab_name')->fetchAll();
        if (!$post) break;
        $name = field($_POST,'name');
        $email = field($_POST,'email');
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $lab = field($_POST,'lab');
        if (!$name || mb_strlen($name)>40 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>80 || strlen($password)<8 || strlen($password)>72 || !in_array($lab,array_column($labs,'lab_id'),true))
            throw new RequestRejected('Choose a lab and enter a name, valid email and password of 8–72 bytes.');
        try {
            $db->query('CALL register_student(?,?,?,?)',[$name,$email,password_hash($password,PASSWORD_DEFAULT),$lab])->closeCursor();
        } catch (PDOException $ex) {
            if (($ex->errorInfo[1] ?? 0) == 1062) throw new RequestRejected('This email is already registered.');
            throw $ex;
        }
        notice('Account created. Sign in to request GPU time.','login');
    case 'overview':
    case 'servers':
        $rows = $db->query('SELECT * FROM PublicInventory ORDER BY hostname')->fetchAll();
        break;
    case 'photo':
        $picture = $db->query('SELECT picture FROM ServerPicture WHERE server_id=?',[field($_GET,'id')])->fetchColumn();
        if (!$picture) { http_response_code(404); exit; }
        header('Content-Type: image/png');
        echo $picture;
        exit;
    case 'members':
        $rows = $db->query('SELECT name,email,role FROM `User` WHERE lab_id=? ORDER BY role,name',[$actor['lab_id']])->fetchAll();
        break;
    case 'projects':
        $rows = $db->query('SELECT p.project_id,p.name,p.description,u.name AS creator FROM LabProject p JOIN `User` u ON u.user_id=p.created_by WHERE p.lab_id=? ORDER BY p.created_at DESC,p.project_id',[$actor['lab_id']])->fetchAll();
        break;
    case 'new-project':
        if (!$post) break;
        $name = field($_POST,'name');
        $description = field($_POST,'description');
        if (!$name || mb_strlen($name)>80 || mb_strlen($description)>255) throw new RequestRejected('Use a project name of 1–80 characters and a description up to 255 characters.');
        for ($attempt=0; $attempt<10; $attempt++) {
            $code = strtoupper(bin2hex(random_bytes(2)));
            try {
                $db->query('INSERT INTO Project(project_id,created_by,name,description,created_at) VALUES(?,?,?,?,?)',[$code,$actor['user_id'],$name,$description,sqlDate(campusNow())]);
                notice("Project $code is now available to students in your lab.",'projects');
            } catch (PDOException $ex) {
                if (($ex->errorInfo[1] ?? 0) != 1062) throw $ex;
            }
        }
        throw new RequestRejected('Could not reserve a project ID. Please retry.');
    case 'operations':
        if ($post) {
            $id = field($_POST,'task');
            $action = field($_POST,'action');
            $n = operateQueue($db,$action,$id);
            notice(($action==='dispatch' ? 'Queue checked.' : "$id marked $action.") . " Queued tasks started: $n.",'operations');
        }
        $rows = $db->query("SELECT t.task_id,p.name,t.requested_gpu_count,t.submitted_at FROM Task t JOIN LabProject p USING(project_id) WHERE t.status='Running' ORDER BY t.submitted_at DESC")->fetchAll();
        break;
    case 'policy':
        $labs = $db->query('SELECT lab_id,lab_name FROM Lab ORDER BY lab_name')->fetchAll();
        if ($post) {
            $lab = field($_POST,'lab');
            if (!in_array($lab,array_column($labs,'lab_id'),true)) throw new RequestRejected('Choose a valid lab.');
            $db->query('UPDATE LabPolicy SET max_gpu_count=?,max_concurrent_tasks=?,quota_hours=?,priority=? WHERE lab_id=?',[numberField('gpus',1,64),numberField('tasks',1,64),numberField('quota',1,1000000),numberField('priority',1,4),$lab]);
            notice('Policy updated. Running tasks retain their allocations.','policy');
        }
        $rows = $db->query('SELECT l.lab_name,p.* FROM LabPolicy p JOIN Lab l USING(lab_id) ORDER BY l.lab_name')->fetchAll();
        break;
    case 'hardware':
        $rows = $db->query('SELECT * FROM PublicInventory ORDER BY hostname')->fetchAll();
        if (!$post) break;
        $id = field($_POST,'server');
        $file = $_FILES['picture'] ?? [];
        if (!in_array($id,array_column($rows,'server_id'),true) || ($file['error'] ?? -1)!==UPLOAD_ERR_OK || $file['size']>1048576)
            throw new RequestRejected('Choose a server and a PNG of up to 1 MB.');
        $bytes = file_get_contents($file['tmp_name']);
        $meta = @getimagesizefromstring($bytes);
        if (!$meta || $meta[2] !== IMAGETYPE_PNG) throw new RequestRejected('Choose a valid PNG image.');
        $db->query('UPDATE Server SET picture=? WHERE server_id=?',[$bytes,$id]);
        notice('Device image saved in the database.','servers');
    case 'usage':
        $month = field($_GET,'month') ?: campusNow()->format('Y-m');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$month)) throw new RequestRejected('Choose a valid month.');
        $start = new DateTimeImmutable($month.'-01', new DateTimeZone('Asia/Shanghai'));
        $end = $start->modify('+1 month');
        $until = sqlDate(min(campusNow(),$end));
        $sql = "SELECT l.lab_name,p.name AS project,u.name AS student,COUNT(DISTINCT t.task_id) AS runs,ROUND(SUM(TIMESTAMPDIFF(SECOND,GREATEST(a.allocated_at,?),LEAST(COALESCE(a.released_at,?),?)))/3600,2) AS hours FROM Allocation a JOIN Task t USING(task_id) JOIN LabProject p USING(project_id) JOIN Lab l USING(lab_id) JOIN `User` u ON u.user_id=t.submitted_by WHERE a.allocated_at<? AND (a.released_at IS NULL OR a.released_at>?)";
        $args = [sqlDate($start),$until,$until,$until,sqlDate($start)];
        if ($role==='teacher') { $sql .= ' AND p.lab_id=?'; $args[]=$actor['lab_id']; }
        $rows = $start>=campusNow() ? [] : $db->query($sql.' GROUP BY l.lab_id,l.lab_name,p.project_id,p.name,u.user_id,u.name ORDER BY hours DESC',$args)->fetchAll();
        break;
}
