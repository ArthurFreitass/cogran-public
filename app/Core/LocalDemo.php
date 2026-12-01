<?php
declare(strict_types=1);
namespace Cogran\Core;

/** Inicialização explícita pelo router CLI local; nunca ativada por cookie/query/header. */
final class LocalDemo
{
    private static ?array $configuration=null;
    public static function enabled(): bool {return defined('COGRAN_LOCAL_DEMO')&&COGRAN_LOCAL_DEMO===true;}
    public static function config(): array
    {
        if(!self::enabled()||!in_array(PHP_SAPI,['cli','cli-server'],true))throw new \RuntimeException('Ambiente demonstrativo não habilitado.');
        if(self::$configuration!==null)return self::$configuration;
        $file=dirname(__DIR__,2).'/config/demo.local.php';
        if(!is_file($file))throw new \RuntimeException('Configuração local da demo ausente.');
        $c=require $file;
        if(!is_array($c)||($c['database']['name']??'')!=='cogran_demo'||($c['database']['host']??'')!=='127.0.0.1'||!is_string($c['database']['username']??null)||!is_string($c['database']['password']??null)||!is_int($c['database']['port']??null)||$c['database']['port']<1||$c['database']['port']>65535)throw new \RuntimeException('Configuração independente inválida; nenhum fallback permitido.');
        $directory=realpath($c['private_directory']??'');$public=realpath(dirname(__DIR__,2).'/public');
        if(!$directory||!$public||str_starts_with(strtolower($directory.DIRECTORY_SEPARATOR),strtolower($public.DIRECTORY_SEPARATOR))||is_link($c['private_directory']))throw new \RuntimeException('Diretório privado demonstrativo inválido.');
        return self::$configuration=$c;
    }
    public static function privateDirectory(string $part): string
    {
        if(!in_array($part,['sessions','imports','logs'],true))throw new \RuntimeException('Diretório desconhecido.');
        $path=self::config()['private_directory'].DIRECTORY_SEPARATOR.$part;
        if(!is_dir($path)&&!mkdir($path,0700,true))throw new \RuntimeException('Diretório privado indisponível.');return $path;
    }
    public static function connect(): \PDO {return new LocalDemoPDO(self::config()['database']);}
}
