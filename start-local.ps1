$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
$runtime = Join-Path $PSScriptRoot '.runtime\php815\php.exe'
if (-not (Test-Path -LiteralPath $runtime)) { $runtime = 'php' }
if (-not (Test-Path -LiteralPath '.env')) { throw 'Create .env and configure the database first. See README.md.' }
& $runtime -S 127.0.0.1:8000 -t public server.php
