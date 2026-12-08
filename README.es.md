# aMule / eMule Stats (`known.met`)

> [Read in English](README.md) · **Español**

Aplicación PHP sin dependencias externas para analizar el fichero binario `known.met` de aMule / eMule, ofreciendo estadísticas mucho más completas que las del cliente y filtrado avanzado por cadenas de texto.

## Requisitos

- PHP 8.1+ (64 bits recomendado para ficheros y subidas > 4 GiB).

## Configuración (`known.met`)

Antes de ejecutar la aplicación, crea un enlace simbólico a tu `known.met` en la carpeta raíz del proyecto:

**Linux / macOS (aMule):**
```bash
ln -s ~/.aMule/known.met known.met
```

**Windows (eMule, en CMD como administrador o con Modo Desarrollador activado):**
```cmd
mklink known.met "%APPDATA%\eMule\config\known.met"
```

También puedes copiar el archivo `known.met` directamente en la raíz del proyecto o indicar una ruta personalizada con la variable de entorno `KNOWN_MET_PATH` (por ejemplo `KNOWN_MET_PATH=/ruta/a/known.met php -S 127.0.0.1:8080 router.php`). `known.met` está incluido en `.gitignore` para evitar subirlo por accidente.

## Idiomas disponibles

La interfaz web y la herramienta CLI están localizadas en:
- **English** (`en`, por defecto)
- **Español** (`es`)
- **Français** (`fr`)
- **Português europeu** (`pt`)

En la web se detecta automáticamente desde el navegador y puede cambiarse desde la barra superior (`ES` / `EN` / `FR` / `PT`) o con `?lang=es|en|fr|pt`. En la CLI puede usarse `-l` / `--lang` o las variables de entorno `AMULE_STATS_LANG` / `LANG`.

## Uso Web

```bash
php -S 127.0.0.1:8080 router.php
```

Abre `http://127.0.0.1:8080` en el navegador.

### Funciones web
- **Filtrado instantáneo por string** (atajo `/`):
  - Varios términos (AND): `documentary 1080p`
  - Frase exacta: `"linux iso"`
  - Exclusiones: `documentary 1080p -x265`
  - Alternativas (OR): `mkv | avi`
  - Modo **Regex** (PCRE) opcional.
  - Insensible a mayúsculas y tildes; busca en nombre, nombres alternativos y hash MD4.
- **Filtros combinables**: estado de actividad (con subidas, sin subidas/fríos, ratio ≥ 1x, ≥ 5x, pedidos sin subida, > 1 GiB, > 4 GiB), categoría, extensión, prioridad, año, ratio mínimo y subida mínima.
- **Estadísticas dinámicas sobre el subconjunto filtrado**:
  - Ratio global ponderado, media y mediana de ratio y tamaño.
  - Porcentaje que representa el filtro sobre el total de la biblioteca y sobre el total subido.
  - Análisis de concentración **Pareto** (Top 1%, 5%, 10%, 20%, archivos para 50%/80%) e **índice Gini**.
  - Desgloses interactivos por categoría, extensión, tramos de ratio, tramos de tamaño, año y prioridad.
  - **Rankings Top 10**: más subidos, mayor ratio, más solicitados, alta demanda con ratio < 1x y archivos fríos más grandes.
  - Detalle desplegable por archivo con hash MD4, AICH, partes, nombres alternativos, fecha Kad y enlace `ed2k://` copiable.
  - Exportación **CSV** y **JSON** del conjunto filtrado.

## Uso por consola (CLI)

```bash
php cli.php --help
php cli.php -l es --breakdowns --top --no-list
php cli.php -q "documentary 1080p -x265"
php cli.php -l pt -e mkv --activity ratio_1 -s ratio -n 20
php cli.php -q '\.(epub|pdf)$' -r --csv > libros.csv
```

## Seguridad y privacidad

- **Uso local**: ejecuta siempre en `127.0.0.1` (`php -S 127.0.0.1:8080 router.php`) y no expongas el panel públicamente (`0.0.0.0`) sin autenticación, ya que `known.met` contiene el historial completo de tus archivos compartidos.
- **Protección contra descarga directa**:
  - Con el servidor integrado de PHP, usa `router.php` para que `*.met`, archivos ocultos, `src/`, `lang/`, `templates/`, `tests/` y `cli.php` devuelvan `403 Forbidden`.
  - Para Apache se incluye `.htaccess` con las mismas reglas.
  - Para Nginx, añade:
    ```nginx
    location ~* (\.met$|/\.) { deny all; }
    location ~* ^/(src|lang|templates|tests)/ { deny all; }
    location ~* ^/(cli|router)\.php$ { deny all; }
    ```

## Tests y datos sintéticos de demostración

Ejecuta la suite de tests (genera un `known.met` binario sintético y valida el parser, tamaños/subidas de 64 bits, filtros, estadísticas, paridad de traducciones y reglas de seguridad de `router.php`):

```bash
php tests/run_tests.php
```

También puedes generar un `known.met` de demostración sin usar tus datos reales:

```bash
php tests/run_tests.php --generate /tmp/demo-known.met
KNOWN_MET_PATH=/tmp/demo-known.met php -S 127.0.0.1:8080 router.php
```

## Licencia

[GNU General Public License v3.0](LICENSE)
