-- O QUE É: script que o Postgres roda uma única vez, quando o volume de dados é criado.
-- POR QUE EXISTE: os testes usam um banco separado (`finances_testing`) para nunca apagar
--   os dados de desenvolvimento. O RefreshDatabase do Laravel recria as tabelas a cada execução.
-- VEJA TAMBÉM: backend/phpunit.xml (DB_DATABASE=finances_testing).
CREATE DATABASE finances_testing OWNER finances;
