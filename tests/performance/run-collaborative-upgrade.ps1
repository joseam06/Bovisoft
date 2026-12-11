param([string]$RuntimeRoot=(Join-Path $env:LOCALAPPDATA 'BoviSoftTestTools/browser'),[ValidateSet('upgrade','flow','memory')][string]$Mode='upgrade',[ValidateSet('both','stable','current')][string]$Only='both')
$ErrorActionPreference='Stop'
if(-not $env:BOVISOFT_BROWSER_TEST_PASSWORD){throw 'Use a fictitious test password.'}
$root=Split-Path -Parent $PSScriptRoot
$root=Split-Path -Parent $root
Set-Location -LiteralPath $root
$env:BOVISOFT_BENCH_REGISTRY='bovisoft-collaborative-runtime.json'
$env:PLAYWRIGHT_BROWSERS_PATH=Join-Path $RuntimeRoot 'browsers'
$env:PYTHONIOENCODING='utf-8'
$env:BOVISOFT_TEST_URL='http://127.0.0.1:8101'
$env:BOVISOFT_UPGRADE_PROFILE=Join-Path $env:TEMP ('bovisoft-owner-upgrade-'+[Guid]::NewGuid().ToString('N'))
# The benchmark DB belongs to this tool and contains only fictitious data.
& rtk proxy php -d extension=pdo_pgsql tests/performance/collaborative-browser-identity.php
if($LASTEXITCODE -ne 0){throw 'Benchmark identity preparation failed.'}
foreach($stage in @('prepare','verify')){
 if(($Only -eq 'stable' -and $stage -ne 'prepare') -or ($Only -eq 'current' -and $stage -ne 'verify')){continue}
 $env:BOVISOFT_UPGRADE_STAGE=$stage
 $env:BOVISOFT_BENCH_VERSION=if($stage -eq 'prepare'){'stable'}else{'current'}
 $public=if($stage -eq 'prepare'){Join-Path (Split-Path -Parent $root) 'Bovisoft-stability/public'}else{Join-Path $root 'public'}
 $probe=[Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback,8101);$probe.Server.ExclusiveAddressUse=$true
 try{$probe.Start()}finally{$probe.Stop()}
 $token=[Guid]::NewGuid().ToString('N');$server=$null
 try{
  $server=Start-Process -FilePath (Get-Command php).Source -ArgumentList @('-d','extension=pdo_pgsql','-S','127.0.0.1:8101','-t',('"'+$public+'"'),'tests/performance/stability-server.php') -WorkingDirectory $root -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $env:TEMP ($token+'.out')) -RedirectStandardError (Join-Path $env:TEMP ($token+'.err'))
  $ready=$false
  for($attempt=0;$attempt -lt 40;$attempt++){
   if($server.HasExited){throw 'Owned upgrade server stopped.'}
   $client=[Net.Sockets.TcpClient]::new()
   try{$client.Connect('127.0.0.1',8101);$ready=$true;break}catch{Start-Sleep -Milliseconds 100}finally{$client.Dispose()}
  }
  if(-not $ready){throw 'Owned upgrade server did not start.'}
  $env:BOVISOFT_BENCH_LABEL='collaborative-'+$env:BOVISOFT_BENCH_VERSION
  $script=@{flow='tests/browser/stability_flow.py';memory='tests/browser/collaborative_memory.py';upgrade='tests/browser/collaborative_upgrade.py'}[$Mode]
  & rtk proxy (Join-Path $RuntimeRoot 'Scripts/python.exe') -u $script
  if($LASTEXITCODE -ne 0){throw ('Browser upgrade failed at '+$stage)}
 }finally{if($server -and -not $server.HasExited){Stop-Process -Id $server.Id;$server.WaitForExit()}}
}
