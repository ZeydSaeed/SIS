<#
.SYNOPSIS
    Registers (or removes) the Windows scheduled task that keeps the SIS Laravel scheduler running on this machine.

.DESCRIPTION
    Without the scheduler nothing queued runs: the outbox (new enrollments get their curriculum's subjects), the
    «تطبيق المنهج» jobs after a curriculum changes, ID-code expiry, attendance alerts, leave reminders.

    The task runs `php artisan schedule:work` hidden, at log-on of the current user, restarts it if it stops, and has
    no time limit. One copy only (MultipleInstances = IgnoreNew).

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\scripts\register-scheduler-task.ps1
    powershell -ExecutionPolicy Bypass -File .\scripts\register-scheduler-task.ps1 -Remove
#>
param(
    [string]$TaskName = 'SIS Laravel Scheduler',
    [string]$Php = '',
    [switch]$Remove
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot

if ($Remove) {
    Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false -ErrorAction SilentlyContinue
    Write-Output "removed: $TaskName"
    return
}

if ($Php -eq '') {
    $Php = (Get-Command php -ErrorAction Stop).Source
}

$command = "Set-Location -LiteralPath '$root'; & '$Php' artisan schedule:work"
$action = New-ScheduledTaskAction -Execute 'powershell.exe' `
    -Argument "-NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -Command `"$command`"" `
    -WorkingDirectory $root
$trigger = New-ScheduledTaskTrigger -AtLogOn -User "$env:USERDOMAIN\$env:USERNAME"
$settings = New-ScheduledTaskSettingsSet `
    -ExecutionTimeLimit ([TimeSpan]::Zero) `
    -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1) `
    -MultipleInstances IgnoreNew `
    -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable
$principal = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType Interactive -RunLevel Limited

Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal `
    -Description 'SIS: php artisan schedule:work (outbox, queue, curriculum application). scripts/register-scheduler-task.ps1' `
    -Force | Out-Null
Start-ScheduledTask -TaskName $TaskName
Write-Output "registered and started: $TaskName ($Php)"
