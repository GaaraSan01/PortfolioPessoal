-- PARA CRIAÇÃO DO BANCO DE DADOS EM SQLITE3
-- A aplicação também cria esta tabela automaticamente ao conectar.

CREATE TABLE IF NOT EXISTS project_galleries (
    project_id      INT NOT NULL PRIMARY KEY,
    mode            VARCHAR(10) NOT NULL DEFAULT 'grid',
    images          TEXT
);
