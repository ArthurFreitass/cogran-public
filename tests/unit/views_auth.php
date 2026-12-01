<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/Core/Autoload.php';
use Cogran\Core\View;
use Cogran\Models\Usuario;
$policy=require dirname(__DIR__,2).'/config/auth.php';
$user=new Usuario(1,'<script>alert(1)</script>','Perfil fictício',true,time()+90);
$checks=0;
ob_start(); // Nenhum header foi enviado durante a renderização dos casos.
foreach(['auth/login','auth/alterar-senha','dashboard/index'] as $template) {
    $data=['policy'=>$policy,'error'=>'<b>erro</b>','basePath'=>'/cogran/public'];
    if($template!=='auth/login') $data+=['user'=>$user,'title'=>$template==='dashboard/index'?'Visão geral do PCP':'Alterar senha','permissions'=>['visualizar_dashboard'=>null],'scope'=>null];
    ob_start(); View::render($template,$data); $html=ob_get_clean();
    if(strpos($html,'<script>alert(1)</script>')!==false || strpos($html,'<b>erro</b>')!==false) throw new RuntimeException('View não escapou dados.');
    $checks++;
    if(strpos($html,'name="_csrf"')===false) throw new RuntimeException('CSRF ausente no formulário/menu.');
    $checks++;
    if($template!=='auth/login') {
        if(strpos($html,'data-session-warning')===false || strpos($html,'Dados ainda não enviados')===false) throw new RuntimeException('RF002: aviso ausente.');
        $checks++;
    }
    if($template==='dashboard/index') {
        if(strpos($html,'aria-current="page"')===false) throw new RuntimeException('Navegação ativa ausente.');
        $checks++;
    }
}
ob_end_clean();
echo "Views M1: $checks verificações aprovadas com fixtures isoladas.\n";
