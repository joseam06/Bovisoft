param(
    [ValidateSet('roles','operations','production','health','finance','planning','insights','administration','audit','confirmation-race','trash','photos','thumbnails','photo-forms','audit-context','profile','asset-policy','collaborative','revocation','integrated','inflight')][string]$Scenario='planning',
    [ValidateRange(1024,65535)][int]$Port=8112,
    [string]$RuntimeRoot=(Join-Path $env:LOCALAPPDATA 'BoviSoftTestTools/browser')
)
$ErrorActionPreference='Stop'
if (-not $env:BOVISOFT_BROWSER_TEST_PASSWORD) { throw 'Set BOVISOFT_BROWSER_TEST_PASSWORD for fictitious accounts.' }
$python=Join-Path $RuntimeRoot 'Scripts/python.exe'
if (-not (Test-Path -LiteralPath $python)) { throw 'Existing browser test runtime is missing.' }
$env:PLAYWRIGHT_BROWSERS_PATH=Join-Path $RuntimeRoot 'browsers'
$env:PYTHONIOENCODING='utf-8'
$env:BOVISOFT_TEST_URL='http://127.0.0.1:'+$Port
$root=Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $root
# Never attach a test to an unrelated or orphan server. ExclusiveAddressUse is
# important on Windows, where several PHP sockets can otherwise share a port.
$probe=[Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback,$Port)
$probe.Server.ExclusiveAddressUse=$true
try { $probe.Start() } finally { $probe.Stop() }
$fixture = if ($Scenario -in @('thumbnails','photo-forms','audit-context','profile','asset-policy','collaborative','revocation','integrated','inflight')) { 'prepare-thumbnails' } else { 'prepare' }
& rtk proxy php tests/manual/collaboration.php $fixture
if ($LASTEXITCODE -ne 0) { throw 'Fictitious fixture preparation failed.' }
$token=[Guid]::NewGuid().ToString('N')
$stdout=Join-Path $env:TEMP ('bovisoft-collaboration-'+$token+'.out')
$stderr=Join-Path $env:TEMP ('bovisoft-collaboration-'+$token+'.err')
$script=@{roles='account_roles';operations='collaborative_operations';production='collaborative_production';health='collaborative_health';finance='collaborative_finance';planning='collaborative_planning';insights='collaborative_insights';administration='collaborative_administration';audit='collaborative_audit';'confirmation-race'='sync_confirmation_race';trash='collaborative_trash';photos='collaborative_photos';thumbnails='animal_thumbnails';'photo-forms'='animal_photo_forms';'audit-context'='audit_context';profile='collaborative_profile';'asset-policy'='collaborative_asset_policy';collaborative='collaborative_offline';revocation='collaborative_revocation';integrated='collaborative_integrated';inflight='collaborative_inflight'}[$Scenario]
$server=$null
try {
    # Direct process ownership, no intermediary cmd.exe or undrained PIPE.
    $server=Start-Process -FilePath (Get-Command php).Source -ArgumentList @('-S',('127.0.0.1:'+$Port),'-t','public','tests/manual/collaboration.php') -WorkingDirectory $root -WindowStyle Hidden -PassThru -RedirectStandardOutput $stdout -RedirectStandardError $stderr
    $ready=$false
    for($attempt=0;$attempt -lt 40;$attempt++){
        if($server.HasExited){throw ('Test PHP server stopped. Local diagnostic: '+$stderr)}
        $client=[Net.Sockets.TcpClient]::new()
        try{$client.Connect('127.0.0.1',$Port);$ready=$true;break}catch{Start-Sleep -Milliseconds 100}finally{$client.Dispose()}
    }
    if(-not $ready){throw 'Test server did not start.'}
    & rtk proxy $python -u ('tests/browser/'+$script+'.py')
    $result=$LASTEXITCODE
} finally {
    if($server -and -not $server.HasExited){Stop-Process -Id $server.Id -ErrorAction SilentlyContinue}
    if($server){$server.Dispose()}
}
exit $result
