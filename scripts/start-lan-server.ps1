[CmdletBinding()]
param(
    [ValidateRange(1024, 65535)]
    [int] $Port = 8000,
    [switch] $SkipFirewall
)

$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
$publicRoot = Join-Path $projectRoot 'public'
$logRoot = Join-Path $projectRoot 'storage\logs'
$ruleName = "School Management System (LAN $Port)"

if (-not (Test-Path -LiteralPath $publicRoot -PathType Container)) {
    throw "The public web folder was not found: $publicRoot"
}

$existing = Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue |
    Select-Object -First 1
if ($null -ne $existing) {
    throw "Port $Port is already being used (process ID $($existing.OwningProcess)). Stop that server or choose another port."
}

$php = Get-Command php -CommandType Application -ErrorAction Stop

if (-not $SkipFirewall -and -not (Get-NetFirewallRule -DisplayName $ruleName -ErrorAction SilentlyContinue)) {
    try {
        New-NetFirewallRule -DisplayName $ruleName -Direction Inbound -Action Allow -Enabled True `
            -Profile Private -Protocol TCP -LocalPort $Port -RemoteAddress LocalSubnet | Out-Null
    } catch {
        throw "Could not create the LAN firewall rule. Run PowerShell as Administrator, then run this script again. Details: $($_.Exception.Message)"
    }
}

New-Item -ItemType Directory -Path $logRoot -Force | Out-Null
$process = Start-Process -FilePath $php.Source -ArgumentList @('-S', "0.0.0.0:$Port", '-t', $publicRoot) `
    -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru `
    -RedirectStandardOutput (Join-Path $logRoot 'lan-server.log') `
    -RedirectStandardError (Join-Path $logRoot 'lan-server-error.log')

Start-Sleep -Milliseconds 500
if (-not (Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue)) {
    throw "The PHP server did not start. See storage/logs/lan-server-error.log."
}

$lanIps = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
    Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' } |
    Select-Object -ExpandProperty IPAddress

Write-Output "School Management System is running (process ID $($process.Id))."
foreach ($ip in $lanIps) {
    Write-Output "Open on devices connected to this Wi-Fi/LAN: http://${ip}:$Port/"
}
