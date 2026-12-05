# Zustand von Dienst + Starter und letzte Log-Zeilen.
foreach ($p in @(@('sovra-agent', 'sovra-agent-windows-amd64', 'agent.log'), @('sovra-launcher', 'sovra-launcher-windows-amd64', 'launcher.log'))) {
    $name, $proc, $logName = $p
    Write-Host "=== $name"
    $t = Get-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue
    if (-not $t) { Write-Host "nicht eingerichtet.`n"; continue }
    $i = Get-ScheduledTaskInfo -TaskName $name
    Write-Host "Status:        $($t.State)"
    Write-Host "Letzter Start: $($i.LastRunTime)  (Ergebnis $($i.LastTaskResult))"
    Write-Host "Prozess:       $(if (Get-Process $proc -ErrorAction SilentlyContinue) {'laeuft'} else {'laeuft NICHT'})"
    $log = Join-Path $PSScriptRoot $logName
    if (Test-Path $log) { Write-Host "Letzte Log-Zeilen ($log):"; Get-Content $log -Tail 15 }
    Write-Host ""
}
