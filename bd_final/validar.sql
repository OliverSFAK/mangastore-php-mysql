-- MangaStore — validar.sql: comprobaciones de integridad después de cargar todo.
-- Cada consulta de "problemas" debe regresar 0.
USE mangastore;

SELECT 'rol' tabla, COUNT(*) filas FROM rol UNION ALL
SELECT 'usuario', COUNT(*) FROM usuario UNION ALL
SELECT 'genero', COUNT(*) FROM genero UNION ALL
SELECT 'autor', COUNT(*) FROM autor UNION ALL
SELECT 'manga', COUNT(*) FROM manga UNION ALL
SELECT 'manga_autor', COUNT(*) FROM manga_autor UNION ALL
SELECT 'manga_genero', COUNT(*) FROM manga_genero UNION ALL
SELECT 'tomo', COUNT(*) FROM tomo UNION ALL
SELECT 'pagina', COUNT(*) FROM pagina UNION ALL
SELECT 'codigo_token', COUNT(*) FROM codigo_token UNION ALL
SELECT 'ajuste_saldo', COUNT(*) FROM ajuste_saldo UNION ALL
SELECT 'carrito', COUNT(*) FROM carrito UNION ALL
SELECT 'venta', COUNT(*) FROM venta UNION ALL
SELECT 'detalle_venta', COUNT(*) FROM detalle_venta UNION ALL
SELECT 'biblioteca_usuario', COUNT(*) FROM biblioteca_usuario;

SELECT 'mangas sin tomos' problema, COUNT(*) n FROM manga m
 WHERE NOT EXISTS (SELECT 1 FROM tomo t WHERE t.id_manga = m.id_manga)
UNION ALL
SELECT 'mangas sin autor', COUNT(*) FROM manga m
 WHERE NOT EXISTS (SELECT 1 FROM manga_autor x WHERE x.id_manga = m.id_manga)
UNION ALL
SELECT 'volumenes distinto a tomos reales', COUNT(*) FROM manga m
 WHERE m.volumenes <> (SELECT COUNT(*) FROM tomo t WHERE t.id_manga = m.id_manga)
UNION ALL
SELECT 'tomos con total_paginas distinto a sus paginas', COUNT(*) FROM tomo t
 WHERE t.total_paginas <> (SELECT COUNT(*) FROM pagina p
                            WHERE p.id_manga = t.id_manga AND p.numero_tomo = t.numero_tomo)
UNION ALL
SELECT 'autores sin obras', COUNT(*) FROM autor a
 WHERE NOT EXISTS (SELECT 1 FROM manga_autor x WHERE x.id_autor = a.id_autor)
UNION ALL
SELECT 'precios fuera de 1/2/5', COUNT(*) FROM manga WHERE precio_base_tokens NOT IN (1, 2, 5)
UNION ALL
SELECT 'codigos no activos al inicio', COUNT(*) FROM codigo_token WHERE estado <> 'Activo';

-- Informativo (en los datos de origen Beat & Motion, id 156308, no trae género)
SELECT 'mangas sin genero (informativo)' info, COUNT(*) n FROM manga m
 WHERE NOT EXISTS (SELECT 1 FROM manga_genero x WHERE x.id_manga = m.id_manga);

-- Objetos creados por rutinas.sql
SELECT ROUTINE_TYPE, ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = 'mangastore';
SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = 'mangastore';
SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = 'mangastore';

-- Muestra del catálogo y de las cuentas
SELECT id_manga, titulo, precio_base_tokens, volumenes, total_paginas, autores, generos
  FROM v_catalogo ORDER BY id_manga LIMIT 10;
SELECT * FROM v_cuentas;
