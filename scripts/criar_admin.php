<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('Acesso negado');}
ini_set('display_errors','0');ini_set('log_errors','0');ini_set('zend.exception_ignore_args','1');
try{
    require dirname(__DIR__).'/app/Core/Autoload.php';
    require __DIR__.'/lib/BootstrapAdmin.php';
    if(($argv[1]??'')==='--diagnostico'){
        [, $info]=BootstrapAdmin::connect(dirname(__DIR__));
        echo json_encode($info,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),PHP_EOL;
    }elseif(($argv[1]??'')==='--entrada-segura'){
        $raw=(string)stream_get_contents(STDIN,16384);
        // .NET Framework/PowerShell 5.1 pode antepor um BOM ao pipe StandardInput.
        // Aceitar apenas esse marcador inicial; o JSON e a senha mantêm validação integral.
        if(str_starts_with($raw,"\xEF\xBB\xBF"))$raw=substr($raw,3);
        $data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);unset($raw);
        if(!is_array($data))BootstrapAdmin::fail('DADOS_INVALIDOS','A entrada segura deve conter os dados do assistente.');
        BootstrapAdmin::create(dirname(__DIR__),$data);unset($data);
        echo 'Primeiro Administrador criado. A troca de senha será exigida no primeiro acesso.',PHP_EOL;
    }else{BootstrapAdmin::fail('MODO_INVALIDO','Execute scripts/criar_admin.ps1; para conferir sem gravar, use --diagnostico.');}
}catch(Throwable $e){
    $message=$e instanceof BootstrapAdminException?$e->getMessage():($e instanceof JsonException?
        'DADOS_INVALIDOS: Entrada segura inválida. Nenhuma conta foi criada.':
        'FALHA_INESPERADA: O assistente foi interrompido. Confira a instalação e o PHP utilizado. Nenhuma conta foi criada.');
    fwrite(STDERR,$message.PHP_EOL);exit(1);
}
