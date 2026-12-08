# Tema público (ojsTheme)

Tema hijo del tema por defecto de OJS: muestra ORCID, ROR, CRediT, financiadores, Crossmark, citas, PlumX y Dimensions; visor JATS, metaetiquetas, URL canónica, diseño adaptable y accesibilidad.

- **Plataforma:** OJS 3.3
- **Carpeta en OJS:** `plugins/themes/publicTheme`
- **Documentación del plan:** `PLUGINS_OJS.md`

## Instalación

1. Copiar la carpeta en `plugins/themes/publicTheme`.
2. Habilitar el tema en *Ajustes → Sitio web → Plugins* y elegirlo en *Ajustes → Sitio web → Apariencia*.
3. Recomendado: deshabilitar el plugin **Google Scholar Indexing** de OJS. Si está activo, el tema no escribe sus propias metaetiquetas Highwire para no duplicarlas (y se pierden `citation_author_institution` y `citation_author_orcid`).

Los datos los escriben otros plugins; el tema solo los muestra:

| Dato | Lo escribe |
|---|---|
| ROR, roles CRediT, financiadores | issueApiWrite |
| ORCID autenticado | Plugin oficial ORCID Profile (token del autor) |
| Política Crossmark, caché de Citado por | ojsIntegraciones |
| Conteo de clics al PDF remoto | ojsIndicadores (si está habilitado, las galeradas remotas enlazan a `/indicadores/pdf/{galleyId}`, también en la tabla de contenidos del número) |

## Qué muestra en la página del artículo

| Elemento | Detalle |
|---|---|
| Autores | Afiliación con enlace a ROR. ORCID con el ícono iD solo si fue autenticado (como piden las guías de ORCID) |
| Financiamiento | Financiador con enlace al Funder Registry y número de apoyo |
| Contribuciones | Roles CRediT de cada autor |
| Citado por | Lista guardada por ojsIntegraciones (la página nunca consulta a Crossref) |
| Crossmark | Solo si la revista configuró la política Crossmark en ojsIntegraciones |
| PlumX y Dimensions | Por DOI del artículo. Sus scripts se cargan cuando el badge entra en pantalla |
| Texto completo | Enlace al visor JATS por cada galerada XML |

## Metadatos para buscadores

- `<link rel="canonical">` a la página del artículo.
- Metaetiquetas Highwire (`citation_*`): autores con institución y ORCID, revista, ISSN, volumen, número, páginas, DOI y `citation_pdf_url` (PDF remoto o descarga).
- JSON-LD: `ScholarlyArticle` de schema.org dentro de su `PublicationIssue`, `PublicationVolume` y `Periodical` (con ISSN), con autores (ORCID, afiliación con ROR) y financiadores.
- `dc.identifier` con el DOI, que lee el botón Crossmark.

## Visor JATS

`/index.php/<revista>/jats/view/{submissionId}/{galleyId}`

Muestra como HTML una galerada JATS (`application/xml` o `text/xml`) de la versión actual de un artículo publicado: título, resumen, secciones, listas, figuras, tablas y referencias. El HTML se construye elemento por elemento: no se ejecuta nada del archivo (sin scripts, sin enlaces `javascript:`, sin entidades externas).

## Configuración desde el backoffice

`GET` / `PUT /api/v1/submissions/publicTheme/config` (rol de gestor)

```json
{ "showCrossmark": true, "showCitedBy": true, "showPlumx": true, "showDimensions": true, "showJats": true }
```

Los mismos interruptores aparecen en *Ajustes → Sitio web → Apariencia*. Por defecto todos están activos.

## Accesibilidad y móviles

- Foco visible con teclado, enlace "saltar al contenido" visible al enfocarlo.
- Colores de texto y enlaces con contraste de al menos 7:1.
- Aviso para lectores de pantalla en el ícono de ORCID y en el enlace de ROR.
- Una columna en pantallas angostas y áreas táctiles de 44 px.
- Respeta `prefers-reduced-motion`.

## Estructura

```
PublicThemePlugin.inc.php              tema hijo, hooks, interruptores, {pt_galley_url}
classes/PublicThemeData                datos extra de la página del artículo
classes/PublicThemeMeta                canonical, Highwire, JSON-LD
classes/PublicThemeJats                JATS → HTML seguro
pages/PublicThemeJatsHandler           página del visor
api/v1/PublicThemeConfigController     interruptores por API
templates/frontend/objects/article_details.tpl   plantilla del artículo (modificada)
templates/frontend/objects/galley_link.tpl       enlace de galerada (modificado)
templates/publicTheme/                 autor, secciones, badges
styles/, js/, images/                  estilos, carga diferida, ícono ORCID
```

`article_details.tpl` y `galley_link.tpl` son copias modificadas de las plantillas de OJS (© Simon Fraser University y John Willinsky, GPL v3). Conservan su aviso de copyright y anotan los cambios.

## Autor y licencia

- **Autor:** David Prudencio
- **Copyright:** © 2026 VLIM
- **Licencia:** GNU General Public License v3 (GPLv3). Texto completo: <https://www.gnu.org/licenses/gpl-3.0.html>.
