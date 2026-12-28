$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot)
Add-Type -AssemblyName UIAutomationClient,UIAutomationTypes
$process=Start-Process '.\dist\STS-Kurulum.exe' -PassThru
$root=[System.Windows.Automation.AutomationElement]::RootElement
$scope=[System.Windows.Automation.TreeScope]::Descendants
function Find-Button([string]$label) {
    $cond=[System.Windows.Automation.PropertyCondition]::new([System.Windows.Automation.AutomationElement]::NameProperty,$label)
    for($i=0;$i -lt 80;$i++) {
        Start-Sleep 1
        $process.Refresh()
        if ($process.HasExited) { throw "Installer exited $($process.ExitCode)" }
        if ($process.MainWindowHandle -eq 0) { continue }
        $ui=[System.Windows.Automation.AutomationElement]::FromHandle($process.MainWindowHandle)
        $button=$ui.FindFirst($scope,$cond)
        if($button -and $button.Current.IsEnabled) {return $button}
        if($i % 12 -eq 0) { $ui.FindAll($scope,[System.Windows.Automation.Condition]::TrueCondition) | ForEach-Object {Write-Host $_.Current.Name} }
    }
    throw "Control missing: $label"
}
function Press-Sts([string]$name){
    $b=Find-Button $name
    Write-Host "Click $name"
    $b.GetCurrentPattern([System.Windows.Automation.InvokePattern]::Pattern).Invoke()
}
Press-Sts 'Kurulumu başlat'
Press-Sts 'STS’yi aç'
if (!$process.WaitForExit(15000) -or $process.ExitCode -ne 0) { throw 'Installer failed' }
$dest=Join-Path $env:LOCALAPPDATA 'Programs\sts-desktop'
if (!(Test-Path "$dest\STS.exe")) { throw 'Missing STS.exe' }
Start-Sleep 8
$app=Get-Process -Name STS | Where-Object { $_.MainWindowHandle -ne 0 -and $_.Responding } | Select-Object -First 1
if(!$app) {throw 'STS did not launch'}
Write-Host $app.MainWindowTitle
$null=$app.CloseMainWindow()
if (!$app.WaitForExit(15000)) {throw 'Close failed'}
$un=Get-ChildItem $dest -Filter 'Uninstall*.exe'|Select-Object -First 1
Start-Process -FilePath $un.FullName -ArgumentList '/S' -Wait
Start-Sleep 4
if (Test-Path "$dest\STS.exe") { throw 'Uninstall failed' }
Get-FileHash dist\*.exe | Format-List
