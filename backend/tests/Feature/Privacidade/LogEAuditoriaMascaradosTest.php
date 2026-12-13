<?php

declare(strict_types=1);

/*
 * O QUE É: prova que logs e auditoria nunca gravam CPF/CNPJ válido.
 * PROVA: [Spec 11] RN-06(b) (logs, via processor em todos os canais), RN-06(d) (properties da
 *   auditoria), seção 9 (masker falhou → "[falha ao mascarar]"). Invariante I9.
 * NOTA: documentos FICTÍCIOS (tests/Support/DocumentosFicticios).
 */

use App\Actions\Auditoria\RegistrarAuditoria;
use App\Logging\MascararPiiProcessor;
use App\Models\Auditoria;
use App\Privacidade\PiiMasker;
use App\Support\Cpf;
use App\Support\ValidacoesFiscais;
use Illuminate\Support\Facades\Log;
use Tests\Support\DocumentosFicticios;

/** Aponta o canal `single` para um arquivo temporário e devolve o caminho. */
function logTemporario(): string
{
    $arquivo = tempnam(sys_get_temp_dir(), 'log-mascarado-');
    config(['logging.channels.single.path' => $arquivo]);
    Log::forgetChannel('single');

    return $arquivo;
}

it('não grava os dígitos de um CPF válido no arquivo de log (RN-06b)', function (): void {
    $arquivo = logTemporario();
    $cpf = Cpf::gerarFicticio();
    $cnpj = ValidacoesFiscais::gerarCnpjFicticio();

    Log::channel('single')->warning('Documento do CPF '.Cpf::formatar($cpf), ['cnpj' => $cnpj, 'aninhado' => ['texto' => "cpf {$cpf}"]]);

    $conteudo = (string) file_get_contents($arquivo);
    expect($conteudo)
        ->toContain('Documento do CPF [CPF]')
        ->toContain('[CNPJ]')
        ->not->toContain($cpf)
        ->not->toContain(Cpf::formatar($cpf))
        ->not->toContain($cnpj);
});

it('mascara a mensagem de uma exceção no contexto do log', function (): void {
    $arquivo = logTemporario();
    $cpf = Cpf::gerarFicticio();

    Log::channel('single')->error('falhou', ['exception' => new RuntimeException("texto com {$cpf}")]);

    // O stack trace continua no log (útil para depurar), só que mascarado.
    expect((string) file_get_contents($arquivo))
        ->toContain('RuntimeException: texto com [CPF]')
        ->toContain('Stack trace:')
        ->not->toContain($cpf);
});

it('troca a mensagem por "[falha ao mascarar]" se o masker falhar (seção 9)', function (): void {
    app()->instance(PiiMasker::class, new class implements PiiMasker
    {
        public function mask(string $text): string
        {
            throw new RuntimeException('falhou');
        }
    });
    app()->forgetInstance(MascararPiiProcessor::class);
    $arquivo = logTemporario();
    $cpf = Cpf::gerarFicticio();

    Log::channel('single')->info("CPF {$cpf}", ['outro' => $cpf]);

    expect((string) file_get_contents($arquivo))->toContain('[falha ao mascarar]')->not->toContain($cpf);
});

it('grava texto mascarado nas properties da auditoria (RN-06d)', function (): void {
    $cpf = DocumentosFicticios::cpfFormatado();
    $cnpj = DocumentosFicticios::cnpjAlfanumerico();

    app(RegistrarAuditoria::class)->executar('teste.mascara', null, null, [
        'depois' => ['descricao' => "Reembolso para CPF {$cpf}", 'observacao' => "CNPJ {$cnpj}", 'valor' => '10.00'],
    ]);

    $registro = Auditoria::query()->where('event', 'teste.mascara')->sole();
    $json = (string) json_encode($registro->properties);

    expect($registro->properties['depois']['descricao'] ?? null)->toBe('Reembolso para CPF [CPF]')
        ->and($registro->properties['depois']['observacao'] ?? null)->toBe('CNPJ [CNPJ]')
        ->and($registro->properties['depois']['valor'] ?? null)->toBe('10.00')
        ->and($json)->not->toContain($cnpj);
});
