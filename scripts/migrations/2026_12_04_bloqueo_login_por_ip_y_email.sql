-- =====================================================================
--  Bloqueo de login por IP + email (issue #5)
--
--  Antes el contador de intentos fallidos estaba en usuarios, así que
--  cualquiera podía fallar 5 veces con un email ajeno y dejar a esa
--  persona sin entrar, y el aviso de bloqueo confirmaba que la cuenta
--  existía. Ahora los intentos se cuentan por par IP + email en una tabla
--  aparte, también para emails que no están registrados.
--
--  Solo hace falta en una base cargada antes de este cambio: un
--  scripts/schema.sql nuevo ya trae la tabla y no tiene las columnas viejas.
--  Los bloqueos que estuvieran vigentes se pierden, que es lo esperable.
-- =====================================================================

USE aeroeb;

CREATE TABLE intentos_login (
    ipIntento         VARCHAR(45)       NOT NULL,
    emailIntento      VARCHAR(100)      NOT NULL,
    cantidadIntentos  TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    bloqueadoHasta    DATETIME              NULL,
    ultimoIntento     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (ipIntento, emailIntento),
    KEY idx_intentos_login_email (emailIntento),
    KEY idx_intentos_login_ultimo (ultimoIntento)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

ALTER TABLE usuarios
    DROP COLUMN intentosFallidos,
    DROP COLUMN bloqueadoHasta;
