$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot)
$framework = Join-Path $env:WINDIR 'Microsoft.NET\Framework64\v4.0.30319'
$wpf = Join-Path $framework 'WPF'
$exe = 'dist\STS-Kurulum.exe'
& "$framework\csc.exe" /nologo /target:winexe /platform:x64 /codepage:65001 /optimize+ /win32icon:assets\sts.ico /r:System.Windows.Forms.dll /r:System.Xaml.dll /r:"$wpf\PresentationFramework.dll" /r:"$wpf\PresentationCore.dll" /r:"$wpf\WindowsBase.dll" /resource:installer\Setup.xaml,Setup.xaml /resource:assets\sts.png,logo.png /resource:dist\STS-Kurulum.exe,installer.exe /out:dist\Modern.exe installer\Setup.cs
if ($LASTEXITCODE -ne 0) { throw 'WPF build failed' }
Move-Item dist\Modern.exe $exe -Force
