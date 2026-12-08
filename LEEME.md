# Sant Cugat Sí · Calidad para AdSense

Plugin de WordPress para santcugat.si. Se despliega con Git en `wp-content/plugins/ssi-calidad` y se activa desde Hostinger. No modifica ni borra el plugin principal de la web.

Qué hace:

1. **Fichas y eventos con poco texto** (menos de 150 palabras propias): `noindex, follow` en los tres idiomas, fuera de los mapas del sitio y sin el código de AdSense. Los visitantes los siguen viendo. Una ficha concreta se puede forzar con el campo personalizado `_ssical_force` = `index` o `noindex`.
2. **Un solo aviso de cookies**: con `SSICAL_CMP` en `true`, el mensaje de consentimiento de Google sustituye al aviso propio (#ssicc), que obedece a la decisión tomada en el de Google; la política de cookies (es/ca/en) se completa con AdSense. Activar solo cuando el mensaje RGPD esté publicado en AdSense.
3. **16 artículos-guía** sobre Sant Cugat (`articulos/`), con fotos de Wikimedia Commons (`img/`, licencias CC BY-SA, autor citado en cada artículo). Se crean una sola vez por WP-Cron, 3 cada vez; no se tocan si ya existen.

Desactivar el plugin devuelve la web al estado anterior (los artículos creados se quedan).
