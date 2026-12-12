-- =====================================================================
-- MangaStore — schema.sql (MariaDB 10.4+ / MySQL 8.0.16+, XAMPP)
-- Oliver Antonio Pineda Robles · 2337469E · Lab. Bases de Datos
-- 15 tablas: acceso, catálogo, contenido, billetera y compras.
-- Autores y géneros N:M (manga_autor, manga_genero).
-- =====================================================================

DROP DATABASE IF EXISTS mangastore;
CREATE DATABASE mangastore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mangastore;

-- ============================ ACCESO =================================

CREATE TABLE rol (
    id_rol      INT          AUTO_INCREMENT PRIMARY KEY,
    nombre_rol  VARCHAR(30)  NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE usuario (
    id_usuario      INT           AUTO_INCREMENT PRIMARY KEY,
    id_rol          INT           NOT NULL,
    nombre          VARCHAR(100)  NOT NULL,
    email           VARCHAR(150)  NOT NULL UNIQUE,
    password        VARCHAR(255)  NOT NULL,              -- hash (password_hash de PHP)
    saldo_tokens    INT           NOT NULL DEFAULT 0,
    fecha_registro  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_usuario_saldo CHECK (saldo_tokens >= 0),
    CONSTRAINT fk_usuario_rol FOREIGN KEY (id_rol) REFERENCES rol (id_rol)
) ENGINE=InnoDB;

-- ============================ CATÁLOGO ===============================

CREATE TABLE genero (
    id_genero  INT           AUTO_INCREMENT PRIMARY KEY,
    nombre     VARCHAR(100)  NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE autor (
    id_autor  INT           AUTO_INCREMENT PRIMARY KEY,
    nombre    VARCHAR(150)  NOT NULL
) ENGINE=InnoDB;

CREATE TABLE manga (
    id_manga            INT           AUTO_INCREMENT PRIMARY KEY,
    titulo              VARCHAR(255)  NOT NULL,
    tipo                VARCHAR(50)   NULL,                 -- Manga, Manhwa, Novela Ligera, One-shot...
    capitulos           INT           NOT NULL DEFAULT 0,
    volumenes           INT           NOT NULL DEFAULT 0,   -- tomos disponibles en el almacén
    estado              VARCHAR(50)   NULL,                 -- Finalizado, En publicación, Cancelado
    puntaje             DECIMAL(4,2)  NOT NULL DEFAULT 0.00,
    url_imagen          VARCHAR(255)  NULL,                 -- portada
    sinopsis            TEXT          NULL,
    precio_base_tokens  INT           NOT NULL,             -- 1, 2 o 5 (asignado al azar en la carga)
    pdf_url             VARCHAR(255)  NULL,                 -- opcional: PDF de la obra completa
    activo              BOOLEAN       NOT NULL DEFAULT 1,   -- 0 = no se vende, pero sigue en bibliotecas
    CONSTRAINT chk_manga_capitulos CHECK (capitulos >= 0),
    CONSTRAINT chk_manga_volumenes CHECK (volumenes >= 0),
    CONSTRAINT chk_manga_puntaje   CHECK (puntaje BETWEEN 0 AND 10),
    CONSTRAINT chk_manga_precio    CHECK (precio_base_tokens >= 0),
    INDEX ix_manga_titulo (titulo)
) ENGINE=InnoDB;

CREATE TABLE manga_autor (
    id_manga  INT NOT NULL,
    id_autor  INT NOT NULL,
    PRIMARY KEY (id_manga, id_autor),
    INDEX ix_manga_autor_autor (id_autor),
    CONSTRAINT fk_ma_manga FOREIGN KEY (id_manga) REFERENCES manga (id_manga),
    CONSTRAINT fk_ma_autor FOREIGN KEY (id_autor) REFERENCES autor (id_autor)
) ENGINE=InnoDB;

CREATE TABLE manga_genero (
    id_manga   INT NOT NULL,
    id_genero  INT NOT NULL,
    PRIMARY KEY (id_manga, id_genero),
    INDEX ix_manga_genero_genero (id_genero),
    CONSTRAINT fk_mg_manga  FOREIGN KEY (id_manga)  REFERENCES manga (id_manga),
    CONSTRAINT fk_mg_genero FOREIGN KEY (id_genero) REFERENCES genero (id_genero)
) ENGINE=InnoDB;

-- ============================ CONTENIDO ==============================
-- Páginas reales (imágenes jpg/png/jpeg para lectura web) guardadas en
-- MANGA PROYECTO\almacen_mangas\<id_manga>\tomo_NN\page_NNN.ext

CREATE TABLE tomo (
    id_manga       INT           NOT NULL,
    numero_tomo    INT           NOT NULL,
    ruta_carpeta   VARCHAR(255)  NOT NULL,                 -- relativa al almacén: 2/tomo_01
    total_paginas  INT           NOT NULL,
    pdf_url        VARCHAR(255)  NULL,                     -- opcional: PDF generado del tomo
    PRIMARY KEY (id_manga, numero_tomo),
    CONSTRAINT chk_tomo_numero  CHECK (numero_tomo >= 1),
    CONSTRAINT chk_tomo_paginas CHECK (total_paginas > 0),
    CONSTRAINT fk_tomo_manga FOREIGN KEY (id_manga) REFERENCES manga (id_manga)
) ENGINE=InnoDB;

CREATE TABLE pagina (
    id_manga       INT           NOT NULL,
    numero_tomo    INT           NOT NULL,
    numero_pagina  INT           NOT NULL,
    archivo        VARCHAR(100)  NOT NULL,                 -- page_001.jpg
    PRIMARY KEY (id_manga, numero_tomo, numero_pagina),
    CONSTRAINT chk_pagina_numero CHECK (numero_pagina >= 1),
    CONSTRAINT fk_pagina_tomo FOREIGN KEY (id_manga, numero_tomo) REFERENCES tomo (id_manga, numero_tomo)
) ENGINE=InnoDB;

-- ============================ BILLETERA ==============================

CREATE TABLE codigo_token (
    id_codigo          INT          AUTO_INCREMENT PRIMARY KEY,
    codigo             VARCHAR(50)  NOT NULL UNIQUE,
    valor_tokens       INT          NOT NULL,
    estado             ENUM('Activo','Canjeado') NOT NULL DEFAULT 'Activo',
    id_usuario_canjea  INT          NULL,
    fecha_canje        DATETIME     NULL,
    CONSTRAINT chk_codigo_valor CHECK (valor_tokens IN (1, 2, 5, 10)),
    CONSTRAINT chk_codigo_canje CHECK (
        (estado = 'Activo'   AND id_usuario_canjea IS NULL     AND fecha_canje IS NULL) OR
        (estado = 'Canjeado' AND id_usuario_canjea IS NOT NULL AND fecha_canje IS NOT NULL)),
    CONSTRAINT fk_codigo_usuario FOREIGN KEY (id_usuario_canjea) REFERENCES usuario (id_usuario)
) ENGINE=InnoDB;

-- Ajustes manuales de saldo hechos por un administrador (meta del profesor:
-- "el administrador modifica tokens de usuario"). Queda historial de cada cambio.
CREATE TABLE ajuste_saldo (
    id_ajuste   INT           AUTO_INCREMENT PRIMARY KEY,
    id_usuario  INT           NOT NULL,                    -- cuenta afectada
    id_admin    INT           NOT NULL,                    -- administrador que lo hizo
    cantidad    INT           NOT NULL,                    -- positivo suma, negativo resta
    motivo      VARCHAR(255)  NOT NULL,
    fecha       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_ajuste_cantidad CHECK (cantidad <> 0),
    CONSTRAINT fk_ajuste_usuario FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario),
    CONSTRAINT fk_ajuste_admin   FOREIGN KEY (id_admin)   REFERENCES usuario (id_usuario)
) ENGINE=InnoDB;

-- ============================ COMPRAS ================================

CREATE TABLE carrito (
    id_usuario      INT       NOT NULL,
    id_manga        INT       NOT NULL,
    fecha_agregado  DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario, id_manga),
    CONSTRAINT fk_carrito_usuario FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario) ON DELETE CASCADE,
    CONSTRAINT fk_carrito_manga   FOREIGN KEY (id_manga)   REFERENCES manga (id_manga)
) ENGINE=InnoDB;

CREATE TABLE venta (
    id_venta     INT       AUTO_INCREMENT PRIMARY KEY,
    id_usuario   INT       NOT NULL,
    total_tokens INT       NOT NULL,
    fecha_venta  DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_venta_total CHECK (total_tokens >= 0),
    CONSTRAINT fk_venta_usuario FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario)
) ENGINE=InnoDB;

CREATE TABLE detalle_venta (
    id_detalle     INT  AUTO_INCREMENT PRIMARY KEY,
    id_venta       INT  NOT NULL,
    id_manga       INT  NOT NULL,
    precio_tokens  INT  NOT NULL,                          -- precio pagado (histórico)
    UNIQUE KEY uq_detalle_venta_manga (id_venta, id_manga),
    CONSTRAINT chk_detalle_precio CHECK (precio_tokens >= 0),
    CONSTRAINT fk_detalle_venta FOREIGN KEY (id_venta) REFERENCES venta (id_venta),
    CONSTRAINT fk_detalle_manga FOREIGN KEY (id_manga) REFERENCES manga (id_manga)
) ENGINE=InnoDB;

CREATE TABLE biblioteca_usuario (
    id_usuario         INT       NOT NULL,
    id_manga           INT       NOT NULL,
    id_venta           INT       NOT NULL,
    fecha_adquisicion  DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario, id_manga),
    CONSTRAINT fk_biblio_usuario FOREIGN KEY (id_usuario) REFERENCES usuario (id_usuario),
    CONSTRAINT fk_biblio_manga   FOREIGN KEY (id_manga)   REFERENCES manga (id_manga),
    CONSTRAINT fk_biblio_venta   FOREIGN KEY (id_venta)   REFERENCES venta (id_venta)
) ENGINE=InnoDB;
