param([string]$XamppRoot='C:\xampp')
$ErrorActionPreference='Stop'
$php=Join-Path $XamppRoot 'php\php.exe'
$mysqlBin=Join-Path $XamppRoot 'mysql\bin'
$taskTempRoot=[IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')
$sandboxDir=Join-Path $taskTempRoot ('cogran-rf017-'+[Guid]::NewGuid().ToString('N'))
if([IO.Path]::GetDirectoryName([IO.Path]::GetFullPath($sandboxDir)) -ne $taskTempRoot -or (Test-Path -LiteralPath $sandboxDir)){throw 'Diretório descartável inválido.'}
New-Item -ItemType Directory -Path $sandboxDir | Out-Null
$listener=New-Object Net.Sockets.TcpListener([Net.IPAddress]::Loopback,0)
$listener.Start();$sandboxPort=$listener.LocalEndpoint.Port;$listener.Stop()
if($sandboxPort -eq 3306){throw 'Porta principal proibida.'}
$server=$null
try{
    $installer=Start-Process -FilePath (Join-Path $mysqlBin 'mysql_install_db.exe') -ArgumentList @(('--datadir="'+$sandboxDir+'"'),("--port="+$sandboxPort),'--silent') -WindowStyle Hidden -PassThru -Wait -RedirectStandardOutput ($sandboxDir+'.install.out') -RedirectStandardError ($sandboxDir+'.install.err')
    if($installer.ExitCode -ne 0){throw 'Inicialização descartável falhou; logs somente no TEMP.'}
    $server=Start-Process -FilePath (Join-Path $mysqlBin 'mysqld.exe') -ArgumentList @('--no-defaults',('--datadir="'+$sandboxDir+'"'),("--port="+$sandboxPort),'--bind-address=127.0.0.1','--skip-name-resolve','--innodb-buffer-pool-size=32M','--console') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $sandboxDir 'server.out') -RedirectStandardError (Join-Path $sandboxDir 'server.err')
    $ready=$false
    for($attempt=0;$attempt -lt 100;$attempt++){
        if($server.HasExited){throw 'Instância descartável encerrou antes do teste.'}
        $client=New-Object Net.Sockets.TcpClient
        try{$client.Connect('127.0.0.1',$sandboxPort);$ready=$true} catch{} finally{$client.Dispose()}
        if($ready){break}
        Start-Sleep -Milliseconds 100
    }
    if(!$ready){throw 'Instância descartável não iniciou.'}
    foreach($suite in @('tests/integration/concorrencia_saidas_mariadb.php','tests/integration/concorrencia_m3_integrado.php')){
        $suitePath=Join-Path ([IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))) $suite
        & $php $suitePath "--port=$sandboxPort" "--datadir=$sandboxDir"
        if($LASTEXITCODE -ne 0){throw "Suíte isolada falhou: $suite"}
    }
    "MariaDB descartável validado na porta $sandboxPort; principal não acessado pelos runners."
}finally{
    if($null -ne $server -and !$server.HasExited){Stop-Process -Id $server.Id;$server.WaitForExit()}
    $resolvedSandbox=[IO.Path]::GetFullPath($sandboxDir)
    if([IO.Path]::GetDirectoryName($resolvedSandbox) -ne $taskTempRoot -or [IO.Path]::GetFileName($resolvedSandbox) -notmatch '^cogran-rf017-[a-f0-9]{32}$'){throw 'Limpeza fora do TEMP exclusivo recusada.'}
    if(Test-Path -LiteralPath $resolvedSandbox){
        $rootItem=Get-Item -LiteralPath $resolvedSandbox
        $links=@(Get-ChildItem -LiteralPath $resolvedSandbox -Recurse -Force | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint })
        if(($rootItem.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $links.Count){throw 'Limpeza recusada: vínculo inesperado.'}
        Remove-Item -LiteralPath $resolvedSandbox -Recurse -Force
    }
    foreach($suffix in @('.install.out','.install.err')){
        $logPath=[IO.Path]::GetFullPath($sandboxDir+$suffix)
        if([IO.Path]::GetDirectoryName($logPath) -ne $taskTempRoot -or $logPath -ne $resolvedSandbox+$suffix){throw 'Log fora do TEMP exclusivo.'}
        if(Test-Path -LiteralPath $logPath){Remove-Item -LiteralPath $logPath -Force}
    }
    'Instância própria encerrada e seus temporários exclusivos removidos.'
}
