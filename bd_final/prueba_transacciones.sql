-- MangaStore — prueba_transacciones.sql
-- Recorre el flujo completo con cliente1 (id 2) y el admin (id 1).
-- Ejecutar con:  mysql -u root --force --default-character-set=utf8mb4 < prueba_transacciones.sql
-- Las líneas marcadas "ERROR ESPERADO" deben fallar con el mensaje indicado.
-- Al terminar, recargar schema.sql + rutinas.sql + seed.sql para dejar la BD limpia.
USE mangastore;

-- 1. Canje de un código de 10 tokens
SELECT codigo INTO @cod FROM codigo_token WHERE valor_tokens = 10 AND estado = 'Activo' LIMIT 1;
CALL sp_canjear_codigo(2, @cod, @valor);
SELECT @cod AS codigo, @valor AS tokens_sumados, saldo_tokens FROM usuario WHERE id_usuario = 2;

-- 2. ERROR ESPERADO: 'El código ya fue canjeado'
CALL sp_canjear_codigo(2, @cod, @valor);

-- 3. ERROR ESPERADO: 'El código no existe'
CALL sp_canjear_codigo(2, 'MS-NO-EXISTE', @valor);

-- 4. Carrito con dos obras baratas y compra
SELECT id_manga INTO @m1 FROM manga WHERE precio_base_tokens = 1 ORDER BY id_manga LIMIT 1;
SELECT id_manga INTO @m2 FROM manga WHERE precio_base_tokens = 2 ORDER BY id_manga LIMIT 1;
INSERT INTO carrito (id_usuario, id_manga) VALUES (2, @m1), (2, @m2);
CALL sp_comprar_carrito(2, @venta);
SELECT @venta AS id_venta;
SELECT * FROM venta WHERE id_venta = @venta;
SELECT * FROM detalle_venta WHERE id_venta = @venta;
SELECT * FROM biblioteca_usuario WHERE id_usuario = 2;
SELECT saldo_tokens AS saldo_despues_de_comprar FROM usuario WHERE id_usuario = 2;   -- 10 - 3 = 7
SELECT COUNT(*) AS carrito_vacio FROM carrito WHERE id_usuario = 2;                   -- 0

-- 5. ERROR ESPERADO: 'El usuario ya posee esta obra'
INSERT INTO carrito (id_usuario, id_manga) VALUES (2, @m1);

-- 6. ERROR ESPERADO: 'El carrito está vacío'
CALL sp_comprar_carrito(2, @venta2);

-- 7. ERROR ESPERADO: 'Saldo insuficiente' (cliente2 tiene 0 tokens)
INSERT INTO carrito (id_usuario, id_manga) VALUES (3, @m1);
CALL sp_comprar_carrito(3, @venta3);
SELECT saldo_tokens AS saldo_cliente2_sin_cambio FROM usuario WHERE id_usuario = 3;   -- 0

-- 8. Descarga: 1 = puede (la compró), 0 = no puede
SELECT fn_puede_descargar(2, @m1) AS cliente1_obra_comprada, fn_puede_descargar(3, @m1) AS cliente2_misma_obra;

-- 9. Ajuste de saldo por el administrador (+5) y ERROR ESPERADO si lo intenta un cliente
CALL sp_ajustar_saldo(1, 3, 5, 'Bonificación de prueba');
SELECT * FROM ajuste_saldo;
CALL sp_ajustar_saldo(2, 3, 5, 'Un cliente no puede hacer esto');

-- 10. ERROR ESPERADO: 'El saldo no puede quedar negativo'
CALL sp_ajustar_saldo(1, 3, -100, 'Resta excesiva');

-- 11. Obra desactivada: ERROR ESPERADO 'La obra está desactivada y no se vende', pero sigue en la biblioteca
UPDATE manga SET activo = 0 WHERE id_manga = @m2;
INSERT INTO carrito (id_usuario, id_manga) VALUES (3, @m2);
SELECT fn_puede_descargar(2, @m2) AS sigue_descargable;

-- 12. Restricciones de dominio: ERROR ESPERADO en cada una (CHECK)
UPDATE usuario SET saldo_tokens = -1 WHERE id_usuario = 3;
UPDATE manga SET puntaje = 11 WHERE id_manga = @m1;
INSERT INTO codigo_token (codigo, valor_tokens) VALUES ('MS-VALOR-RARO', 3);
UPDATE codigo_token SET estado = 'Canjeado' WHERE estado = 'Activo' LIMIT 1;

SELECT * FROM v_cuentas;
