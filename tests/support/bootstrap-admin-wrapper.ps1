# Ensaio de Read-Host em processo separado; nunca recebe segredos em argv.
param([string]$Wrapper,[string]$PhpExecutable)
$ErrorActionPreference='Stop'
$file=[IO.Path]::GetFullPath($Wrapper)
$sandbox=[IO.Directory]::GetParent($file).Parent.Parent.FullName
$temp=[IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')
if([IO.Path]::GetDirectoryName($sandbox) -ne $temp -or [IO.Path]::GetFileName($sandbox) -notmatch '^cogran-public-teste-[a-f0-9]{32}$' -or [IO.Path]::GetFileName($file) -ne 'criar_admin.ps1'){throw 'Wrapper fora da cópia TEMP de instalação.'}
$global:CogranBootstrapFixture=[Console]::In.ReadToEnd()|ConvertFrom-Json
function Read-Host {
    param([string]$Prompt,[switch]$AsSecureString)
    $v=switch -Regex ($Prompt){
        '^Nome$' {$global:CogranBootstrapFixture.nome;break}
        '^Usu' {$global:CogranBootstrapFixture.login;break}
        '^Senha provis' {$global:CogranBootstrapFixture.senha;break}
        '^Confirme a senha$' {$global:CogranBootstrapFixture.confirmacao;break}
        '^Confirme o banco' {$global:CogranBootstrapFixture.banco_esperado;break}
        default {throw 'Prompt não previsto no ensaio.'}
    }
    if($AsSecureString){ConvertTo-SecureString -String $v -AsPlainText -Force}else{$v}
}
& $Wrapper -PhpExecutable $PhpExecutable
exit $LASTEXITCODE
