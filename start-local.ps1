$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
$php = 'C:\xampp\php\php.exe'
if (!(Test-Path -LiteralPath $php)) {
    $php = (Get-Command php).Source
}

$extra = @()
if (!(& $php -m | Select-String -Pattern '^gd$')) {
    $extra = @('-d', 'extension=gd')
}

$storage = Join-Path $PSScriptRoot 'storage'
New-Item -Path $storage -ItemType Directory -Force | Out-Null
Write-Host 'Aurelia Grand Hotel · http://127.0.0.1:8769/ · Press Ctrl+C to stop'
& $php @extra -d "upload_tmp_dir=$storage" -S 127.0.0.1:8769 -t public
