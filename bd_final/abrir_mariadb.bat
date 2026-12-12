@echo off
rem Abre la consola de MariaDB (XAMPP), corre consultas_verificacion.sql mostrando cada
rem consulta y su tabla, y deja abierto el prompt  MariaDB [mangastore]>  para seguir escribiendo.
title MariaDB - mangastore
chcp 65001 >nul
cd /d "%~dp0"
C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 --table -vvv < consultas_verificacion.sql
echo.
echo ===== Consola interactiva: escribe consultas terminadas en ;  (exit para salir) =====
C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 mangastore
pause
