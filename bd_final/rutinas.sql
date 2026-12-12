-- =====================================================================
-- MangaStore — rutinas.sql: reglas de negocio dentro de la BD
-- Triggers, procedimientos (canje, compra, ajuste de saldo), función de
-- descarga y vistas para el administrador. Ejecutar después de schema.sql.
-- =====================================================================
USE mangastore;

DROP TRIGGER   IF EXISTS trg_carrito_antes_insertar;
DROP PROCEDURE IF EXISTS sp_canjear_codigo;
DROP PROCEDURE IF EXISTS sp_comprar_carrito;
DROP PROCEDURE IF EXISTS sp_ajustar_saldo;
DROP FUNCTION  IF EXISTS fn_puede_descargar;

DELIMITER $$

-- RF-06 / RF-09: no se agrega al carrito una obra que ya se posee o que está desactivada
CREATE TRIGGER trg_carrito_antes_insertar
BEFORE INSERT ON carrito FOR EACH ROW
BEGIN
    IF EXISTS (SELECT 1 FROM biblioteca_usuario
               WHERE id_usuario = NEW.id_usuario AND id_manga = NEW.id_manga) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El usuario ya posee esta obra';
    END IF;
    IF (SELECT activo FROM manga WHERE id_manga = NEW.id_manga) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La obra está desactivada y no se vende';
    END IF;
END$$

-- RF-05: canje de código de recarga (una sola vez, en transacción)
CREATE PROCEDURE sp_canjear_codigo(IN p_id_usuario INT, IN p_codigo VARCHAR(50), OUT p_valor INT)
BEGIN
    DECLARE v_id INT DEFAULT NULL;
    DECLARE v_estado VARCHAR(10);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;

    START TRANSACTION;
    SELECT id_codigo, estado, valor_tokens INTO v_id, v_estado, p_valor
      FROM codigo_token WHERE codigo = p_codigo FOR UPDATE;
    IF v_id IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El código no existe';
    END IF;
    IF v_estado <> 'Activo' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El código ya fue canjeado';
    END IF;
    UPDATE codigo_token
       SET estado = 'Canjeado', id_usuario_canjea = p_id_usuario, fecha_canje = NOW()
     WHERE id_codigo = v_id;
    UPDATE usuario SET saldo_tokens = saldo_tokens + p_valor WHERE id_usuario = p_id_usuario;
    IF ROW_COUNT() = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El usuario no existe';
    END IF;
    COMMIT;
END$$

-- RF-07 / RF-08: compra del carrito completo con saldo (todo o nada)
CREATE PROCEDURE sp_comprar_carrito(IN p_id_usuario INT, OUT p_id_venta INT)
BEGIN
    DECLARE v_saldo INT;
    DECLARE v_total INT;
    DECLARE v_items INT;
    DECLARE v_inactivos INT;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;

    START TRANSACTION;
    SELECT saldo_tokens INTO v_saldo FROM usuario WHERE id_usuario = p_id_usuario FOR UPDATE;
    SELECT COUNT(*), COALESCE(SUM(m.precio_base_tokens), 0), COALESCE(SUM(m.activo = 0), 0)
      INTO v_items, v_total, v_inactivos
      FROM carrito c JOIN manga m ON m.id_manga = c.id_manga
     WHERE c.id_usuario = p_id_usuario;
    IF v_items = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El carrito está vacío';
    END IF;
    IF v_inactivos > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El carrito tiene obras desactivadas';
    END IF;
    IF v_saldo < v_total THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Saldo insuficiente';
    END IF;

    INSERT INTO venta (id_usuario, total_tokens) VALUES (p_id_usuario, v_total);
    SET p_id_venta = LAST_INSERT_ID();

    INSERT INTO detalle_venta (id_venta, id_manga, precio_tokens)
    SELECT p_id_venta, m.id_manga, m.precio_base_tokens
      FROM carrito c JOIN manga m ON m.id_manga = c.id_manga
     WHERE c.id_usuario = p_id_usuario;

    INSERT INTO biblioteca_usuario (id_usuario, id_manga, id_venta)
    SELECT p_id_usuario, c.id_manga, p_id_venta
      FROM carrito c WHERE c.id_usuario = p_id_usuario;

    UPDATE usuario SET saldo_tokens = saldo_tokens - v_total WHERE id_usuario = p_id_usuario;
    DELETE FROM carrito WHERE id_usuario = p_id_usuario;
    COMMIT;
END$$

-- Meta del profesor: el administrador modifica los tokens de un usuario (con historial)
CREATE PROCEDURE sp_ajustar_saldo(IN p_id_admin INT, IN p_id_usuario INT,
                                  IN p_cantidad INT, IN p_motivo VARCHAR(255))
BEGIN
    DECLARE v_rol VARCHAR(30);
    DECLARE v_saldo INT;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;

    START TRANSACTION;
    SELECT r.nombre_rol INTO v_rol
      FROM usuario u JOIN rol r ON r.id_rol = u.id_rol WHERE u.id_usuario = p_id_admin;
    IF v_rol IS NULL OR v_rol <> 'Administrador' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Solo un administrador puede ajustar saldos';
    END IF;
    SELECT saldo_tokens INTO v_saldo FROM usuario WHERE id_usuario = p_id_usuario FOR UPDATE;
    IF v_saldo IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El usuario no existe';
    END IF;
    IF v_saldo + p_cantidad < 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El saldo no puede quedar negativo';
    END IF;
    UPDATE usuario SET saldo_tokens = saldo_tokens + p_cantidad WHERE id_usuario = p_id_usuario;
    INSERT INTO ajuste_saldo (id_usuario, id_admin, cantidad, motivo)
    VALUES (p_id_usuario, p_id_admin, p_cantidad, p_motivo);
    COMMIT;
END$$

-- RF-10: solo se descarga lo que está en la biblioteca
CREATE FUNCTION fn_puede_descargar(p_id_usuario INT, p_id_manga INT) RETURNS BOOLEAN
READS SQL DATA
BEGIN
    RETURN EXISTS (SELECT 1 FROM biblioteca_usuario
                   WHERE id_usuario = p_id_usuario AND id_manga = p_id_manga);
END$$

DELIMITER ;

-- ============================ VISTAS =================================

-- Catálogo para el escaparate y para el administrador
CREATE OR REPLACE VIEW v_catalogo AS
SELECT m.id_manga, m.titulo, m.tipo, m.estado, m.puntaje, m.precio_base_tokens,
       m.volumenes, m.activo, m.url_imagen,
       (SELECT GROUP_CONCAT(a.nombre ORDER BY a.nombre SEPARATOR ', ')
          FROM manga_autor ma JOIN autor a ON a.id_autor = ma.id_autor
         WHERE ma.id_manga = m.id_manga) AS autores,
       (SELECT GROUP_CONCAT(g.nombre ORDER BY g.nombre SEPARATOR ', ')
          FROM manga_genero mg JOIN genero g ON g.id_genero = mg.id_genero
         WHERE mg.id_manga = m.id_manga) AS generos,
       (SELECT COALESCE(SUM(t.total_paginas), 0) FROM tomo t
         WHERE t.id_manga = m.id_manga) AS total_paginas
  FROM manga m;

-- RF-12: información de cada cuenta para el administrador
CREATE OR REPLACE VIEW v_cuentas AS
SELECT u.id_usuario, u.nombre, u.email, r.nombre_rol AS rol, u.saldo_tokens, u.fecha_registro,
       (SELECT COUNT(*) FROM venta v WHERE v.id_usuario = u.id_usuario) AS compras,
       (SELECT COALESCE(SUM(v.total_tokens), 0) FROM venta v WHERE v.id_usuario = u.id_usuario) AS tokens_gastados,
       (SELECT COUNT(*) FROM codigo_token c WHERE c.id_usuario_canjea = u.id_usuario) AS codigos_canjeados,
       (SELECT COUNT(*) FROM biblioteca_usuario b WHERE b.id_usuario = u.id_usuario) AS obras_en_biblioteca
  FROM usuario u JOIN rol r ON r.id_rol = u.id_rol;
