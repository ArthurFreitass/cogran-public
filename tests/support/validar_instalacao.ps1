param([string]$XamppRoot='C:\xampp',[string]$Capturas='')
$ErrorActionPreference='Stop'
$project=[IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$php=Join-Path $XamppRoot 'php\php.exe';$bin=Join-Path $XamppRoot 'mysql\bin'
$temp=[IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')
$work=Join-Path $temp ('cogran-public-teste-'+[guid]::NewGuid().ToString('N'))
if(Test-Path -LiteralPath $work){throw 'TEMP exclusivo já existe.'}
[void][IO.Directory]::CreateDirectory($work)
$data=Join-Path $work 'data';$case=Join-Path $work 'Instalacao com espacos'
[void][IO.Directory]::CreateDirectory($case)
$server=$null
try{
    # Copiar somente arquivos públicos; nunca ler/copiar a configuração do usuário.
    $files=@(Get-ChildItem -LiteralPath $project -Recurse -File | Where-Object {
        $r=$_.FullName.Substring($project.Length+1).Replace('\','/')
        $r -notmatch '^(?:[.]git|dist|docs|wireframe|utils|img|vendor|node_modules)/|^config/(app|database|demo[.]local)[.]php$|^storage/' -and
        $_.Extension -in @('.php','.ps1','.js','.mjs','.css','.sql','.svg','.md','.htaccess') -and
        -not ($_.Attributes -band [IO.FileAttributes]::ReparsePoint)
    })
    foreach($file in $files){
        $relative=$file.FullName.Substring($project.Length+1)
        $target=Join-Path $case $relative
        [void][IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($target))
        Copy-Item -LiteralPath $file.FullName -Destination $target
    }
    foreach($relative in @('storage\logs','storage\importacoes\temporarios','storage\importacoes\processados','storage\exportacoes','storage\backups')){
        [void][IO.Directory]::CreateDirectory((Join-Path $case $relative))
    }
    $listener=[Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback,0)
    $listener.Start();$port=$listener.LocalEndpoint.Port;$listener.Stop()
    if($port -eq 3306){throw 'Porta principal recusada.'}
    $init=Start-Process -FilePath (Join-Path $bin 'mysql_install_db.exe') -ArgumentList @(('--datadir="'+$data+'"'),('--port='+$port),'--silent') -WindowStyle Hidden -PassThru -Wait -RedirectStandardOutput (Join-Path $work 'init.out') -RedirectStandardError (Join-Path $work 'init.err')
    if($init.ExitCode -ne 0){throw 'Inicialização MariaDB isolada falhou.'}
    $server=Start-Process -FilePath (Join-Path $bin 'mysqld.exe') -ArgumentList @('--no-defaults',('--datadir="'+$data+'"'),('--port='+$port),'--bind-address=127.0.0.1','--skip-name-resolve','--innodb-buffer-pool-size=32M','--console') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $work 'server.out') -RedirectStandardError (Join-Path $work 'server.err')
    $ready=$false
    for($i=0;$i -lt 100;$i++){
        if($server.HasExited){throw 'Servidor descartável encerrou.'}
        $client=[Net.Sockets.TcpClient]::new()
        try{$client.Connect('127.0.0.1',$port);$ready=$true}catch{}finally{$client.Dispose()}
        if($ready){break};Start-Sleep -Milliseconds 100
    }
    if(-not $ready){throw 'MariaDB isolado indisponível.'}
    & $php (Join-Path $PSScriptRoot '..\integration\instalacao_limpa.php') ('--port='+$port) ('--datadir='+$data) ('--case='+$case) ('--work='+$work)
    if($LASTEXITCODE -ne 0){throw 'Instalação limpa reprovada.'}
    if($Capturas){
        $output=[IO.Path]::GetFullPath($Capturas)
        if($output.StartsWith($project+[IO.Path]::DirectorySeparatorChar)){throw 'Capturas devem ficar fora do código público.'}
        [void][IO.Directory]::CreateDirectory($output)
        foreach($name in @('login-desktop.png','login-celular.png')){
            $source=Join-Path $work $name;$target=Join-Path $output $name
            if(Test-Path -LiteralPath $source){if(Test-Path -LiteralPath $target){throw 'Captura existente não será substituída.'};Copy-Item -LiteralPath $source -Destination $target}
        }
    }
}finally{
    if($server -and -not $server.HasExited){$owned=[Diagnostics.Process]::GetProcessById($server.Id);try{$owned.Kill();[void]$owned.WaitForExit(5000)}finally{$owned.Dispose()}}
    $resolved=[IO.Path]::GetFullPath($work)
    if([IO.Path]::GetDirectoryName($resolved) -ne $temp -or [IO.Path]::GetFileName($resolved) -notmatch '^cogran-public-teste-[a-f0-9]{32}$'){throw 'Limpeza fora do TEMP próprio recusada.'}
    if(Test-Path -LiteralPath $resolved){
        $links=@(Get-ChildItem -LiteralPath $resolved -Recurse -Force | Where-Object {$_.Attributes -band [IO.FileAttributes]::ReparsePoint})
        if((Get-Item -LiteralPath $resolved).Attributes -band [IO.FileAttributes]::ReparsePoint -or $links.Count){throw 'Limpeza recusada: link inesperado.'}
        Remove-Item -LiteralPath $resolved -Recurse -Force
    }
    Write-Output 'Somente processos próprios e diretório TEMP exclusivo foram encerrados/removidos.'
}
