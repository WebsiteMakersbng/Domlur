<#
    Domlur.com launcher
    -----------------
    One command that gets the app running on whatever Android device is
    attached, on any machine.

    It will:
      1. find adb (SDK path, env vars, or PATH)
      2. start Apache + MySQL if they are not already up
      3. wait for a device, and explain exactly what to fix if none appears
      4. pick a working transport and PROVE it works before launching
      5. start the app pointed at the right address

    Transports, tried in order of reliability:
      usb     adb reverse tunnel   - needs nothing but the cable   (default)
      tether  USB tethering        - phone shares a network with the PC
      wifi    LAN address          - needs an inbound firewall rule

    Usage:
      .\launch.ps1                 auto (usb -> tether -> wifi)
      .\launch.ps1 -Mode usb
      .\launch.ps1 -Mode tether
      .\launch.ps1 -Mode wifi
      .\launch.ps1 -HostIp 192.168.1.5
      .\launch.ps1 -Device ABC123        pick a specific device
      .\launch.ps1 -SkipLaunch           run the preflight only
#>

[CmdletBinding()]
param(
    [ValidateSet('auto', 'usb', 'tether', 'wifi')]
    [string]$Mode = 'auto',
    [string]$HostIp,
    [string]$Device,
    [switch]$SkipLaunch,

    # Re-open the already-installed app without rebuilding. Takes seconds
    # instead of minutes - use this after a cable drop.
    [switch]$Connect
)

$ErrorActionPreference = 'Stop'
# The repo is now a monorepo (api/, webapp/, mobile/, tools/) — the Flutter
# project itself lives in mobile/, a sibling of this script's own tools/ dir,
# not the repo root.
$RepoRoot    = Split-Path -Parent $PSScriptRoot
$ProjectRoot = Join-Path $RepoRoot 'mobile'
$LocalPort   = 8080      # port on the phone, tunnelled to our 80
$ApiPath     = '/flatxhub/api'

# ---------------------------------------------------------------- output ---

function Say  ($m) { Write-Host "       $m" -ForegroundColor Gray }
function Good ($m) { Write-Host "       $m" -ForegroundColor Green }
function Warn ($m) { Write-Host "  [!]  $m" -ForegroundColor Yellow }
function Step ($n, $m) { Write-Host "`n  [$n] $m" -ForegroundColor Cyan }

function Die ($m, [string[]]$hints) {
    Write-Host "`n  [X] $m`n" -ForegroundColor Red
    foreach ($h in $hints) { Write-Host "      $h" -ForegroundColor Yellow }
    Write-Host ''
    exit 1
}

function Banner {
    Write-Host ''
    Write-Host '  ==================================================' -ForegroundColor DarkGray
    Write-Host '   Domlur.com' -ForegroundColor Yellow -NoNewline
    Write-Host '  -  Reaching the Right Tenants' -ForegroundColor DarkGray
    Write-Host '  ==================================================' -ForegroundColor DarkGray
}

<#  Run adb and return its stdout as text, NEVER throwing.

    Why this exists: in Windows PowerShell 5.1, any stderr line from a native
    .exe - even one redirected to $null - gets wrapped into a PowerShell
    ErrorRecord. With $ErrorActionPreference = 'Stop' (set below, so that
    real script errors like a missing file actually halt the script), that
    turns a completely harmless adb diagnostic line into a fatal exception
    that kills the whole launcher. adb does this often (e.g. "input keyevent"
    on some OEM ROMs, or a benign warning on `reverse`), so every adb call
    needs to be insulated from it - not just the ones seen failing so far. #>
function Invoke-Adb {
    param([Parameter(Mandatory)][string]$Adb, [Parameter(ValueFromRemainingArguments)][string[]]$AdbArgs)
    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $out = & $Adb @AdbArgs 2>&1
        return ($out | Out-String)
    } catch {
        return ''
    } finally {
        $ErrorActionPreference = $prevEap
    }
}

# ------------------------------------------------------------------- adb ---

function Find-Adb {
    $candidates = @(
        "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe",
        "$env:ANDROID_HOME\platform-tools\adb.exe",
        "$env:ANDROID_SDK_ROOT\platform-tools\adb.exe",
        "$env:ProgramFiles\Android\Android Studio\platform-tools\adb.exe",
        "${env:ProgramFiles(x86)}\Android\android-sdk\platform-tools\adb.exe",
        "$env:USERPROFILE\AppData\Local\Android\Sdk\platform-tools\adb.exe"
    )
    foreach ($c in $candidates) {
        if ($c -and (Test-Path $c)) { return $c }
    }
    $onPath = Get-Command adb -ErrorAction SilentlyContinue
    if ($onPath) { return $onPath.Source }
    return $null
}

<#  Parse `adb devices`, returning one object per attached device.
    States we care about: device (ready), unauthorized (needs the on-screen
    prompt), offline (flaky cable or a stale connection). #>
function Get-Devices ($adb) {
    $out = (Invoke-Adb $adb devices) -split "`r?`n"
    $list = @()
    foreach ($line in $out) {
        if ($line -match '^(\S+)\s+(device|unauthorized|offline)\s*$') {
            $list += [pscustomobject]@{ Serial = $Matches[1]; State = $Matches[2] }
        }
    }
    return $list
}

function Get-DeviceName ($adb, $serial) {
    $model = (Invoke-Adb $adb -s $serial shell getprop ro.product.model).Trim()
    $rel   = (Invoke-Adb $adb -s $serial shell getprop ro.build.version.release).Trim()
    if ($model) { return "$model (Android $rel)" }
    return $serial
}

# --------------------------------------------------------------- backend ---

function Test-Api ($url) {
    try {
        $r = Invoke-RestMethod -Uri $url -TimeoutSec 6 -ErrorAction Stop
        return [pscustomobject]@{ Ok = [bool]$r.ok; Db = [bool]$r.data.db; Listings = $r.data.active_listings }
    } catch {
        return [pscustomobject]@{ Ok = $false; Db = $false; Listings = 0 }
    }
}

function Start-Xampp {
    $xampp = 'C:\xampp'
    if (-not (Test-Path $xampp)) { return $false }

    $apacheUp = [bool](Get-Process httpd  -ErrorAction SilentlyContinue)
    $mysqlUp  = [bool](Get-Process mysqld -ErrorAction SilentlyContinue)
    if ($apacheUp -and $mysqlUp) { return $true }

    Say 'Starting Apache and MySQL...'
    if (-not $apacheUp -and (Test-Path "$xampp\apache\bin\httpd.exe")) {
        Start-Process -FilePath "$xampp\apache\bin\httpd.exe" -WorkingDirectory "$xampp\apache\bin" -WindowStyle Hidden
    }
    if (-not $mysqlUp -and (Test-Path "$xampp\mysql\bin\mysqld.exe")) {
        Start-Process -FilePath "$xampp\mysql\bin\mysqld.exe" -ArgumentList '--defaults-file=C:\xampp\mysql\bin\my.ini' -WorkingDirectory "$xampp\mysql\bin" -WindowStyle Hidden
    }

    # Give them a moment to bind their ports.
    for ($i = 0; $i -lt 20; $i++) {
        Start-Sleep -Milliseconds 750
        if ((Test-Api "http://localhost$ApiPath/ping").Db) { return $true }
    }
    return $false
}

# ------------------------------------------------------------ transports ---

<#  USB: map a port on the phone back to our port 80. Immune to Wi-Fi and
    to Windows Firewall, because no inbound connection is ever made. #>
function Connect-Usb ($adb, $serial) {
    Invoke-Adb $adb -s $serial reverse --remove-all | Out-Null
    Invoke-Adb $adb -s $serial reverse "tcp:$LocalPort" 'tcp:80' | Out-Null

    $listed = Invoke-Adb $adb -s $serial reverse --list
    if ($listed -notmatch "tcp:$LocalPort") { return $null }
    return "http://localhost:$LocalPort$ApiPath"
}

<#  USB tethering: the phone shares a network over USB, which gives this PC
    an RNDIS adapter on the phone's subnet. The phone can then reach us on
    that address with no Wi-Fi and no firewall exception. #>
function Connect-Tether ($adb, $serial) {
    $rndis = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
        Where-Object {
            $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' -and
            ($_.InterfaceAlias -match 'Ethernet|RNDIS|NDIS|USB|Remote')
        } |
        Sort-Object { $_.IPAddress -like '192.168.42.*' } -Descending |
        Select-Object -First 1

    if (-not $rndis) { return $null }

    # Confirm the phone can actually see this address before committing.
    $ping = Invoke-Adb $adb -s $serial shell "ping -c 1 -W 2 $($rndis.IPAddress)"
    if ($ping -notmatch '1 (packets )?received') { return $null }

    Say "Tether adapter: $($rndis.InterfaceAlias) at $($rndis.IPAddress)"
    return "http://$($rndis.IPAddress)$ApiPath"
}

function Get-WifiIp {
    $ip = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
        Where-Object {
            $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' -and
            $_.PrefixOrigin -eq 'Dhcp'
        } |
        Sort-Object { $_.InterfaceAlias -match 'Wi-Fi|Wireless' } -Descending |
        Select-Object -First 1
    if ($ip) { return $ip.IPAddress }
    return $null
}

function Test-FirewallOpen {
    try {
        $rules = Get-NetFirewallPortFilter -ErrorAction Stop |
            Where-Object { $_.LocalPort -eq 80 -or $_.LocalPort -eq 'Any' } |
            Get-NetFirewallRule -ErrorAction SilentlyContinue |
            Where-Object { $_.Direction -eq 'Inbound' -and $_.Enabled -eq 'True' -and $_.Action -eq 'Allow' }
        return ($null -ne $rules -and @($rules).Count -gt 0)
    } catch {
        return $false
    }
}

function Connect-Wifi ($adb, $serial) {
    $ip = if ($HostIp) { $HostIp } else { Get-WifiIp }
    if (-not $ip) { return $null }

    $reachable = $false
    if ($serial) {
        $ping = Invoke-Adb $adb -s $serial shell "ping -c 1 -W 2 $ip"
        $reachable = $ping -match '1 (packets )?received'
    }

    if (-not $reachable) {
        Warn "The phone cannot reach $ip over the network."
        if (-not (Test-FirewallOpen)) {
            Write-Host ''
            Write-Host '      Windows Firewall is blocking inbound port 80.' -ForegroundColor Yellow
            Write-Host '      Run this ONCE in an Administrator PowerShell, then retry:' -ForegroundColor Yellow
            Write-Host ''
            Write-Host '        New-NetFirewallRule -DisplayName "Domlur.com Apache 80" -Direction Inbound -Protocol TCP -LocalPort 80 -Action Allow -Profile Private,Public' -ForegroundColor White
            Write-Host ''
        }
        Write-Host '      Also confirm the phone is on the SAME Wi-Fi as this PC.' -ForegroundColor Yellow
        return $null
    }

    Say "Wi-Fi host: $ip"
    return "http://$ip$ApiPath"
}

# =============================================================== main ======

Banner

# ---- 1. adb
Step '1/5' 'Locating Android tools'
$adb = Find-Adb
if (-not $adb) {
    Die 'adb not found.' @(
        'Install Android Studio, or the standalone Platform Tools:',
        '  https://developer.android.com/tools/releases/platform-tools',
        'Then reopen this terminal so PATH is refreshed.'
    )
}
Good "adb: $adb"

# ---- 2. backend
Step '2/5' 'Checking the backend'
$api = Test-Api "http://localhost$ApiPath/ping"
if (-not $api.Db) {
    if (-not (Start-Xampp)) {
        Die 'Apache/MySQL are not responding.' @(
            'Open the XAMPP Control Panel and start BOTH Apache and MySQL,',
            'then run this again.',
            '',
            'If Apache will not start, port 80 is usually taken by IIS or Skype.'
        )
    }
    $api = Test-Api "http://localhost$ApiPath/ping"
}
Good "Apache + MySQL up  -  $($api.Listings) active listings"

# ---- 3. device
Step '3/5' 'Waiting for a device'
$devices = @(Get-Devices $adb)

if (-not $devices) {
    Say 'No device yet - plug the phone in now (waiting up to 60s)...'
    for ($i = 0; $i -lt 30 -and -not $devices; $i++) {
        Start-Sleep -Seconds 2
        $devices = @(Get-Devices $adb)
    }
}

foreach ($d in $devices | Where-Object { $_.State -eq 'unauthorized' }) {
    Warn "$($d.Serial) is connected but NOT authorised."
    Say  'Unlock the phone and tap "Allow USB debugging" (tick "Always allow").'
    for ($i = 0; $i -lt 30; $i++) {
        Start-Sleep -Seconds 2
        if ((Get-Devices $adb | Where-Object { $_.Serial -eq $d.Serial -and $_.State -eq 'device' })) { break }
    }
}
$devices = @(Get-Devices $adb)

$ready = @($devices | Where-Object { $_.State -eq 'device' })
if (-not $ready) {
    Die 'No usable Android device.' @(
        '1. Plug the phone in over USB',
        '2. Settings > About phone > tap "Build number" 7 times to unlock Developer options',
        '3. Settings > Developer options > USB debugging = ON',
        '4. Accept the "Allow USB debugging" prompt on the phone',
        '5. Use a DATA cable - charge-only cables will not work',
        '',
        'Still nothing? Run:  adb kill-server   then try again.'
    )
}

if ($Device) {
    $chosen = $ready | Where-Object { $_.Serial -eq $Device } | Select-Object -First 1
    if (-not $chosen) { Die "Device '$Device' is not connected." @('Connected: ' + ($ready.Serial -join ', ')) }
} elseif ($ready.Count -eq 1) {
    $chosen = $ready[0]
} else {
    Write-Host ''
    for ($i = 0; $i -lt $ready.Count; $i++) {
        Write-Host "        [$($i+1)] $(Get-DeviceName $adb $ready[$i].Serial)  -  $($ready[$i].Serial)"
    }
    $pick = Read-Host "`n       Which device? [1-$($ready.Count)]"
    $idx = 0
    if (-not [int]::TryParse($pick, [ref]$idx) -or $idx -lt 1 -or $idx -gt $ready.Count) { $idx = 1 }
    $chosen = $ready[$idx - 1]
}
Good "Device: $(Get-DeviceName $adb $chosen.Serial)"

# Keep the screen on while plugged in. A cold Gradle build can run for
# ten minutes; if the phone locks in the meantime, ColorOS/MIUI drop USB
# debugging and the launch fails with "device not found" right after a
# successful install.
Invoke-Adb $adb -s $chosen.Serial shell svc power stayon usb | Out-Null
Invoke-Adb $adb -s $chosen.Serial shell input keyevent KEYCODE_WAKEUP | Out-Null
Say 'Screen set to stay awake while connected.'

# ---- 4. transport
Step '4/5' 'Establishing a connection to the backend'
$apiBase = $null
$order = switch ($Mode) {
    'usb'    { @('usb') }
    'tether' { @('tether') }
    'wifi'   { @('wifi') }
    default  { @('usb', 'tether', 'wifi') }
}

foreach ($t in $order) {
    switch ($t) {
        'usb'    { Say 'Trying USB tunnel...';    $apiBase = Connect-Usb    $adb $chosen.Serial }
        'tether' { Say 'Trying USB tethering...'; $apiBase = Connect-Tether $adb $chosen.Serial }
        'wifi'   { Say 'Trying Wi-Fi...';         $apiBase = Connect-Wifi   $adb $chosen.Serial }
    }
    if ($apiBase) { $usedTransport = $t; break }
}

if (-not $apiBase) {
    Die 'Could not establish a route from the phone to this PC.' @(
        'Easiest fix - USB tethering (no firewall changes needed):',
        '  Phone Settings > Connections / Network > Mobile Hotspot and Tethering',
        '  > turn ON "USB tethering", then run this script again.',
        '',
        'Or open port 80 for Wi-Fi mode, in an Administrator PowerShell:',
        '  New-NetFirewallRule -DisplayName "Domlur.com Apache 80" -Direction Inbound -Protocol TCP -LocalPort 80 -Action Allow -Profile Private,Public'
    )
}
Good "Connected via $usedTransport  ->  $apiBase"

# ---- 5. launch
Step '5/5' 'Launching Domlur.com'
if ($SkipLaunch) {
    Good 'Preflight passed. Skipping launch as requested.'
    Write-Host "`n       flutter run -d $($chosen.Serial) --dart-define=API_BASE=$apiBase`n"
    exit 0
}

# Fast path: start the APK that is already on the phone. No Gradle, no
# Flutter toolchain - just the tunnel plus an intent. Seconds, not minutes.
if ($Connect) {
    $pkg = 'com.example.flatx'
    $installed = Invoke-Adb $adb -s $chosen.Serial shell pm list packages $pkg
    if ($installed -notmatch [regex]::Escape($pkg)) {
        Die 'Domlur.com is not installed on this device yet.' @(
            'Run a full build first:   run.bat',
            'That installs the app; afterwards "run.bat connect" reopens it instantly.'
        )
    }

    Invoke-Adb $adb -s $chosen.Serial shell am force-stop $pkg | Out-Null
    Invoke-Adb $adb -s $chosen.Serial shell monkey -p $pkg -c android.intent.category.LAUNCHER 1 | Out-Null

    Good 'App reopened on the phone.'
    Write-Host ''
    Write-Host "   The tunnel is live, so the app can reach $apiBase" -ForegroundColor DarkGray
    Write-Host '   Leave this cable connected for the duration of the demo.' -ForegroundColor DarkGray
    Write-Host ''
    exit 0
}

Write-Host ''
Write-Host '  --------------------------------------------------' -ForegroundColor DarkGray
Write-Host '   Hot reload: r    Full restart: R    Quit: q' -ForegroundColor DarkGray
Write-Host '  --------------------------------------------------' -ForegroundColor DarkGray
Write-Host ''
Write-Host '   Keep the phone unlocked and the cable still.' -ForegroundColor DarkGray
Write-Host '   If it disconnects, just run this script again.' -ForegroundColor DarkGray
Write-Host ''

Push-Location $ProjectRoot
try {
    & flutter run -d $chosen.Serial --dart-define=API_BASE=$apiBase
} finally {
    Pop-Location
}
