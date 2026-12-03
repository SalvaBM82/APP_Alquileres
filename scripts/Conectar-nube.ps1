# Asistente local de APP Alquileres.
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$backups = Join-Path $root 'backups'
$connection = Join-Path $backups '.cloud-connection.json'
$legacy = Join-Path $root 'config\backup-cloud.local.php'
$utf8 = New-Object System.Text.UTF8Encoding($false)
function Run-Rclone {
    param([string[]]$Arguments)
    & $script:rclone --config $script:conf @Arguments
    if ($LASTEXITCODE -ne 0) { throw 'La operacion de rclone ha fallado. Revisa el mensaje anterior.' }
}
function New-Secret {
    $b = New-Object byte[] 32
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($b) } finally { $rng.Dispose() }
    return [Convert]::ToBase64String($b)
}
function Find-Rclone {
    $cmd = Get-Command rclone.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    if (Test-Path 'C:\rclone\rclone.exe') { return 'C:\rclone\rclone.exe' }
    $links = Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Links\rclone.exe'
    if (Test-Path $links) { return $links }
    $packages = Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Packages'
    if (Test-Path $packages) {
        $exe = Get-ChildItem $packages -Filter rclone.exe -File -Recurse -ErrorAction SilentlyContinue | Where-Object { $_.FullName -match 'Rclone\.Rclone' } | Select-Object -First 1
        if ($exe) { return $exe.FullName }
    }
    return $null
}
try {
    Write-Host 'APP Alquileres - Conectar almacenamiento en la nube' -ForegroundColor Cyan
    if (Test-Path $legacy) { throw 'Ya existe una conexion manual. No se sobrescribira. Pruebala desde la aplicacion.' }
    $sha = [System.Security.Cryptography.SHA256]::Create()
    try { $id = ([BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($root.ToLowerInvariant())))).Replace('-','').Substring(0,12).ToLowerInvariant() } finally { $sha.Dispose() }
    if (Test-Path $connection) {
        $existing = Get-Content $connection -Raw | ConvertFrom-Json
        $script:rclone = $existing.rclone; $script:conf = $existing.config
        Run-Rclone @('lsjson', ($existing.remote + ':' + $existing.folder), '--files-only') | Out-Null
        Write-Host 'Conexion existente comprobada. Vuelve a la aplicacion.' -ForegroundColor Green
    } else {
        Write-Host '1. Google Drive'
        Write-Host '2. OneDrive'
        Write-Host '3. Dropbox'
        $pick = Read-Host 'Elige el proveedor (1, 2 o 3)'
        $providers = @{ '1' = 'drive'; '2' = 'onedrive'; '3' = 'dropbox' }
        $labels = @{ '1' = 'Google Drive'; '2' = 'OneDrive'; '3' = 'Dropbox' }
        if (!$providers.ContainsKey($pick)) { throw 'Proveedor no valido.' }
        $script:rclone = Find-Rclone
        if (!$script:rclone) {
            if (!(Get-Command winget.exe -ErrorAction SilentlyContinue)) {
                Start-Process 'https://rclone.org/downloads/'
                throw 'Descarga rclone para Windows y extrae rclone.exe en C:\rclone. Ejecuta este asistente otra vez.'
            }
            if ((Read-Host 'Instalar rclone con WinGet? (S/N)') -notmatch '^[sS]$') { throw 'Instalacion cancelada.' }
            & winget.exe install --id Rclone.Rclone --exact --source winget
            if ($LASTEXITCODE -ne 0) { throw 'No se pudo instalar rclone. Descargalo desde rclone.org.' }
            $script:rclone = Find-Rclone
            if (!$script:rclone) { throw 'No se encontro rclone tras instalarlo. Cierra y vuelve a abrir el asistente.' }
        }
        $private = Join-Path $env:ProgramData ('APP_Alquileres_privado\' + $id)
        New-Item -ItemType Directory -Force -Path $private | Out-Null
        $sid = [System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value
        & icacls.exe $private /inheritance:r /grant:r ('*'+$sid+':(OI)(CI)F') '*S-1-5-18:(OI)(CI)F' '*S-1-5-32-544:(OI)(CI)F' | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'No se pudieron proteger los permisos de la carpeta privada.' }
        $script:conf = Join-Path $private 'rclone.conf'
        $remoteList = @()
        if (Test-Path $script:conf) {
            $remoteList = @(& $script:rclone --config $script:conf listremotes)
            if ($LASTEXITCODE -ne 0) { throw 'No se pudo leer la conexion existente.' }
        }
        if ($remoteList -contains 'alquileres_crypt:') {
            Write-Host 'Se conservara el cifrado existente. No se cambian las claves.'
            if ((Read-Host 'Reutilizar esta conexion existente? (S/N)') -notmatch '^[sS]$') { throw 'Cancelado. No se modifico la conexion.' }
            $providerName = 'Nube existente'
        } else {
            if ($remoteList -contains 'alquileres_nube:') { throw 'Existe una autorizacion incompleta. Revisa el archivo privado con rclone config; no se sobrescribira.' }
            Write-Host 'Autoriza la cuenta en el navegador cuando se abra.' -ForegroundColor Cyan
            $options = @('config','create','alquileres_nube',$providers[$pick],'config_is_local=true','--no-output')
            if ($pick -eq '1') { $options += 'scope=drive.file' }
            Run-Rclone $options
            $secret1 = New-Secret; $secret2 = New-Secret
            try {
                Run-Rclone @('config','create','alquileres_crypt','crypt',('remote=alquileres_nube:APP_Alquileres_' + $id),'filename_encryption=standard','directory_name_encryption=true',('password='+$secret1),('password2='+$secret2),'--obscure','--no-output')
            } finally { $secret1 = $null; $secret2 = $null }
            $providerName = $labels[$pick]
        }
        Run-Rclone @('mkdir','alquileres_crypt:APP_Alquileres/backups')
        Run-Rclone @('lsjson','alquileres_crypt:APP_Alquileres/backups','--files-only') | Out-Null
        Write-Host 'IMPORTANTE: guarda una copia de este archivo privado en un soporte seguro fuera del ordenador:' -ForegroundColor Yellow
        Write-Host $script:conf
        Write-Host 'Sin el archivo o las claves de cifrado no podras recuperar las copias en otro ordenador.'
        Start-Process explorer.exe $private
        if ((Read-Host 'Has guardado una copia segura del archivo de recuperacion? (S/N)') -notmatch '^[sS]$') { throw 'No se ha activado la conexion. Vuelve a ejecutar el asistente cuando tengas la copia segura.' }
        New-Item -ItemType Directory -Force -Path $backups | Out-Null
        $data = [ordered]@{ rclone = $script:rclone; config = $script:conf; remote = 'alquileres_crypt'; folder = 'APP_Alquileres/backups'; provider = $providerName }
        [IO.File]::WriteAllText($connection, ($data | ConvertTo-Json), $utf8)
        Write-Host 'Conexion preparada. En APP Alquileres pulsa Comprobar y activar.' -ForegroundColor Green
    }
    if ((Read-Host 'Preparar tambien las copias automaticas de Windows? (S/N)') -match '^[sS]$') {
        $php = Get-ChildItem 'C:\wamp64\bin\php\php*\php.exe' -File -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1
        if (!$php) { throw 'No se encontro PHP en WAMP. Consulta las opciones avanzadas del manual.' }
        $script = Join-Path $root 'scripts\backup.php'
        $task = 'APP Alquileres Backup ' + $id
        if (Get-ScheduledTask -TaskName $task -ErrorAction SilentlyContinue) { Write-Host 'La tarea ya existe; se conserva.' }
        else {
            $action = New-ScheduledTaskAction -Execute $php.FullName -Argument ('"' + $script + '"') -WorkingDirectory $root
            $trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Hours 1) -RepetitionDuration (New-TimeSpan -Days 3650)
            $principal = New-ScheduledTaskPrincipal -UserId ([System.Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
            $settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Hours 2)
            Register-ScheduledTask -TaskName $task -Action $action -Trigger $trigger -Principal $principal -Settings $settings | Out-Null
            Write-Host 'Tarea creada. Se ejecuta mientras tu sesion de Windows este iniciada; la frecuencia se elige en APP Alquileres.'
        }
    }
} catch {
    Write-Host $_.Exception.Message -ForegroundColor Red
    exit 1
}
