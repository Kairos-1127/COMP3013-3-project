<?php
// Run from the command line. Only the web directory belongs in Apache's document root.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$port = (int)(getenv('G8_PORT') ?: 3306);
$database = getenv('G8_DATABASE') ?: 'campus_gpu_g8';
if (!preg_match('/^[a-z][a-z0-9_]{0,40}$/D',$database)) exit("Invalid database name.\n");
$target = getenv('G8_CONFIG') ?: __DIR__ . '/local.php';
if (file_exists($target)) { fwrite(STDERR,"This copy is already configured.\n"); exit(1); }
$user = getenv('G8_INSTALL_USER') ?: 'root';
$password = getenv('G8_INSTALL_PASSWORD');
if ($password === false) {
    echo "Local MariaDB installer password (press Enter for an empty XAMPP password): ";
    $password = rtrim((string)fgets(STDIN),"\r\n");
}
$db = new mysqli('127.0.0.1',$user,$password,'',$port);
$mysql = getenv('G8_MYSQL') ?: dirname(PHP_BINARY,2).'/mysql/bin/mysql.exe';
$sqlFile = __DIR__.'/CampusGPU.sql';
if (!is_file($mysql) || !is_file($sqlFile)) throw new RuntimeException('Missing mysql client or CampusGPU.sql.');
// CREATE DATABASE fails safely if a database with this name already exists.
$db->query("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$createdAccounts = [];
try {
    $db->select_db($database);
    putenv('MYSQL_PWD='.$password);
    $job = proc_open([$mysql,'--no-defaults','--protocol=tcp','--host=127.0.0.1','--port='.$port,'--user='.$user,'--default-character-set=utf8mb4',$database],
        [0=>['file',$sqlFile,'rb'],1=>STDOUT,2=>STDERR],$pipes);
    if (!is_resource($job) || proc_close($job)!==0) throw new RuntimeException('Import failed. See the MariaDB message above.');
    putenv('MYSQL_PWD');

    $read = ['PublicInventory','ServerPicture'];
    $grants = [
        'guest'=>['Lab'=>'SELECT (lab_id,lab_name)'],
        'student'=>['User'=>'SELECT (user_id,role,name,lab_id)','Lab'=>'SELECT','LabPolicy'=>'SELECT','Project'=>'SELECT','Task'=>'SELECT, INSERT','Allocation'=>'SELECT, INSERT','GPU'=>'SELECT, UPDATE (status)','Server'=>'SELECT (server_id,hostname,status)','LabServerAccess'=>'SELECT','TaskEvent'=>'SELECT, INSERT'],
        'teacher'=>['User'=>'SELECT (user_id,role,name,lab_id,email)','Lab'=>'SELECT','Project'=>'SELECT, INSERT','Task'=>'SELECT','Allocation'=>'SELECT'],
        'admin'=>['User'=>'SELECT (user_id,role,name,lab_id)','Lab'=>'SELECT','Project'=>'SELECT','LabPolicy'=>'SELECT, UPDATE (max_gpu_count,max_concurrent_tasks,quota_hours,priority)','Task'=>'SELECT, UPDATE (status)','Allocation'=>'SELECT, INSERT, UPDATE (released_at)','GPU'=>'SELECT, UPDATE (status)','Server'=>'SELECT (server_id,hostname,status), UPDATE (picture)','LabServerAccess'=>'SELECT','TaskEvent'=>'SELECT, INSERT'],
    ];
    $config = ['dsn'=>"mysql:host=127.0.0.1;port=$port;dbname=$database;charset=utf8mb4",'accounts'=>[]];
    $instance = bin2hex(random_bytes(4));
    foreach ($grants as $role=>$permissions) {
        $account = 'cg_'.$instance.'_'.$role;
        $key = bin2hex(random_bytes(24));
        $principal = "'$account'@'127.0.0.1'";
        $db->query("CREATE USER $principal IDENTIFIED BY '$key'");
        $createdAccounts[] = $principal;
        if ($role!=='guest') $permissions['LabProject']='SELECT';
        foreach ($read as $view) $permissions[$view]='SELECT';
        foreach ($permissions as $table=>$right) $db->query("GRANT $right ON `$database`.`$table` TO $principal");
        if ($role==='guest') foreach (['find_login','register_student'] as $proc)
            $db->query("GRANT EXECUTE ON PROCEDURE `$database`.`$proc` TO $principal");
        $config['accounts'][$role] = [$account,$key];
    }
    $staged = $target . '.' . $instance . '.tmp';
    if (file_put_contents($staged, "<?php\nreturn ".var_export($config,true).";\n",LOCK_EX)===false || !rename($staged,$target)) {
        throw new RuntimeException('Configuration could not be published.');
    }
} catch (Throwable $error) {
    // The database and account names here belong exclusively to this installation attempt.
    foreach ($createdAccounts as $principal) $db->query("DROP USER $principal");
    $db->query("DROP DATABASE `$database`");
    throw $error;
}
echo "Installed $database with four restricted application connections.\n";
