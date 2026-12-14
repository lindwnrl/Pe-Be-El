param(
    [switch]$Test
)

$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

$out = Join-Path $PSScriptRoot 'out'
if (Test-Path $out) {
    Remove-Item -Recurse -Force $out
}
New-Item -ItemType Directory -Path $out | Out-Null

$sources = Get-ChildItem -Path (Join-Path $PSScriptRoot 'src'), (Join-Path $PSScriptRoot 'test') `
    -Recurse -Filter *.java |
    ForEach-Object { $_.FullName }

if (-not $sources) {
    throw 'Tidak ada berkas .java untuk dikompilasi.'
}

javac -encoding UTF-8 -d $out $sources
if ($LASTEXITCODE -ne 0) {
    exit $LASTEXITCODE
}

if ($Test) {
    java -cp $out ninarasa.UjiNinaRasa
} else {
    java -cp $out ninarasa.Main
}
exit $LASTEXITCODE
