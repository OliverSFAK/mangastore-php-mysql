-- MangaStore — consultas_verificacion.sql
-- Consultas rápidas para corroborar que mangastore quedó bien cargada.
-- Ejecutar:  mysql -u root --default-character-set=utf8mb4 --table < consultas_verificacion.sql

-- 1. Servidor y bases de datos existentes
SELECT VERSION() AS version_mariadb;
SHOW DATABASES;

USE mangastore;

-- 2. Tablas y vistas de mangastore
SHOW FULL TABLES;

-- 3. Totales generales (deben ser 148 / 475 / 92204)
SELECT (SELECT COUNT(*) FROM manga)  AS mangas,
       (SELECT COUNT(*) FROM tomo)   AS tomos,
       (SELECT COUNT(*) FROM pagina) AS paginas,
       (SELECT SUM(total_paginas) FROM tomo) AS suma_total_paginas_tomos;

-- 4. Integridad: huérfanos (todo debe dar 0)
SELECT
  (SELECT COUNT(*) FROM pagina p LEFT JOIN tomo t
      ON t.id_manga = p.id_manga AND t.numero_tomo = p.numero_tomo WHERE t.id_manga IS NULL) AS paginas_sin_tomo,
  (SELECT COUNT(*) FROM tomo t LEFT JOIN manga m ON m.id_manga = t.id_manga WHERE m.id_manga IS NULL) AS tomos_sin_manga,
  (SELECT COUNT(*) FROM manga_autor x LEFT JOIN autor a ON a.id_autor = x.id_autor WHERE a.id_autor IS NULL) AS relaciones_autor_rotas,
  (SELECT COUNT(*) FROM manga_genero x LEFT JOIN genero g ON g.id_genero = x.id_genero WHERE g.id_genero IS NULL) AS relaciones_genero_rotas;

-- 5. Mangas descartados no deben estar (Hajime no Ippo 7, Kaijuu 8-gou 127907)
SELECT COUNT(*) AS descartados_presentes FROM manga WHERE id_manga IN (7, 127907);

-- 6. Correcciones del almacén reflejadas (ver registro_correcciones.txt)
SELECT m.id_manga, m.titulo, m.volumenes, GROUP_CONCAT(t.total_paginas ORDER BY t.numero_tomo) AS paginas_por_tomo
  FROM manga m JOIN tomo t ON t.id_manga = m.id_manga
 WHERE m.id_manga IN (25, 664, 789, 1303, 11652, 83807, 113138, 162079, 186597)
 GROUP BY m.id_manga, m.titulo, m.volumenes ORDER BY m.id_manga;

-- 7. Acentos, ñ y símbolos guardados bien (utf8mb4). COLLATE utf8mb4_bin para que
--    'á' no coincida con 'a' (el cotejamiento normal ignora acentos).
SELECT id_manga, titulo FROM manga WHERE titulo REGEXP '[^ -~]';   -- títulos con caracteres no ASCII
SELECT COUNT(*) AS sinopsis_con_acento_o_enie FROM manga
 WHERE sinopsis COLLATE utf8mb4_bin REGEXP '[áéíóúñÁÉÍÓÚÑ]';
SELECT nombre FROM genero WHERE nombre COLLATE utf8mb4_bin REGEXP '[áéíóúñ]' ORDER BY nombre;

-- 8. Catálogo de ejemplo con autores y géneros (vista v_catalogo)
SELECT id_manga, titulo, precio_base_tokens AS precio, volumenes, total_paginas, autores, generos
  FROM v_catalogo ORDER BY total_paginas DESC LIMIT 5;

-- 9. Ruta real de las primeras páginas de un tomo (relativa a almacen_mangas)
SELECT CONCAT(t.ruta_carpeta, '/', p.archivo) AS ruta_pagina
  FROM pagina p JOIN tomo t ON t.id_manga = p.id_manga AND t.numero_tomo = p.numero_tomo
 WHERE p.id_manga = 2 AND p.numero_tomo = 1 ORDER BY p.numero_pagina LIMIT 3;

-- 10. Distribución de precios y de códigos de recarga
SELECT precio_base_tokens AS precio, COUNT(*) AS mangas FROM manga GROUP BY precio_base_tokens;
SELECT valor_tokens, COUNT(*) AS codigos, SUM(estado = 'Activo') AS activos FROM codigo_token GROUP BY valor_tokens;

-- 11. Usuarios: rol, saldo y que la contraseña sea un hash bcrypt de PHP
SELECT id_usuario, email, rol, saldo_tokens FROM v_cuentas;
SELECT email, LEFT(password, 7) AS inicio_hash, LENGTH(password) AS largo_hash FROM usuario;

-- 12. Rutinas, trigger y vistas
SELECT ROUTINE_TYPE AS tipo, ROUTINE_NAME AS nombre FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = 'mangastore'
UNION ALL SELECT 'TRIGGER', TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = 'mangastore'
UNION ALL SELECT 'VIEW', TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = 'mangastore';
