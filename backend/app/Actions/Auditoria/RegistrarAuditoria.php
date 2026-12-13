<?php

declare(strict_types=1);

namespace App\Actions\Auditoria;

use App\Models\User;
use App\Privacidade\PiiMasker;
use Illuminate\Database\Eloquent\Model;

/**
 * O QUE É: grava um registro na trilha de auditoria.
 * POR QUE EXISTE: [Spec 01 RN-09] toda ação importante fica registrada: quem (causer), o quê
 *   (acao no formato `recurso.acao`), em qual registro (alvo), antes/depois e quando.
 * QUEM USA: as outras Actions, sempre DENTRO da mesma transação da operação. Se a operação
 *   falhar e for desfeita, o registro de auditoria também é desfeito (nada de "auditoria fantasma").
 * CONCEITOS:
 *   - Chaves sensíveis (cpf, senha...) são removidas aqui, em qualquer nível do array, mesmo que
 *     alguém as passe por engano ([Spec 02 RN-08]).
 *   - [Spec 11 RN-06(d)] Todo texto que entra em `properties` passa pelo PiiMasker: um CPF ou
 *     CNPJ válido digitado numa descrição ou observação fica gravado como "[CPF]"/"[CNPJ]".
 * VEJA TAMBÉM: app/Models/Auditoria.php, config/activitylog.php.
 */
final class RegistrarAuditoria
{
    public function __construct(private readonly PiiMasker $masker) {}

    /** Nunca entram na auditoria, em nenhum nível. */
    private const CHAVES_PROIBIDAS = ['cpf', 'cpf_hash', 'password', 'senha', 'remember_token'];

    /**
     * @param  array<string, mixed>  $propriedades  ex.: ['antes' => [...], 'depois' => [...]]
     */
    public function executar(string $acao, ?Model $alvo, ?User $ator, array $propriedades = []): void
    {
        /** @var array<string, mixed> $limpas as chaves de topo continuam strings depois da limpeza */
        $limpas = $this->limpar($propriedades);

        $registro = activity()
            ->event($acao)
            ->withProperties($limpas);

        if ($alvo !== null) {
            $registro->performedOn($alvo);
        }

        // Ação sem ator = feita pelo sistema (ex.: recorrência na F5) ou tentativa anônima (login falho).
        $ator !== null ? $registro->causedBy($ator) : $registro->causedByAnonymous();

        $registro->log($acao);
    }

    /**
     * @param  array<array-key, mixed>  $dados
     * @return array<array-key, mixed>
     */
    private function limpar(array $dados): array
    {
        $limpo = [];

        foreach ($dados as $chave => $valor) {
            if (is_string($chave) && in_array(strtolower($chave), self::CHAVES_PROIBIDAS, true)) {
                continue;
            }

            $limpo[$chave] = match (true) {
                is_array($valor) => $this->limpar($valor),
                is_string($valor) => $this->masker->mask($valor),
                default => $valor,
            };
        }

        return $limpo;
    }
}
