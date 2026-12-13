# O QUE É: imagem do backend Laravel (API, Horizon e scheduler usam a mesma imagem).
# POR QUE EXISTE: o projeto exige PHP 8.4+ e extensões de sistema (pgsql, redis, imagick...)
#   que não dependem da máquina de quem desenvolve. Ver Spec 14 RN-01 e RN-02.
# QUEM USA: docker-compose.yml (serviços backend, horizon, scheduler) e o CI.
# CONCEITOS: imagem multi-uso; o comando de cada serviço é definido no compose.
# VEJA TAMBÉM: docs/specs/14-infraestrutura-e-qualidade.md

# [Decisão] PHP 8.5 e não 8.6: o 8.6.0 saiu há poucas semanas e extensões PECL
# (redis, imagick, pcov) costumam demorar a publicar versões compatíveis.
# O 8.5 cumpre o requisito "PHP 8.4+" do PROMPT com extensões maduras.
FROM php:8.5-cli-trixie

# [Decisão] install-php-extensions (mlocati) em vez de `pecl install` + `docker-php-ext-*` à mão:
# ele resolve as bibliotecas de sistema de cada extensão. Ferramenta só de build, não vai para o app.
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

# Extensões e por que cada uma existe:
#   pdo_pgsql/pgsql -> PostgreSQL           redis   -> fila, cache e sessão
#   intl            -> datas/números pt-BR  bcmath  -> usado pelo brick/money (dinheiro sem float)
#   pcntl           -> Horizon (sinais)     imagick -> normalização de imagens (F3)
#   exif            -> rotação EXIF (F3)    zip     -> Composer
#   pcov            -> cobertura de testes (Spec 14 RN-06)
RUN install-php-extensions pdo_pgsql pgsql redis intl bcmath pcntl imagick exif zip pcov \
    && apt-get update \
    # poppler-utils: pdftotext/pdftoppm (Spec 06); libheif1: leitura de HEIC (Spec 05).
    && apt-get install -y --no-install-recommends poppler-utils libheif1 git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# PCOV fica desligado por padrão (deixa os testes mais lentos); o `make coverage` liga com -d pcov.enabled=1.
RUN echo "pcov.enabled=0" > /usr/local/etc/php/conf.d/zz-pcov.ini \
    && echo "memory_limit=512M" > /usr/local/etc/php/conf.d/zz-memory.ini

# Usuário com o mesmo UID/GID de quem desenvolve, para que os arquivos criados no volume
# (vendor/, storage/) não fiquem com dono root na sua máquina.
ARG UID=1000
ARG GID=1000
RUN groupadd -g ${GID} app && useradd -m -u ${UID} -g ${GID} app
USER app

WORKDIR /var/www/backend
