# sovra-agent einrichten:
#   Dienst 'sovra-agent'    (SYSTEM, startet mit Windows)  - Messungen hochladen + Auftraege ablegen
#   Starter 'sovra-launcher' (bei Anmeldung, als Benutzer)  - Geraeteprogramm oeffnen, wenn ein Auftrag bereitliegt
# Aufruf ueber install.cmd (Rechtsklick -> Als Administrator ausfuehren).
#Requires -RunAsAdministrator
$ErrorActionPreference = 'Stop'

$name     = 'sovra-agent'
$lname    = 'sovra-launcher'
$dir      = $PSScriptRoot
$exe      = Join-Path $dir 'sovra-agent-windows-amd64.exe'
$lexe     = Join-Path $dir 'sovra-launcher-windows-amd64.exe'
$cfg      = Join-Path $dir 'config.json'
$log      = Join-Path $dir 'agent.log'
$llog     = Join-Path $dir 'launcher.log'
$users    = '*S-1-5-32-545'   # Gruppe "Benutzer" (sprachunabhaengig)

if (-not (Test-Path $exe)) { throw "Nicht gefunden: $exe" }
if (-not (Test-Path $cfg)) { throw "Nicht gefunden: $cfg" }

# Laufende Version stoppen (Neu-Einrichtung).
foreach ($t in @($name, $lname)) {
    if (Get-ScheduledTask -TaskName $t -ErrorAction SilentlyContinue) { Stop-ScheduledTask -TaskName $t -ErrorAction SilentlyContinue }
}
Get-Process sovra-agent-windows-amd64, sovra-launcher-windows-amd64 -ErrorAction SilentlyContinue | Stop-Process -Force

# Download-Markierung entfernen (sonst blockt SmartScreen den Start).
Get-ChildItem $dir | Unblock-File

$config = Get-Content $cfg -Raw | ConvertFrom-Json

Write-Host "`n[1/5] Geraete-Ordner pruefen"
foreach ($w in $config.watches) {
    $dirs = @($w.folder)
    if ($w.order_file) { $dirs += (Split-Path $w.order_file -Parent) }
    foreach ($d in $dirs) {
        if (Test-Path $d) { Write-Host "  ok        $d" }
        else { New-Item -ItemType Directory -Path $d -Force | Out-Null; Write-Host "  angelegt  $d" }
    }
    # Geraeteprogramm (Benutzer) muss die vom Dienst (SYSTEM) abgelegte Datei lesen + loeschen koennen.
    icacls $w.folder /grant "$($users):(OI)(CI)M" /T /Q | Out-Null
    if ($w.launch) {
        if (Test-Path $w.launch) { Write-Host "  Programm  $($w.launch)" }
        else { Write-Host "  WARNUNG   Programm nicht gefunden: $($w.launch) - in config.json 'launch' anpassen" -ForegroundColor Yellow }
    }
}

Write-Host "`n[2/5] Verbindung + Tokens pruefen ($($config.base_url))"
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$fail = $false
foreach ($w in $config.watches) {
    try {
        Invoke-RestMethod -Uri "$($config.base_url)/api/medical-devices/ping" `
            -Headers @{ Authorization = "Bearer $($w.token)"; Accept = 'application/json' } -TimeoutSec 15 | Out-Null
        Write-Host "  ok        $($w.folder)"
    } catch {
        Write-Host "  FEHLER    $($w.folder): $($_.Exception.Message)" -ForegroundColor Red
        $fail = $true
    }
}
if ($fail) { throw 'Token/Verbindung fehlgeschlagen - Dienst wird nicht eingerichtet.' }

Write-Host "`n[3/5] Testlauf (--once)"
& $exe --config $cfg --once
if ($LASTEXITCODE -ne 0) { throw "Testlauf fehlgeschlagen (Exit $LASTEXITCODE)" }

# Ohne Laufzeitlimit (Standard waere 72 h) + Neustart bei Absturz jede Minute.
$settings = New-ScheduledTaskSettingsSet -ExecutionTimeLimit ([TimeSpan]::Zero) `
               -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1) `
               -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew

Write-Host "`n[4/5] Dienst einrichten: geplante Aufgabe '$name'"
$action    = New-ScheduledTaskAction -Execute 'cmd.exe' `
                -Argument "/c `"`"$exe`" --config `"$cfg`" >> `"$log`" 2>&1`"" -WorkingDirectory $dir
$trigger   = New-ScheduledTaskTrigger -AtStartup
$principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Force | Out-Null
Start-ScheduledTask -TaskName $name

$needLauncher = @($config.watches | Where-Object { $_.launch -and $_.order_file }).Count -gt 0
Write-Host "`n[5/5] Starter einrichten: geplante Aufgabe '$lname'"
if ($needLauncher -and (Test-Path $lexe)) {
    if (-not (Test-Path $llog)) { New-Item -ItemType File -Path $llog | Out-Null }
    icacls $llog /grant "$($users):M" /Q | Out-Null
    $laction    = New-ScheduledTaskAction -Execute $lexe -Argument "--launcher --config `"$cfg`" --log `"$llog`"" -WorkingDirectory $dir
    $ltrigger   = New-ScheduledTaskTrigger -AtLogOn
    $lprincipal = New-ScheduledTaskPrincipal -GroupId 'S-1-5-32-545' -RunLevel Limited
    Register-ScheduledTask -TaskName $lname -Action $laction -Trigger $ltrigger -Principal $lprincipal -Settings $settings -Force | Out-Null
    Start-ScheduledTask -TaskName $lname
    Write-Host "  eingerichtet (startet bei jeder Anmeldung)"
} else {
    if (Get-ScheduledTask -TaskName $lname -ErrorAction SilentlyContinue) { Unregister-ScheduledTask -TaskName $lname -Confirm:$false }
    Write-Host "  nicht noetig (kein Geraet mit 'launch' + 'order_file')"
}

Start-Sleep -Seconds 3
Write-Host "`n  Dienst:  $((Get-ScheduledTask -TaskName $name).State)"
if ($needLauncher) {
    Write-Host "  Starter: $(if (Get-Process sovra-launcher-windows-amd64 -ErrorAction SilentlyContinue) {'laeuft'} else {'laeuft noch nicht - einmal ab- und wieder anmelden'})"
}
Write-Host "  Log:     $log"
if (Test-Path $log) { Get-Content $log -Tail 5 }
Write-Host "`nFertig. Der Agent laeuft jetzt und startet automatisch mit Windows." -ForegroundColor Green
