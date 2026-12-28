$ErrorActionPreference = 'Stop'
$csc = Join-Path $env:WINDIR 'Microsoft.NET\Framework64\v4.0.30319\csc.exe'
if (-not (Test-Path -LiteralPath $csc -PathType Leaf)) {
    throw "Missing .NET Framework compiler: $csc"
}

$dist = Join-Path $PSScriptRoot 'dist'
$stage = Join-Path $dist ([Guid]::NewGuid().ToString('N'))
$stagedExe = Join-Path $stage 'STS-Okul.exe'
$outputExe = Join-Path $dist 'STS-Okul.exe'

Push-Location -LiteralPath $PSScriptRoot
try {
    [void][IO.Directory]::CreateDirectory($stage)
    & $csc /nologo /target:winexe /platform:x64 /optimize+ /codepage:65001 `
        /win32icon:school.ico /win32manifest:launcher.manifest /r:System.Windows.Forms.dll `
        "/out:$stagedExe" Program.cs
    if ($LASTEXITCODE -ne 0) {
        throw "C# compilation failed (exit code $LASTEXITCODE)."
    }

    Move-Item -LiteralPath $stagedExe -Destination $outputExe -Force
    Write-Output "Built $outputExe"
}
finally {
    Pop-Location
    if (Test-Path -LiteralPath $stage) {
        Remove-Item -LiteralPath $stage -Recurse -Force
    }
}
