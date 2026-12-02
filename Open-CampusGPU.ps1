param([string]$Xampp, [string]$StateRoot, [switch]$NoBrowser)
$ErrorActionPreference = 'Stop'
if (!$Xampp) {
    $Xampp = @('C:\xampp','D:\xampp','D:\xammp') | Where-Object { Test-Path "$_\apache\bin\httpd.exe" } | Select-Object -First 1
}
if (!$Xampp) { throw 'Set -Xampp to your XAMPP installation folder.' }
$site = $PSScriptRoot.Replace('\','/')
if ($site -match '[\r\n"]') { throw 'Use a folder name without quotes or line breaks.' }
$root = (Resolve-Path -LiteralPath $Xampp).Path.Replace('\','/')
# State belongs to this installation. Moving the folder creates a separate demo instance.
$sha = [Security.Cryptography.SHA256]::Create()
$tag = ([BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($site)))).Replace('-','').Substring(0,12)
if (!$StateRoot) { $StateRoot = Join-Path $env:LOCALAPPDATA 'CampusGPU-Group8' }
$state = [IO.Path]::GetFullPath((Join-Path $StateRoot $tag)).Replace('\','/')
if ($state -match '[\r\n"]') { throw 'Use a state folder name without quotes or line breaks.' }
[void](New-Item -ItemType Directory -Force -Path $state)
$guard = [IO.File]::Open("$state/launch.lock",'OpenOrCreate','ReadWrite','None')
function New-FreePort {
    $listener = New-Object Net.Sockets.TcpListener([Net.IPAddress]::Loopback,0)
    $listener.Start()
    try { return $listener.LocalEndpoint.Port } finally { $listener.Stop() }
}
function Start-Owned([string]$Exe, [string[]]$Arguments, [string]$Label) {
    $saved = "$state/$Label.pid"
    if (Test-Path $saved) {
        $idText = (Get-Content $saved -Raw).Trim()
        $old = Get-CimInstance Win32_Process -Filter "ProcessId=$idText" -ErrorAction SilentlyContinue
        if ($old -and $old.ExecutablePath -eq $Exe.Replace('/','\') -and $old.CommandLine.Contains($state)) { return }
    }
    $commandLine = ($Arguments | ForEach-Object { '"' + $_ + '"' }) -join ' '
    $newProcess = Start-Process -FilePath $Exe -ArgumentList $commandLine -PassThru -WindowStyle Hidden -RedirectStandardError "$state/$Label-error.txt" -RedirectStandardOutput "$state/$Label-output.txt"
    Start-Sleep -Milliseconds 600
    if ($newProcess.HasExited) { throw "Could not start $Label. Check $state/$Label-error.txt" }
    [IO.File]::WriteAllText($saved, [string]$newProcess.Id)
}
try {
    if (!(Test-Path "$state/ports.json")) {
        $dbPort=New-FreePort
        do { $webPort=New-FreePort } while ($webPort -eq $dbPort)
        @{mysql=$dbPort;apache=$webPort} | ConvertTo-Json | Set-Content -Encoding ASCII "$state/ports.json"
    }
    $ports=Get-Content -Raw "$state/ports.json" | ConvertFrom-Json
    $env:G8_CONFIG="$state/accounts.php"
    $env:G8_MYSQL="$root/mysql/bin/mysql.exe"
    $env:G8_PORT=[string]$ports.mysql
    if (!(Test-Path "$state/db")) {
        $bytes=New-Object byte[] 32
        $rng=[Security.Cryptography.RandomNumberGenerator]::Create()
        $rng.GetBytes($bytes)
        $secret=[BitConverter]::ToString($bytes).Replace('-','')
        [IO.File]::WriteAllText("$state/installer.key",$secret)
        Copy-Item -LiteralPath "$root/mysql/backup" -Destination "$state/db" -Recurse
    }
    if (!(Test-Path "$state/initialized")) {
        $secret=[IO.File]::ReadAllText("$state/installer.key")
        $boot="UPDATE mysql.global_priv SET Priv=JSON_SET(Priv,'$.plugin','mysql_native_password','$.authentication_string',PASSWORD('$secret')) WHERE User='root';" + [Environment]::NewLine + "DELETE FROM mysql.global_priv WHERE User='';"
        $boot | & "$root/mysql/bin/mysqld.exe" --no-defaults --bootstrap "--basedir=$root/mysql" "--datadir=$state/db" "--tmpdir=$state"
        if ($LASTEXITCODE) { throw 'Private MariaDB initialization failed.' }
        [IO.File]::WriteAllText("$state/initialized",'ok')
    }
    Start-Owned "$root/mysql/bin/mysqld.exe" @('--no-defaults',"--basedir=$root/mysql","--datadir=$state/db","--tmpdir=$state",'--bind-address=127.0.0.1','--skip-name-resolve',"--port=$($ports.mysql)",'--console') 'maria'
    if (!(Test-Path $env:G8_CONFIG)) {
        $env:G8_INSTALL_PASSWORD=[IO.File]::ReadAllText("$state/installer.key")
        try {
            $dbReady=$false
            for ($i=0;$i -lt 40;$i++) {
                $probe=New-Object Net.Sockets.TcpClient
                try {
                    $probe.Connect('127.0.0.1',[int]$ports.mysql)
                    $dbReady=$true
                    break
                } catch [Net.Sockets.SocketException] {
                    # The private database is still starting.
                } finally { $probe.Dispose() }
                Start-Sleep -Milliseconds 300
            }
            if (!$dbReady) { throw "MariaDB did not become ready. See $state/maria-error.txt" }
            Write-Host 'Importing the full course database. First launch may take a minute.'
            & "$root/php/php.exe" "$site/setup.php"
            if ($LASTEXITCODE) { throw 'Database installation failed. See the message above.' }
        } finally { $env:G8_INSTALL_PASSWORD=$null }
    }
    $conf=@"
ServerRoot "$root/apache"
Listen 127.0.0.1:$($ports.apache)
ServerName localhost
PidFile "$state/httpd.pid"
ErrorLog "$state/apache.log"
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule dir_module modules/mod_dir.so
LoadModule mime_module modules/mod_mime.so
LoadModule env_module modules/mod_env.so
TypesConfig "$root/apache/conf/mime.types"
LoadFile "$root/php/php8ts.dll"
LoadFile "$root/php/libsqlite3.dll"
LoadFile "$root/php/libpq.dll"
LoadModule php_module "$root/php/php8apache2_4.dll"
PHPINIDir "$root/php"
DocumentRoot "$site/web"
DirectoryIndex index.php
<Directory "$site/web">
Require all granted
Options -Indexes
SetEnv G8_CONFIG "$state/accounts.php"
php_admin_value session.save_path "$state"
php_admin_value upload_tmp_dir "$state"
php_admin_flag display_errors Off
</Directory>
<FilesMatch "\.php$">
SetHandler application/x-httpd-php
</FilesMatch>
"@
    [IO.File]::WriteAllText("$state/httpd.conf",$conf,(New-Object Text.UTF8Encoding($false)))
    Start-Owned "$root/apache/bin/httpd.exe" @('-X','-f',"$state/httpd.conf") 'apache'
    $url="http://127.0.0.1:$($ports.apache)/"
    $ready=$false
    for ($i=0;$i -lt 30;$i++) {
        try {
            $page=Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 3
            if ($page.Content.Contains('Campus research cluster')) { $ready=$true; break }
        } catch {}
        Start-Sleep -Milliseconds 300
    }
    if (!$ready) { throw "The site did not become ready. See $state/apache.log" }
    Write-Host $url
    if (!$NoBrowser) { Start-Process $url }
} finally { $guard.Dispose() }
