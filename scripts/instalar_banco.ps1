param(
    [string]$PhpExecutable='C:\xampp\php\php.exe',
    [ValidateRange(1,65535)][int]$PortaMariaDB=3306,
    [ValidatePattern('^[a-zA-Z][a-zA-Z0-9_]{0,63}$')][string]$Banco='cogran',
    [string]$ContaManutencao='root'
)
$ErrorActionPreference='Stop'
$secret=$null;$process=$null
try {
    if(-not(Test-Path -LiteralPath $PhpExecutable -PathType Leaf)){throw 'PHP não encontrado. Informe -PhpExecutable.'}
    Write-Host "Instalação NOVA: 127.0.0.1:$PortaMariaDB / $Banco"
    Write-Host 'Schema consolidado M1–M9 e seeds técnicos; nenhuma atualização incremental.'
    Write-Host 'Banco existente será recusado, mesmo vazio. Não é uma ferramenta de atualização.'
    Write-Host 'Em falha de DDL, pare para análise: não existe reversão automática.'
    if((Read-Host 'Digite CRIAR BANCO NOVO para prosseguir') -cne 'CRIAR BANCO NOVO'){throw 'Operação cancelada antes de conectar.'}
    $secret=Read-Host 'Senha da conta de manutenção (entrada protegida)' -AsSecureString
    $pointer=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($secret)
    try {
        $payload=@{host='127.0.0.1';port=[string]$PortaMariaDB;name=$Banco;username=$ContaManutencao;
            password=[Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer);confirmar='CRIAR BANCO NOVO'} | ConvertTo-Json -Compress
    }finally{[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)}
    $info=New-Object Diagnostics.ProcessStartInfo
    $info.FileName=$PhpExecutable
    $info.Arguments='-f "'+(Join-Path $PSScriptRoot 'instalar_banco.php')+'" -- --entrada-segura'
    $info.UseShellExecute=$false;$info.CreateNoWindow=$true
    $info.RedirectStandardInput=$true;$info.RedirectStandardOutput=$true;$info.RedirectStandardError=$true
    $info.StandardOutputEncoding=[Text.UTF8Encoding]::new($false)
    $info.StandardErrorEncoding=[Text.UTF8Encoding]::new($false)
    $process=New-Object Diagnostics.Process;$process.StartInfo=$info;[void]$process.Start()
    $writer=[IO.StreamWriter]::new($process.StandardInput.BaseStream,[Text.UTF8Encoding]::new($false))
    $writer.Write($payload);$writer.Dispose();$payload=$null
    $out=$process.StandardOutput.ReadToEnd();$err=$process.StandardError.ReadToEnd()
    $process.WaitForExit()
    if($process.ExitCode -ne 0){Write-Host $err;exit 1}
    Write-Host $out
    Write-Host 'Banco novo instalado. Configure os arquivos locais e crie o primeiro Administrador.'
}catch{Write-Error 'Instalação não concluída; nenhuma credencial será exibida.';exit 1}
finally{if($secret){$secret.Dispose()};if($process){$process.Dispose()};$payload=$null}
