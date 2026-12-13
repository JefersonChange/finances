/**
 * O QUE É: validação e máscara de CPF no front (mesma regra do backend).
 * POR QUE EXISTE: dar resposta imediata no formulário de funcionário. Quem decide de verdade é o
 *   FormRequest do Laravel (regra CpfValido); esta função só evita uma ida ao servidor à toa.
 * QUEM USA: schemas/funcionario.ts, FuncionarioFormView (máscara ao digitar).
 * VEJA TAMBÉM: backend/app/Support/Cpf.php.
 */

export function somenteDigitos(texto: string): string {
  return texto.replace(/\D/g, '')
}

/** Confere os dois dígitos verificadores. Rejeita sequências repetidas (111.111.111-11). */
export function validarCpf(texto: string): boolean {
  const cpf = somenteDigitos(texto)
  if (cpf.length !== 11 || /^(\d)\1{10}$/.test(cpf)) {
    return false
  }
  const digitos = cpf.split('').map(Number)
  for (const posicao of [9, 10]) {
    let soma = 0
    for (let i = 0; i < posicao; i++) {
      soma += (digitos[i] ?? 0) * (posicao + 1 - i)
    }
    const resto = (soma * 10) % 11
    if ((resto === 10 ? 0 : resto) !== digitos[posicao]) {
      return false
    }
  }
  return true
}

/** Máscara progressiva ao digitar: "12345678909" → "123.456.789-09". */
export function mascararCpfAoDigitar(texto: string): string {
  const d = somenteDigitos(texto).slice(0, 11)
  return d
    .replace(/^(\d{3})(\d)/, '$1.$2')
    .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
    .replace(/\.(\d{3})(\d{1,2})$/, '.$1-$2')
}
