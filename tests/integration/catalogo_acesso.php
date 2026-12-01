<?php
declare(strict_types=1);
// Somente SELECT no MariaDB configurado. Sem usuários fictícios nem alterações de vínculos.
require dirname(__DIR__,2).'/app/Core/Autoload.php';
use Cogran\Core\{Database,DatabaseDiagnostic};
use Cogran\Services\AutorizacaoService;
$checks=0;
function catalogCheck(bool $ok,string $label): void {
    global $checks;
    if(!$ok) throw new RuntimeException($label);
    $checks++;
}
try {
    $pdo=Database::connect();
    $seed=file_get_contents(dirname(__DIR__,2).'/database/seeds.sql');
    preg_match('/INSERT INTO permissao \(codigo,descricao\) VALUES(.*?);/s',$seed,$permissionBlock);
    preg_match_all("/\('([^']+)'/",$permissionBlock[1],$codes);
    $permissions=$pdo->query('SELECT id,codigo FROM permissao')->fetchAll(PDO::FETCH_KEY_PAIR);
    catalogCheck(count($permissions)===27 && array_diff($codes[1],array_values($permissions))===[],'Catálogo de permissões divergente');
    preg_match('/INSERT INTO cargo \(nome,descricao,ativo\) VALUES(.*?);/s',$seed,$roleBlock);
    preg_match_all("/\('([^']+)'/",$roleBlock[1],$names);
    // Verifica os cinco cargos originais; RF006 permite cargos adicionais legítimos.
    $roles=$pdo->query('SELECT id,nome FROM cargo WHERE ativo=1 AND id BETWEEN 1 AND 5')->fetchAll(PDO::FETCH_KEY_PAIR);
    catalogCheck(count($roles)===5 && array_diff($names[1],array_values($roles))===[],'Perfis iniciais divergentes');
    preg_match_all('/INSERT INTO cargo_permissao \(cargo_id, permissao_id, escopo\)\s*(SELECT.*?);/s',$seed,$selects);
    $expected=[];
    // Executar somente o SELECT de cada associação proposta no seed; nunca INSERT/seed.
    foreach($selects[1] as $select) {
        foreach($pdo->query($select)->fetchAll(PDO::FETCH_NUM) as [$role,$permission,$scope]) $expected[$role][$permissions[$permission]]=$scope;
    }
    $actual=[];
    foreach($pdo->query('SELECT cargo_id,permissao_id,escopo FROM cargo_permissao')->fetchAll(PDO::FETCH_NUM) as [$role,$permission,$scope]) $actual[$role][$permissions[$permission]]=$scope;
    $originalLinks=array_intersect_key($actual,$roles);
    catalogCheck(array_sum(array_map('count',$originalLinks))===78,'Quantidade de vínculos originais divergente');
    foreach($roles as $id=>$name) {
        foreach($codes[1] as $code) {
            $exists=array_key_exists($code,$expected[$id]??[]);
            $realExists=array_key_exists($code,$actual[$id]??[]);
            catalogCheck($exists===$realExists && (!$exists || $expected[$id][$code]===$actual[$id][$code]),'Vínculo/escopo divergente no perfil');
            $scope=$expected[$id][$code]??null;
            catalogCheck(AutorizacaoService::allows($actual[$id]??[],$code,$scope)===$exists,'AUT07: autorização divergente da associação');
            if($exists && $scope!==null) catalogCheck(!AutorizacaoService::allows($actual[$id],$code),'AUT06: escopo restrito não pode virar irrestrito');
        }
    }
    echo "Catálogo RBAC: $checks verificações aprovadas (somente leitura). Não comprova autorização de endpoints futuros.\n";
} catch(Throwable $error) {
    fwrite(STDERR,$error instanceof PDOException ? DatabaseDiagnostic::category($error)."\n" : "Catálogo RBAC divergente ou indisponível; revise os seeds e os metadados sem reimportar automaticamente.\n");
    exit(1);
}
