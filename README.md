# Estadística

Cifras REM del establecimiento y el avance de las Metas Sanitarias

[![Estado de CI](https://github.com/APS-Conecta/estadistica/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/APS-Conecta/estadistica/actions/workflows/ci.yml)
[![Última versión](https://img.shields.io/github/v/release/APS-Conecta/estadistica)](https://github.com/APS-Conecta/estadistica/releases/latest)
[![Licencia AGPL-3.0-or-later](https://img.shields.io/badge/licencia-AGPL--3.0--or--later-blue)](LICENSE)

![Captura de pantalla de Estadística](https://aps-conecta.github.io/documentation/_images/estadistica.png)

## Qué hace

- De las cifras REM que el DEIS publica, guarda solo las del establecimiento, etiquetadas con el diccionario oficial de cada año.
- Sigue mes a mes las Metas Sanitarias de Atención Primaria (Metas I a VIII) en las vistas Resumen y Metas Sanitarias, y el widget «Metas sanitarias» de la página de inicio de Nextcloud las muestra desde la que está más lejos de cumplir.
- Arma el informe del mes en una página para imprimir o guardar como PDF: las ocho metas, el estado de las planillas del mes y las fuentes con sus fechas.
- Responde consultas armadas en cuatro pasos en Consultar, sobre las series REM A, BM, BS, D y P o sobre un Archivo de la unidad; una consulta se guarda como pregunta, y las preguntas se reúnen en tableros. Otras aplicaciones usan las mismas fuentes, consultas, preguntas y tableros por la API OCS que describe `openapi.json`.
- Guarda solo conteos agregados que publican el DEIS y FONASA, o que el establecimiento escribe en su propia planilla REM o en sus Archivos de la unidad, y no toca datos de pacientes.
- En «Configuración» → «Planillas y permisos», quien administra Estadística elige los grupos que llenan las planillas de la carpeta de equipo «REM» de la suite; sin esa carpeta, elige una carpeta de Archivos.
- En Administración → Estadística, que se puede delegar a cualquier grupo, se fija la ventana de años, se registran los Archivos de la unidad y se carga la población de FONASA.
- En Configuración, dentro de la aplicación, quien administra Estadística completa lo que las Metas Sanitarias no sacan del REM, la proyección y la meta comprometida de cada año.

## Estructura

```text
.github/            flujos de CI y de publicación de versiones
.githooks/          hook local que bloquea archivos secretos en un commit
appinfo/            manifiesto de la aplicación (info.xml) y rutas
docs/               decisiones (ADR), modelo de amenazas y guías para agentes
img/                íconos de la aplicación
lib/                servidor en PHP: carga REM, catálogo, consultas, metas y API OCS
scripts/            prueba de humo y generador de openapi.json
seeds/              Metas Sanitarias de cada año, leídas de documentos del MINSAL
src/                interfaz en Vue
templates/          plantillas PHP de la página y de la administración
tests/              pruebas unitarias, de integración y de JavaScript
tools/              comprobación de navegador con Playwright
vendor/             copias de aps-common
CONTEXT.md          vocabulario del dominio, en inglés
Makefile            pruebas, instancia de desarrollo y paquetes
NOVEDADES.md        novedades de cada versión, en español
compose.dev.yaml    instancia desechable de Nextcloud 34 y PostgreSQL 18
openapi.json        contrato de la API OCS, generado desde el controlador
```

## Requisitos

- Nextcloud 34, PHP 8.2 a 8.5 y PostgreSQL 18 o posterior; ningún otro motor de base de datos ([ADR-0002](docs/adr/0002-postgresql-only.md)). Los declara `appinfo/info.xml`.
- Para instalar a mano: `curl`, `signify-openbsd` (en otras distribuciones, `signify`) y `sha256sum`.
- Para desarrollar: Docker con Compose, GNU Make, Node.js 20, 22 o 24 con npm (`engines` de `package.json`), y Python 3.12 con Playwright para Python 1.64.1 y sus navegadores Chromium y Firefox (`.github/workflows/ci.yml`).

## Instalación

**En la suite:** [gestion-aio](https://github.com/APS-Conecta/gestion-aio) instala Estadística cuando se marca en el paso «Revisar» de su asistente, y escribe el establecimiento.

**En un Nextcloud 34 existente**, desde la última versión firmada:

```bash
base=https://github.com/APS-Conecta/estadistica/releases/latest/download
curl -fsSL -O "$base/estadistica.tar.gz" -O "$base/info.xml" -O "$base/SHA256SUMS" -O "$base/SHA256SUMS.minisig"
curl -fsSL -O https://raw.githubusercontent.com/APS-Conecta/gestion-aio/main/aps/provisionador/apps.pub
signify-openbsd -V -p apps.pub -m SHA256SUMS -x SHA256SUMS.minisig
sha256sum -c SHA256SUMS
nc=/var/www/nextcloud    # la carpeta de Nextcloud
sudo tar -xzf estadistica.tar.gz -C "$nc/apps"
sudo chown -R www-data:www-data "$nc/apps/estadistica"
sudo -u www-data php "$nc/occ" app:enable estadistica
sudo systemctl restart apache2    # o el servicio PHP-FPM que sirva Nextcloud
```

El reinicio es necesario donde APCu es la caché local: los procesos web guardan ahí las rutas durante una hora y responden 404 hasta reiniciarse. El establecimiento de la instancia se escribe con su código DEIS de seis dígitos, que el proceso web ve unos segundos después; las otras dos claves del establecimiento, `establishment_type` y `comuna_cut`, se describen en la referencia para desarrollo:

```bash
sudo -u www-data php "$nc/occ" config:app:set estadistica deis_code --value=<código DEIS>
```

## Inicio rápido de desarrollo

1. Clonar `aps-common` junto a este repositorio: `git clone --depth 1 https://github.com/APS-Conecta/aps-common.git ../aps-common`.
2. Comprobar que las copias de `aps-common` están al día: `make aps-drift`.
3. Instalar las dependencias de JavaScript: `npm ci`.
4. Revisar el estilo de cada lenguaje y correr las pruebas unitarias de PHP: `make test`.
5. Correr las pruebas de JavaScript: `npm test`.
6. Compilar y comprobar los paquetes de `js/`: `make bundles`.
7. Levantar la instancia desechable en `http://localhost:8092` (`admin` / `admin`), que habilita la aplicación y reinicia los procesos web: `make instance-up`.
8. Correr las pruebas de integración contra la instancia: `make test-integration`.
9. Recrear la instancia, para que las comprobaciones siguientes partan de una limpia: `make instance-clean && make instance-up`.
10. Revisar el cableado contra la instancia: `make smoke`.
11. Correr la comprobación de navegador en Chromium y Firefox: `make test-browser`.
12. Eliminar la instancia y su base de datos: `make instance-clean`.

## Publicación de versiones

1. Fijar la versión nueva, por ejemplo `0.5.0`, en `appinfo/info.xml` y en `package.json`:

   ```bash
   sed -i 's|<version>[^<]*</version>|<version>0.5.0</version>|' appinfo/info.xml
   npm version 0.5.0 --no-git-tag-version
   ```

2. Regenerar `openapi.json` con la instancia levantada: `make openapi`.
3. Pasar las entradas de `[Unreleased]` de `CHANGELOG.md` a una sección `[0.5.0]` con la fecha, escribir en `NOVEDADES.md` la sección `## 0.5.0 - AAAA-MM-DD` con lo que nota una persona (sin ella, `release.yml` falla), y fusionar el cambio en `main` por pull request.
4. Crear y subir la etiqueta:

   ```bash
   git tag -a v0.5.0 -m 'Estadística 0.5.0'
   git push origin v0.5.0
   ```

5. Aprobar la ejecución que espera en el entorno `release`. `.github/workflows/release.yml` comprueba que la etiqueta sea `v` más la versión de `info.xml`, firma `SHA256SUMS` y publica `estadistica.tar.gz`, `info.xml`, `SHA256SUMS` y `SHA256SUMS.minisig`.

## Documentación

- [Referencia para desarrollo](https://aps-conecta.github.io/documentation/desarrollo/estadistica.html): la API OCS, la especificación de consulta, la carga REM, las claves de configuración, los invariantes y la deuda técnica.
- [Guía de uso](https://aps-conecta.github.io/documentation/usuario/estadistica.html): cada vista y la administración, con las palabras de la pantalla.
- [Novedades](https://aps-conecta.github.io/documentation/proyecto/novedades/estadistica.html): los cambios que ve una persona usuaria o administradora.

## Licencia

AGPL-3.0-or-later ([`LICENSE`](LICENSE)). Los avisos de terceros de cada paquete compilado están en sus archivos `js/*.LICENSE.txt`, y los de la organización, en el [aviso legal](https://aps-conecta.github.io/documentation/aviso.html). Las cifras REM del DEIS y la población de FONASA no viajan en este repositorio: la aplicación descarga las primeras y un administrador carga la segunda.
