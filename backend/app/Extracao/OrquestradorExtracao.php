<?php

declare(strict_types=1);

namespace App\Extracao;

use App\Enums\FormatoDocumento;
use App\Models\Documento;

/**
 * O QUE É: a cascata de extração: tenta cada estratégia em ordem e para na primeira com sucesso.
 * POR QUE EXISTE: [Spec 06 RN-05 a RN-07] [ADR 4] vai do mais barato e confiável (XML) ao mais
 *   caro e menos confiável (modelo local, F4). As estratégias NÃO se combinam: o resultado da
 *   vencedora é usado inteiro.
 * QUEM USA: App\Actions\Documentos\ExtrairDadosDocumento (chamada pelo Job ExtrairDocumento).
 * CONCEITOS:
 *   - `supports` falso → pula. `supports` verdadeiro → roda `extract`. Sucesso = valor_total.
 *   - Nenhuma com sucesso → resultado parcial da ÚLTIMA que rodou + aviso EXTRACAO_INCOMPLETA; o
 *     documento vai para revisão (não é FALHA: o revisor preenche).
 *   - Nenhuma suporta: XML (não é NF-e) → ErroExtracao FORMATO_NAO_SUPORTADO (FALHA, RN-11);
 *     foto/PDF (ex.: sem modelo local) → resultado vazio + aviso EXTRACAO_INCOMPLETA (RN-07).
 *   - A lista de estratégias vem de config/finances.php ('extratores').
 */
final class OrquestradorExtracao
{
    /** @param  list<DocumentExtractor>  $extratores */
    public function __construct(
        private readonly array $extratores,
        private readonly CalculadoraConfianca $confianca,
    ) {}

    /**
     * @return array{resultado: ExtractionResult, estrategias: list<array{nome: string, ms: int, sucesso: bool, motivo?: string}>}
     */
    public function executar(Documento $documento): array
    {
        $estrategias = [];
        $ultimo = null;

        foreach ($this->extratores as $extrator) {
            if (! $extrator->supports($documento)) {
                continue;
            }

            $inicio = hrtime(true);
            $resultado = $extrator->extract($documento);
            $ms = intdiv(hrtime(true) - $inicio, 1_000_000);
            $ultimo = $resultado;

            if ($resultado->sucesso()) {
                $estrategias[] = ['nome' => $extrator->nome(), 'ms' => $ms, 'sucesso' => true];
                $this->confianca->aplicar($resultado);

                return ['resultado' => $resultado, 'estrategias' => $estrategias];
            }

            $estrategias[] = ['nome' => $extrator->nome(), 'ms' => $ms, 'sucesso' => false, 'motivo' => 'sem valor_total'];
        }

        if ($ultimo === null) {
            // [Spec 06 RN-11] XML que não é NF-e (ex.: NFS-e): não há o que revisar → FALHA.
            if ($documento->formato === FormatoDocumento::NfeXml) {
                throw new ErroExtracao('FORMATO_NAO_SUPORTADO', 'Este XML não é de uma NF-e.');
            }
            // Foto ou PDF sem estratégia que os leia (antes da F4, ou modelo desligado): formulário
            // vazio + aviso; o revisor preenche à mão (RN-07: FALHA é só erro técnico).
            $ultimo = new ExtractionResult;
        }

        $this->confianca->aplicar($ultimo);
        $ultimo->aviso('EXTRACAO_INCOMPLETA', 'Não foi possível ler o total; confira e preencha os campos.');

        return ['resultado' => $ultimo, 'estrategias' => $estrategias];
    }
}
