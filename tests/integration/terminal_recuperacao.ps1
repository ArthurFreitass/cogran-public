$ErrorActionPreference='Stop'
. "$PSScriptRoot\..\..\scripts\redefinir_senha_admin.ps1"
$script:checks=0
function Check($ok) {if(-not $ok){throw 'Teste de terminal falhou'};$script:checks++}
$tokens=$null;$parseErrors=$null
$null=[Management.Automation.Language.Parser]::ParseFile((Join-Path $PSScriptRoot '..\..\scripts\redefinir_senha_admin.ps1'),[ref]$tokens,[ref]$parseErrors)
Check ($parseErrors.Count -eq 0)
# Funcoes de captura testadas com leitor simulado; nao alegar teclado real aqui.
$script:fiction=[guid]::NewGuid().ToString('N')
function Read-Host {param($Prompt,[switch]$AsSecureString);return ConvertTo-SecureString $script:fiction -AsPlainText -Force}
$secure=Ler-SegredoRecuperacao 'Teste'
Check ($secure -is [Security.SecureString])
Check ((Converter-SegredoRecuperacao $secure) -ceq $script:fiction)
$secure.Dispose()
function Read-Host {param($Prompt,[switch]$AsSecureString);return New-Object Security.SecureString}
$caught='';try{$null=Ler-SegredoRecuperacao 'Teste'}catch{$caught=$_.Exception.Message}
Check ($caught -eq 'SENHA_VAZIA')
function Read-Host {throw $script:fiction}
$caught='';try{$null=Ler-SegredoRecuperacao 'Teste'}catch{$caught=$_.Exception.Message}
Check ($caught -eq 'LEITURA_FALHOU' -and $caught -notmatch $script:fiction)
foreach($response in @('', 'json-invalido')) {
 $fake=[pscustomobject]@{StandardOutput=(New-Object IO.StringReader($response))}
 $caught='';try{$null=Receber-Recuperacao $fake}catch{$caught=$_.Exception.Message}
 Check ($caught -eq 'PHP_COMUNICACAO')
}
$fake=[pscustomobject]@{StandardOutput=(New-Object IO.StringReader('{"etapa":"erro","mensagem":"Erro ficticio seguro"}'))}
$caught='';try{$null=Receber-Recuperacao $fake}catch{$caught=$_.Exception.Message}
Check ($caught -eq 'PHP_RECUSOU')
if([Console]::IsInputRedirected -or [Console]::IsOutputRedirected){$caught='';try{Confirmar-ConsoleRecuperacao}catch{$caught=$_.Exception.Message};Check ($caught -eq 'CONSOLE_INDISPONIVEL')}
Write-Host "Terminal: $script:checks verificacoes aprovadas; sem banco."
