param([string]$PhpExe = '')
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$worker = Join-Path $PSScriptRoot 'google_calendar_sync.php'
if (-not $PhpExe) {
    $cmd = Get-Command php.exe -ErrorAction SilentlyContinue
    if ($cmd) { $PhpExe = $cmd.Source }
}
if (-not $PhpExe) {
    $dir = Get-Item $root
    while ($dir) {
        $bin = Join-Path $dir.FullName 'bin\php'
        if (Test-Path $bin) {
            $candidates = @(Get-ChildItem $bin -Directory | Where-Object { Test-Path (Join-Path $_.FullName 'php.exe') } | Sort-Object -Property @{Expression={ try { [version]($_.Name -replace '^php','') } catch { [version]'0.0' } }} -Descending)
            if ($candidates.Count) { $PhpExe = Join-Path $candidates[0].FullName 'php.exe'; break }
        }
        $dir = $dir.Parent
    }
}
if (-not $PhpExe -or -not (Test-Path -LiteralPath $PhpExe)) {
    $PhpExe = Read-Host 'Introduce la ruta completa de php.exe de WampServer'
}
$PhpExe = (Resolve-Path -LiteralPath $PhpExe).Path
& $PhpExe -r 'exit(extension_loaded("curl") && extension_loaded("openssl") && extension_loaded("mbstring") && extension_loaded("pdo_mysql") ? 0 : 1);'
if ($LASTEXITCODE -ne 0) { throw 'PHP CLI necesita curl, openssl, mbstring y pdo_mysql. Revisa su php.ini o elige la version de PHP activa en WampServer.' }
$sha = [System.Security.Cryptography.SHA256]::Create()
try { $suffix = ([BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($root.ToLowerInvariant()))) -replace '-','').Substring(0,12) } finally { $sha.Dispose() }
$name = 'APP Alquileres - Google Calendar - ' + $suffix
Write-Host "PHP: $PhpExe"
Write-Host "Tarea: $name"
& $PhpExe $worker
if ($LASTEXITCODE -ne 0) { throw 'La prueba de sincronizacion fallo. Revisa Google Calendar en la app; no se ha instalado la tarea.' }
$action = New-ScheduledTaskAction -Execute $PhpExe -Argument ('"' + $worker + '"') -WorkingDirectory $root
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1)
$user = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
$principal = New-ScheduledTaskPrincipal -UserId $user -LogonType Interactive -RunLevel Limited
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 10) -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Description 'Sincroniza Google Calendar cada minuto mientras la sesion de Windows este iniciada.' -Force | Out-Null
Start-ScheduledTask -TaskName $name
Write-Host 'Sincronizacion automatica instalada. Puedes cerrar esta ventana.'
