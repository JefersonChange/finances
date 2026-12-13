<?php

declare(strict_types=1);

namespace App\Logging;

use App\Privacidade\PiiMasker;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Throwable;

/**
 * O QUE É: um "processor" do Monolog que passa a mensagem e o contexto de cada log pelo PiiMasker.
 * POR QUE EXISTE: [Spec 11 RN-06(b)] nenhum CPF/CNPJ válido chega a um arquivo de log, nem por
 *   engano (ex.: a mensagem de uma exceção que repete o texto de um documento).
 * QUEM USA: AplicarMascaraPii, ligado a todos os canais em config/logging.php (`tap`).
 * CONCEITOS:
 *   - [Laravel] Monolog processor: função chamada para cada registro ANTES de ele ser gravado.
 *   - O contexto pode ter arrays e objetos (ex.: a exceção em `exception`). Arrays são percorridos;
 *     uma exceção vira o texto completo dela (classe, mensagem, arquivo, linha e stack trace, como o
 *     PHP imprime) já mascarado: o log continua útil para depurar. Outros objetos ficam como estão.
 *   - [Spec 11, seção 9] Se o masker falhar, a mensagem vira "[falha ao mascarar]" e o contexto é
 *     descartado: perder um log é melhor que vazar um CPF.
 * VEJA TAMBÉM: app/Privacidade/SensitiveDataMasker.php, tests/Feature/Privacidade/LogMascaradoTest.php.
 */
final readonly class MascararPiiProcessor implements ProcessorInterface
{
    public function __construct(private PiiMasker $masker) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        try {
            return $record->with(
                message: $this->masker->mask($record->message),
                context: $this->mascararArray($record->context),
                extra: $this->mascararArray($record->extra),
            );
        } catch (Throwable) {
            return $record->with(message: '[falha ao mascarar]', context: [], extra: []);
        }
    }

    /**
     * @param  array<array-key, mixed>  $dados
     * @return array<array-key, mixed>
     */
    private function mascararArray(array $dados): array
    {
        foreach ($dados as $chave => $valor) {
            $dados[$chave] = match (true) {
                is_string($valor) => $this->masker->mask($valor),
                is_array($valor) => $this->mascararArray($valor),
                $valor instanceof Throwable => $this->masker->mask((string) $valor),
                default => $valor,
            };
        }

        return $dados;
    }
}
