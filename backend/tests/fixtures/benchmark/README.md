# Benchmark sintético da extração

Documentos **fictícios**, com CNPJ e chave de acesso gerados com DV válido, para medir a cascata:

```bash
docker compose exec backend php artisan extracao:benchmark tests/fixtures/benchmark
```

- `gabarito.json`: o valor certo de cada arquivo (`valor_total`, `emitente_cnpj`, `data_emissao`).
- Os cupons PNG foram gerados com Imagick (texto digitado numa imagem branca). São fáceis demais para representar fotos reais, e servem para conferir o caminho completo, não a qualidade do modelo.
- Para medir com documentos reais, use uma pasta **fora do repositório** com o mesmo formato (ex.: `~/benchmark-real/`, Spec 07 RN-14). Ela nunca é commitada.
