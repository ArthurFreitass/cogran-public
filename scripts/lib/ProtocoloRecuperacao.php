<?php
declare(strict_types=1);
final class ProtocoloRecuperacao
{
    public static function executar(callable $read,callable $write,callable $connect): int
    {
        $stage='BANCO';
        try {
            $service=$connect();
            $write(['etapa'=>'contas','contas'=>$service->contas()]);
            $stage='SELECAO'; $selection=self::pacote($read); $id=$selection['id']??null;
            if (!is_string($id) || !ctype_digit($id) || (int)$id<1 || (string)(int)$id!==$id) throw new DomainException('SELECAO');
            $row=$service->selecionar((int)$id);
            $write(['etapa'=>'selecionado','id'=>(int)$id,'login'=>$row['login']]);
            $stage='ENTRADA'; $input=self::pacote($read);
            foreach (['senha','confirmacao','aprovacao'] as $key) if (!is_string($input[$key]??null)) throw new DomainException('ENTRADA');
            if ($input['senha']==='' || $input['confirmacao']==='') throw new DomainException('VAZIA');
            if (!hash_equals($input['senha'],$input['confirmacao'])) throw new DomainException('DIVERGENTE');
            if ($input['aprovacao']!=='REDEFINIR '.$id) throw new DomainException('CANCELADO');
            $stage='TRANSACAO';
            $service->executar((int)$id,$row['login'],$input['senha'],$input['confirmacao'],$input['aprovacao']);
            unset($input);
            $write(['etapa'=>'sucesso','mensagem'=>'Recuperação concluída. Entre com a provisória e faça a troca obrigatória. Sessões anteriores revogadas.']);
            return 0;
        } catch (Throwable $e) {
            $known=[
                'SELECAO'=>['SELECAO','Seleção inválida ou administrador indisponível.'],
                'ENTRADA'=>['ENTRADA','Resposta inválida ou comunicação encerrada antes da gravação.'],
                'VAZIA'=>['VAZIA','Senha vazia; operação cancelada.'],
                'DIVERGENTE'=>['DIVERGENTE','Confirmação da senha divergente; operação cancelada.'],
                'CANCELADO'=>['CANCELADO','Operação cancelada antes da gravação.'],
                'Senha fora da política vigente.'=>['POLITICA','Senha incompatível com a política vigente.'],
                'Senha reutilizada: escolha outra senha.'=>['REUTILIZADA','Senha reutilizada: escolha outra senha.'],
                'Conta selecionada indisponível ou alterada.'=>['SELECAO','Conta selecionada indisponível ou alterada.'],
                'Selecione um Administrador existente com conta e cargo ativos.'=>['SELECAO','Seleção inválida ou administrador indisponível.'],
            ];
            $code=$stage;
            if ($e instanceof DomainException && isset($known[$e->getMessage()])) [$code,$message]=$known[$e->getMessage()];
            elseif ($stage==='TRANSACAO') $message='Falha transacional. Confira a auditoria antes de repetir: falha de conexão no commit pode ter resultado ambíguo.';
            elseif ($stage==='BANCO') $message='Não foi possível consultar o banco. Verifique a configuração local e o serviço MariaDB.';
            else $message='Comunicação interrompida ou seleção inválida; recuperação não executada.';
            $write(['etapa'=>'erro','codigo'=>$code,'mensagem'=>$message]); return 1;
        }
    }
    private static function pacote(callable $read): array
    {
        $line=$read();
        if (!is_string($line) || strlen($line)>16384) throw new DomainException('ENTRADA');
        $data=json_decode($line,true);
        if (!is_array($data)) throw new DomainException('ENTRADA');
        return $data;
    }
}
