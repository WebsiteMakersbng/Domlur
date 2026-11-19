<#
  Admin-only LIVE deploy for RentHub360 (renthub360.in). Run from the admin's PC, never from CI.

  What it does, in order:
    1. Resolves the commit to ship (default: origin/main) and shows it.
    2. Asks you to confirm (type the project name, and confirm a database backup was taken).
    3. Exports exactly that commit from git (not your working folder) as a tar file.
    4. On the server: backs up the live folder to <folder>.bak-<stamp>, unpacks the code on top
       (never touching .env, config.local.php, *.sqlite, *.db, *.sql, uploads, storage),
       rebuilds the container.
    5. Checks the site answers, then tags the release in git.

  The live SSH key stays on this PC. It is NOT stored in GitHub.

  Usage:
    powershell -ExecutionPolicy Bypass -File tools\deploy-live.ps1 -Project renthub360
    powershell -ExecutionPolicy Bypass -File tools\deploy-live.ps1 -Project renthub360 -DryRun
    powershell -ExecutionPolicy Bypass -File tools\deploy-live.ps1 -Project renthub360 -Ref release-renthub360-<stamp>
#>
param(
    [Parameter(Mandatory = $true)][ValidateSet('renthub360')][string]$Project,
    [string]$Ref = 'main',
    [string]$KeyPath = (Join-Path $HOME '.ssh\gh_deploy_live'),
    [string]$ServerHost = 'root@129.121.141.7',
    [string]$SiteUrl = 'https://renthub360.in/',
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'

# Project map. PG360 and MyHomeEntry are deliberately absent: PG360 must use
# property-portal/pg360/deploy/deploy_pg360.py (Prisma build), MyHomeEntry has no live target yet.
$cfg = @{
    renthub360 = @{ Dir = 'property-portal/rentx'; Remote = '/opt/renthub360-app'; Compose = '/opt/renthub360-app' }
}[$Project]

function Fail($m) { Write-Host "STOP: $m" -ForegroundColor Red; exit 1 }

if (-not (Test-Path $KeyPath)) { Fail "SSH key not found at $KeyPath" }
$root = (git rev-parse --show-toplevel).Trim()
Set-Location $root

# 1. Resolve the commit from the remote, not from local branches.
$remoteLine = git ls-remote origin "refs/heads/$Ref" "refs/tags/$Ref" | Select-Object -First 1
if (-not $remoteLine) { Fail "'$Ref' was not found on origin." }
$sha = ($remoteLine -split '\s+')[0]
git cat-file -e "$sha^{commit}" 2>$null
if ($LASTEXITCODE -ne 0) {
    git fetch origin $Ref 2>&1 | Out-Null
    git cat-file -e "$sha^{commit}" 2>$null
    if ($LASTEXITCODE -ne 0) { Fail "Could not download commit $sha from origin." }
}
$subject = (git log -1 --format='%s' $sha).Trim()
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'

Write-Host ""
Write-Host "Project : $Project  ->  $($cfg.Remote) on $ServerHost" -ForegroundColor Cyan
Write-Host "Commit  : $($sha.Substring(0,10))  $subject" -ForegroundColor Cyan
Write-Host "Ref     : $Ref"
if ($Ref -ne 'main' -and $Ref -notlike 'release-*') {
    Write-Host "WARNING: '$Ref' is not main or a release tag. Live should only run verified main." -ForegroundColor Yellow
}

# Safety: the folder must exist in that commit and be non-empty.
$listing = git ls-tree --name-only $sha "$($cfg.Dir)/"
if (-not $listing) { Fail "$($cfg.Dir) is missing in commit $sha. Nothing to deploy." }

# 2. Confirmation (skipped for DryRun).
if (-not $DryRun) {
    $typed = Read-Host "Type the project name ($Project) to deploy this commit to LIVE"
    if ($typed -ne $Project) { Fail 'Project name did not match. Nothing was changed.' }
    $bk = Read-Host 'Did you take a database backup today? (yes/no)'
    if ($bk -ne 'yes') { Fail 'Take a database backup first. Nothing was changed.' }
}

# 3. Export exactly that commit.
$tmp = Join-Path ([IO.Path]::GetTempPath()) "deploy-$Project-$stamp.tar"
git archive --format=tar -o $tmp "$sha`:$($cfg.Dir)"
if ($LASTEXITCODE -ne 0) { Fail 'git archive failed.' }
$mb = [math]::Round((Get-Item $tmp).Length / 1MB, 1)
Write-Host "Exported $mb MB from git."

if ($DryRun) {
    Write-Host "DRY RUN: would back up $($cfg.Remote) to $($cfg.Remote).bak-$stamp, unpack the export, rebuild $($cfg.Compose), then tag release-$Project-$stamp." -ForegroundColor Green
    Remove-Item $tmp -Force
    exit 0
}

# 4. Server side. The script is written with LF endings and run from a file (CRLF breaks bash).
$remoteTar = "/tmp/deploy-$Project-$stamp.tar"
$remoteSh = "/tmp/deploy-$Project-$stamp.sh"
$bash = @"
set -e
cp -a '$($cfg.Remote)' '$($cfg.Remote).bak-$stamp'
tar -xf '$remoteTar' -C '$($cfg.Remote)' --no-same-owner --exclude='.env' --exclude='.env.*' --exclude='config.local.php' --exclude='*.sqlite' --exclude='*.db' --exclude='*.sql' --exclude='uploads' --exclude='storage'
rm -f '$remoteTar'
cd '$($cfg.Compose)'
docker compose up -d --build app
echo DEPLOY-OK
"@
$shLocal = Join-Path ([IO.Path]::GetTempPath()) "deploy-$Project-$stamp.sh"
[IO.File]::WriteAllText($shLocal, ($bash -replace "`r`n", "`n"), (New-Object Text.UTF8Encoding($false)))

$sshOpts = @('-i', $KeyPath, '-o', 'IdentitiesOnly=yes')
Write-Host 'Uploading...'
scp @sshOpts $tmp "${ServerHost}:$remoteTar"
if ($LASTEXITCODE -ne 0) { Fail 'Upload failed. Nothing was changed on the server.' }
scp @sshOpts $shLocal "${ServerHost}:$remoteSh"
if ($LASTEXITCODE -ne 0) { Fail 'Upload failed. Nothing was changed on the server.' }

Write-Host 'Deploying (backup, unpack, rebuild)...'
ssh @sshOpts $ServerHost "bash $remoteSh; rc=`$?; rm -f $remoteSh; exit `$rc"
$deployRc = $LASTEXITCODE
Remove-Item $tmp, $shLocal -Force -ErrorAction SilentlyContinue
if ($deployRc -ne 0) {
    Write-Host "The server step failed (exit $deployRc). Backup is at $($cfg.Remote).bak-$stamp on the server." -ForegroundColor Red
    Write-Host 'Do not retry blindly: check the output above and ask before restoring.' -ForegroundColor Red
    exit $deployRc
}

# 5. Health check and tag.
Start-Sleep -Seconds 8
try {
    $code = (Invoke-WebRequest -Uri $SiteUrl -UseBasicParsing -TimeoutSec 30).StatusCode
} catch { $code = 0 }
if ($code -ne 200) {
    Write-Host "Site check returned $code. Backup: $($cfg.Remote).bak-$stamp. Investigate before telling anyone it is live." -ForegroundColor Red
    exit 2
}
$tag = "release-$Project-$stamp"
git tag $tag $sha
git push origin $tag 2>&1 | Out-Null
Write-Host "LIVE deploy done. Site answers 200. Tagged $tag. Backup kept at $($cfg.Remote).bak-$stamp" -ForegroundColor Green
