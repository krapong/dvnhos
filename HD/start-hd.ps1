param([int]$Port = 8097,[switch]$Restart)
$ErrorActionPreference='Stop'
if($Port -ne 8097){throw 'This local server is configured for port 8097.'}
try {
    $hdExisting=Invoke-WebRequest -Uri 'http://127.0.0.1:8097/' -Method Head -NoProxy -TimeoutSec 1
    if(($hdExisting.Headers['X-HD-Application'] -contains 'HD-Command-Center') -and -not $Restart){Write-Output 'HD server is already running: http://127.0.0.1:8097/';return}
} catch {}
$hdRoot=$PSScriptRoot
$hdRuntime=Join-Path 'C:\Users\Lenovo\.codex\visualizations\2026\12\09\01a25a98-28b4-7731-852f-7b32f9605c57' 'runtime'
New-Item -ItemType Directory -Path $hdRuntime -Force | Out-Null
$hadPassword=Test-Path Env:\HD_DB_PASSWORD
$hadAppPassword=Test-Path Env:\HD_APP_DB_PASSWORD
$hadAppUser=Test-Path Env:\HD_APP_DB_USER
$previousEnabled=$env:HD_APP_DB_ENABLED
try {
    if(-not $hadPassword){
        $hdSecure=Read-Host 'HOSxP password' -AsSecureString
        $hdPointer=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($hdSecure)
        try {$env:HD_DB_PASSWORD=[Runtime.InteropServices.Marshal]::PtrToStringBSTR($hdPointer)} finally {[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($hdPointer)}
    }
    if(-not $hadAppUser){$env:HD_APP_DB_USER='maechaem'}
    if(-not $hadAppPassword){
        $hdAppSecure=Read-Host 'nursing_center application database password' -AsSecureString
        $hdAppPointer=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($hdAppSecure)
        try {$env:HD_APP_DB_PASSWORD=[Runtime.InteropServices.Marshal]::PtrToStringBSTR($hdAppPointer)} finally {[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($hdAppPointer)}
    }
    $env:HD_APP_DB_ENABLED='1'
    if($Restart){
        $hdPidPath=Join-Path $hdRuntime 'server.pid'
        if(Test-Path -LiteralPath $hdPidPath){
            $hdOldId=[int](Get-Content -LiteralPath $hdPidPath -Raw).Trim()
            $hdOldProcess=Get-CimInstance Win32_Process -Filter "ProcessId=$hdOldId" -ErrorAction SilentlyContinue
            $hdExpectedRouter=Join-Path $hdRoot 'public\router.php'
            if($hdOldProcess){
                if($hdOldProcess.Name -ne 'php.exe' -or $hdOldProcess.CommandLine.IndexOf($hdExpectedRouter,[StringComparison]::OrdinalIgnoreCase) -lt 0){throw 'PID does not belong to this HD server; refusing to stop it.'}
                Stop-Process -Id $hdOldId -ErrorAction Stop
            }
        }
    }
    $hdProcess=Start-Process -FilePath 'C:\xampp\php\php.exe' -ArgumentList @('-S','127.0.0.1:8097','-t',('"'+(Join-Path $hdRoot 'public')+'"'),('"'+(Join-Path $hdRoot 'public\router.php')+'"')) -WorkingDirectory $hdRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $hdRuntime 'server-output.log') -RedirectStandardError (Join-Path $hdRuntime 'server-error.log') -PassThru
    Set-Content -LiteralPath (Join-Path $hdRuntime 'server.pid') -Value $hdProcess.Id
    $hdReady=$false
    for($hdAttempt=0;$hdAttempt -lt 20;$hdAttempt++){
        if($hdProcess.HasExited){throw 'PHP server exited. See the private runtime server-error.log.'}
        try{$hdResponse=Invoke-WebRequest -Uri 'http://127.0.0.1:8097/' -Method Head -NoProxy -TimeoutSec 1;$hdReady=$hdResponse.StatusCode -eq 200}catch{}
        if($hdReady){break}
        Start-Sleep -Milliseconds 100
    }
    if(-not $hdReady){throw 'PHP server did not become ready on port 8097.'}
    Write-Output "HD server PID $($hdProcess.Id): http://127.0.0.1:8097/"
} finally {
    if(-not $hadPassword){Remove-Item Env:\HD_DB_PASSWORD -ErrorAction SilentlyContinue}
    if(-not $hadAppPassword){Remove-Item Env:\HD_APP_DB_PASSWORD -ErrorAction SilentlyContinue}
    if(-not $hadAppUser){Remove-Item Env:\HD_APP_DB_USER -ErrorAction SilentlyContinue}
    if($null -eq $previousEnabled){Remove-Item Env:\HD_APP_DB_ENABLED -ErrorAction SilentlyContinue}else{$env:HD_APP_DB_ENABLED=$previousEnabled}
}
