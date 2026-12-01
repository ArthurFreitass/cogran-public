param([string]$XamppRoot='C:\xampp',[ValidateSet('M4','M5','M5Consolidado','M6','M7','M8','M9')][string]$Suite='M4')
$ErrorActionPreference='Stop'
$php=Join-Path $XamppRoot 'php\php.exe'
$mysqlBin=Join-Path $XamppRoot 'mysql\bin'
$taskTempRoot=[IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')
$sandboxDir=Join-Path $taskTempRoot ('cogran-m4-'+[Guid]::NewGuid().ToString('N'))
if([IO.Path]::GetDirectoryName([IO.Path]::GetFullPath($sandboxDir)) -ne $taskTempRoot -or (Test-Path -LiteralPath $sandboxDir)){throw 'Diretório descartável inválido.'}
New-Item -ItemType Directory -Path $sandboxDir | Out-Null
$listener=New-Object Net.Sockets.TcpListener([Net.IPAddress]::Loopback,0)
$listener.Start();$sandboxPort=$listener.LocalEndpoint.Port;$listener.Stop()
if($sandboxPort -eq 3306){throw 'Porta principal proibida.'}
$server=$null
try{
    $installer=Start-Process -FilePath (Join-Path $mysqlBin 'mysql_install_db.exe') -ArgumentList @(('--datadir="'+$sandboxDir+'"'),("--port="+$sandboxPort),'--silent') -WindowStyle Hidden -PassThru -Wait -RedirectStandardOutput ($sandboxDir+'.install.out') -RedirectStandardError ($sandboxDir+'.install.err')
    if($installer.ExitCode -ne 0){throw 'Inicialização descartável falhou; logs somente no TEMP.'}
    # O bootstrap Windows inclui "test" vazio; retirar somente esse diretório
    # recém-criado antes de iniciar TCP. Bases de aplicação: apenas as duas M4.
    $bootstrapTest=[IO.Path]::GetFullPath((Join-Path $sandboxDir 'test'))
    if(Test-Path -LiteralPath $bootstrapTest){
        if([IO.Path]::GetDirectoryName($bootstrapTest) -ne [IO.Path]::GetFullPath($sandboxDir) -or [IO.Path]::GetFileName($bootstrapTest) -ne 'test'){throw 'Bootstrap fora do descartável.'}
        $bootstrapItem=Get-Item -LiteralPath $bootstrapTest
        $links=@(Get-ChildItem -LiteralPath $bootstrapTest -Force -Recurse | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint })
        if(($bootstrapItem.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $links.Count -gt 0){throw 'Bootstrap contém vínculo inesperado.'}
        Remove-Item -LiteralPath $bootstrapTest -Recurse -Force
    }
    $server=Start-Process -FilePath (Join-Path $mysqlBin 'mysqld.exe') -ArgumentList @('--no-defaults',('--datadir="'+$sandboxDir+'"'),("--port="+$sandboxPort),'--bind-address=127.0.0.1','--skip-name-resolve','--innodb-buffer-pool-size=32M','--console') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $sandboxDir 'server.out') -RedirectStandardError (Join-Path $sandboxDir 'server.err')
    $ready=$false
    for($attempt=0;$attempt -lt 100;$attempt++){
        if($server.HasExited){throw 'Instância descartável encerrou antes do teste.'}
        $client=New-Object Net.Sockets.TcpClient
        try{$client.Connect('127.0.0.1',$sandboxPort);$ready=$true}catch{}finally{$client.Dispose()}
        if($ready){break};Start-Sleep -Milliseconds 100
    }
    if(!$ready){throw 'Instância descartável não iniciou.'}
    $suiteFile=switch($Suite){
        'M5' {'tests/integration/concorrencia_m5_mariadb.php'}
        'M5Consolidado' {'tests/integration/homologacao_m5_consolidada.php'}
        'M6' {'tests/integration/concorrencia_m6_mariadb.php'}
        'M7' {'tests/integration/concorrencia_m7_mariadb.php'}
        'M8' {'tests/integration/relatorios_m8_mariadb.php'}
        'M9' {'tests/integration/administracao_m9_mariadb.php'}
        default {'tests/integration/concorrencia_m4_mariadb.php'}
    }
    $suiteFile=Join-Path ([IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))) $suiteFile
    & $php $suiteFile "--port=$sandboxPort" "--datadir=$sandboxDir"
    if($LASTEXITCODE -ne 0){throw 'Suíte isolada falhou.'}
    "MariaDB $Suite descartável validado na porta $sandboxPort; principal não acessado."
}finally{
    if($null -ne $server -and !$server.HasExited){Stop-Process -Id $server.Id;$server.WaitForExit()}
    # Somente o diretório novo desta chamada e seus dois logs externos.
    # Nunca enumerar/remover outras instâncias cogran-m4-* já existentes.
    $resolvedSandbox=[IO.Path]::GetFullPath($sandboxDir)
    if([IO.Path]::GetDirectoryName($resolvedSandbox) -ne $taskTempRoot -or [IO.Path]::GetFileName($resolvedSandbox) -notmatch '^cogran-m4-[a-f0-9]{32}$'){throw 'Limpeza bloqueada: destino fora do TEMP exclusivo.'}
    if(Test-Path -LiteralPath $resolvedSandbox){
        $rootItem=Get-Item -LiteralPath $resolvedSandbox
        $reparse=@(Get-ChildItem -LiteralPath $resolvedSandbox -Force -Recurse | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint })
        if(($rootItem.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $reparse.Count -gt 0){throw 'Limpeza bloqueada: vínculo de filesystem inesperado.'}
        Remove-Item -LiteralPath $resolvedSandbox -Recurse -Force
    }
    foreach($suffix in @('.install.out','.install.err')){
        $logPath=[IO.Path]::GetFullPath($sandboxDir+$suffix)
        if([IO.Path]::GetDirectoryName($logPath) -ne $taskTempRoot -or $logPath -ne $resolvedSandbox+$suffix){throw 'Log fora do TEMP exclusivo.'}
        if(Test-Path -LiteralPath $logPath){Remove-Item -LiteralPath $logPath -Force}
    }
    'Instância iniciada por este helper encerrada e seus temporários exclusivos removidos.'
}
