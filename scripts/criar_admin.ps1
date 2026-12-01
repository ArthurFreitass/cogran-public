param([string]$PhpExecutable='C:\xampp\php\php.exe')
$ErrorActionPreference='Stop'
$securePassword=$null;$secureConfirmation=$null;$payload=$null
function Invoke-AdminPhp([string]$Mode,[string]$InputJson='') {
    $process=$null
    try{
        $info=New-Object Diagnostics.ProcessStartInfo
        $info.FileName=$PhpExecutable
        $info.Arguments='-f "'+(Join-Path $PSScriptRoot 'criar_admin.php')+'" -- '+$Mode
        $info.WorkingDirectory=[IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
        $info.UseShellExecute=$false;$info.CreateNoWindow=$true
        $info.RedirectStandardInput=$true;$info.RedirectStandardOutput=$true;$info.RedirectStandardError=$true
        $info.StandardOutputEncoding=[Text.UTF8Encoding]::new($false);$info.StandardErrorEncoding=[Text.UTF8Encoding]::new($false)
        $process=New-Object Diagnostics.Process;$process.StartInfo=$info;[void]$process.Start()
        $writer=[IO.StreamWriter]::new($process.StandardInput.BaseStream,[Text.UTF8Encoding]::new($false))
        $writer.Write($InputJson);$writer.Dispose()
        $out=$process.StandardOutput.ReadToEnd();$err=$process.StandardError.ReadToEnd();$process.WaitForExit()
        return @{Code=$process.ExitCode;Output=$out;Error=$err}
    }finally{if($process){$process.Dispose()}}
}
function Read-PlainText([Security.SecureString]$value){
    $pointer=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($value)
    try{[Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer)}finally{[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)}
}
try{
    if(-not(Test-Path -LiteralPath $PhpExecutable -PathType Leaf)){Write-Host 'PHP_AUSENTE: Informe -PhpExecutable com o PHP CLI do XAMPP.';exit 1}
    $diagnostic=Invoke-AdminPhp '--diagnostico'
    if($diagnostic.Code -ne 0){Write-Host $diagnostic.Error;exit 1}
    $target=$diagnostic.Output|ConvertFrom-Json
    Write-Host 'Criação local do primeiro Administrador. Só permite um banco sem usuários.'
    Write-Host ('Destino confirmado pelo servidor: {0}:{1} / {2}' -f $target.host,$target.porta,$target.banco)
    Write-Host ('PHP {0}; configuração: config/database.php desta cópia.' -f $target.php)
    if($target.usuarios -ne 0){Write-Host 'USUARIOS_EXISTENTES: Este banco já possui usuários. Nenhuma conta foi criada.';exit 1}
    $expected=Read-Host 'Confirme o banco: digite o nome que você criou no instalador'
    if($expected -cne $target.banco){Write-Host 'BANCO_INCORRETO: O nome confirmado difere da configuração. Nenhuma conta foi criada.';exit 1}
    Write-Host 'Senha: ao menos 10 caracteres, no máximo 72 bytes UTF-8; senhas comuns são recusadas (AUT03).'
    $name=Read-Host 'Nome';$login=Read-Host 'Usuário'
    $securePassword=Read-Host 'Senha provisória' -AsSecureString
    $secureConfirmation=Read-Host 'Confirme a senha' -AsSecureString
    $payload=@{nome=$name;login=$login;senha=(Read-PlainText $securePassword);confirmacao=(Read-PlainText $secureConfirmation);banco_esperado=$expected}|ConvertTo-Json -Compress
    $result=Invoke-AdminPhp '--entrada-segura' $payload;$payload=$null
    if($result.Code -ne 0){Write-Host $result.Error;exit 1}
    Write-Host $result.Output
    exit 0
}catch{Write-Host 'ASSISTENTE_INTERROMPIDO: Confira o executável PHP e a instalação. Nenhuma credencial será exibida.';exit 1}
finally{if($securePassword){$securePassword.Dispose()};if($secureConfirmation){$secureConfirmation.Dispose()};$payload=$null}
