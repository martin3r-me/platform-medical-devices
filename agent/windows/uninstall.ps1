# sovra-agent Dienst + Starter (geplante Aufgaben) stoppen und entfernen. Dateien bleiben liegen.
#Requires -RunAsAdministrator
foreach ($name in @('sovra-agent', 'sovra-launcher')) {
    if (Get-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue) {
        Stop-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue
        Unregister-ScheduledTask -TaskName $name -Confirm:$false
        Write-Host "'$name' entfernt."
    } else {
        Write-Host "'$name' ist nicht eingerichtet."
    }
}
Get-Process sovra-agent-windows-amd64, sovra-launcher-windows-amd64 -ErrorAction SilentlyContinue | Stop-Process -Force
