param([ValidateSet('Recuperar','Diagnostico')][string]$Modo='Recuperar',[string]$PhpExecutable='C:\xampp\php\php.exe')
$ErrorActionPreference='Stop'
function Confirmar-ConsoleRecuperacao {
    if ([Console]::IsInputRedirected -or [Console]::IsOutputRedirected) { throw 'CONSOLE_INDISPONIVEL' }
}
function Ler-SegredoRecuperacao([string]$Prompt) {
    try { $value=Read-Host $Prompt -AsSecureString } catch { throw 'LEITURA_FALHOU' }
    if ($null -eq $value -or $value.Length -eq 0) { if ($value) {$value.Dispose()}; throw 'SENHA_VAZIA' }
    return $value
}
function Converter-SegredoRecuperacao([Security.SecureString]$Value) {
    $ptr=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($Value)
    try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
}
function Receber-Recuperacao($Processo) {
    $line=$Processo.StandardOutput.ReadLine()
    if ($null -eq $line) { throw 'PHP_COMUNICACAO' }
    try { $response=$line | ConvertFrom-Json } catch { throw 'PHP_COMUNICACAO' }
    if ($response.etapa -eq 'erro') { Write-Host $response.mensagem; throw 'PHP_RECUSOU' }
    return $response
}
# Dot-source somente para testes das funcoes; nao inicia PHP/banco.
if ($MyInvocation.InvocationName -eq '.') { return }
$processo=$null; $senha=$null; $confirmacao=$null; $payload=$null; $writer=$null
$iniciado=$false; $concluido=$false; $falhaTratada=$false; $envioFinal=$false
try {
    Confirmar-ConsoleRecuperacao
    Write-Host 'Ctrl+C cancela antes do envio final. Nao use senhas reais no diagnostico.'
    if ($Modo -eq 'Diagnostico') {
        $senha=Ler-SegredoRecuperacao 'Digite uma palavra FICTICIA de teste (entrada protegida)'
        Write-Host 'Captura protegida funcionou. Nenhum PHP ou banco foi acessado.'
        $concluido=$true
    } else {
        $start=New-Object Diagnostics.ProcessStartInfo
        $start.FileName=$PhpExecutable
        $start.Arguments='-f "'+(Join-Path $PSScriptRoot 'redefinir_senha_admin.php')+'" -- --pipe-local'
        $start.UseShellExecute=$false; $start.CreateNoWindow=$true
        $start.RedirectStandardInput=$true; $start.RedirectStandardOutput=$true; $start.RedirectStandardError=$true
        $start.StandardOutputEncoding=New-Object Text.UTF8Encoding($false)
        $start.StandardErrorEncoding=New-Object Text.UTF8Encoding($false)
        $processo=New-Object Diagnostics.Process; $processo.StartInfo=$start
        try { $null=$processo.Start(); $iniciado=$true } catch { throw 'PHP_INICIO' }
        $writer=New-Object IO.StreamWriter($processo.StandardInput.BaseStream,(New-Object Text.UTF8Encoding($false)))
        $writer.AutoFlush=$true
        $list=Receber-Recuperacao $processo
        if ($list.etapa -ne 'contas') { throw 'PHP_COMUNICACAO' }
        foreach ($conta in $list.contas) { Write-Host ('ID {0} / {1} / {2} / ativo {3}' -f $conta.id,$conta.login,$conta.cargo,$conta.ativo) }
        $id=Read-Host 'ID explicito do Administrador (Enter cancela)'
        if ($id -notmatch '^[1-9][0-9]*$') { throw 'CANCELADO' }
        $writer.WriteLine((@{id=$id}|ConvertTo-Json -Compress))
        $selected=Receber-Recuperacao $processo
        if ($selected.etapa -ne 'selecionado' -or [string]$selected.id -ne $id) { throw 'PHP_COMUNICACAO' }
        Write-Host ('Selecionado: ID {0} / {1}' -f $selected.id,$selected.login)
        Write-Host 'Minimo 10 caracteres, maximo 72 bytes UTF-8; sem comuns/reutilizacao. Bloqueios permanecem; troca obrigatoria e revogacao de sessoes.'
        $senha=Ler-SegredoRecuperacao 'Nova senha provisoria (entrada protegida)'
        $confirmacao=Ler-SegredoRecuperacao 'Confirme a senha (entrada protegida)'
        $approval=Read-Host "Para gravar, digite REDEFINIR $id (Enter cancela)"
        if ($approval -cne "REDEFINIR $id") { throw 'CANCELADO' }
        $payload=@{senha=(Converter-SegredoRecuperacao $senha);confirmacao=(Converter-SegredoRecuperacao $confirmacao);aprovacao=$approval}|ConvertTo-Json -Compress
        $envioFinal=$true; $writer.WriteLine($payload); $payload=$null
        $result=Receber-Recuperacao $processo
        $writer.Dispose(); $writer=$null; $processo.WaitForExit()
        if ($result.etapa -ne 'sucesso' -or $processo.ExitCode -ne 0) { throw 'PHP_COMUNICACAO' }
        Write-Host $result.mensagem
        $concluido=$true
    }
} catch {
    $falhaTratada=$true
    $messages=@{
        CONSOLE_INDISPONIVEL='Console indisponivel: abra um PowerShell interativo, sem redirecionamentos.'
        LEITURA_FALHOU='Falha na captura protegida. Nenhuma senha foi enviada.'
        SENHA_VAZIA='Entrada vazia; operacao cancelada antes do envio.'
        CANCELADO='Operacao cancelada antes do envio da credencial.'
        PHP_INICIO='Nao foi possivel iniciar o PHP. Verifique o executavel XAMPP.'
        PHP_COMUNICACAO='Comunicacao com PHP interrompida. Se houve envio final, confira a auditoria antes de repetir.'
        PHP_RECUSOU='O PHP recusou a operacao; veja a mensagem segura acima.'
    }
    $code=$_.Exception.Message
    if ($messages.ContainsKey($code)) { Write-Host $messages[$code] } else { Write-Host 'Falha local no assistente. Nenhum detalhe secreto sera exibido; confira a auditoria se houve envio final.' }
    exit 1
} finally {
    $payload=$null
    if ($senha) {$senha.Dispose()}; if ($confirmacao) {$confirmacao.Dispose()}
    if ($writer) {try {$writer.Dispose()} catch {}}
    if ($processo) { try { if ($iniciado -and -not $processo.HasExited) {$processo.Kill()} } catch {} finally {$processo.Dispose()} }
    if (-not $concluido -and -not $falhaTratada) {
        if ($envioFinal) {Write-Host 'Interrompido apos envio final. Confira a auditoria antes de repetir.'}
        else {Write-Host 'Operacao cancelada antes do envio; nenhuma credencial enviada.'}
    }
}
