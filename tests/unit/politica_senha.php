<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/Core/Autoload.php';
use Cogran\Services\PoliticaSenha;
$policy=require dirname(__DIR__,2).'/config/auth.php';
$cases=[
    ['Ab3x!7zPq',false], // AUT03: nove caracteres.
    ['Ab3x!7zPq9',true],
    [str_repeat("\xc3\xa9",9),false],
    ["\xc3\xa9\xc3\xa1\xc3\xad\xc3\xb3\xc3\xba\xc3\xa7X4!k",true], // Dez caracteres, mais de dez bytes.
    ['1234567890',false],['Password123!',false],['COGRAN12345',false],
    ['aaaaaaaaaa',false],[str_repeat('x',73),false],
    ["senha\0com-nulo",false],["utf8-invalido\xff",false],
    [bin2hex(random_bytes(16)),true],
];
foreach($cases as [$password,$accepted]) {
    $errors=PoliticaSenha::errors($password,$policy);
    if(($errors===[])!==$accepted) throw new RuntimeException('AUT03: política de senha divergente.');
    foreach($errors as $error) if(strpos($error,$password)!==false) throw new RuntimeException('RNF013: senha exposta na validação.');
}
echo 'AUT03/RNF017: '.count($cases)." verificações de política aprovadas.\n";
