# Política de seguridad

## Versiones con soporte
Solo la última versión publicada recibe correcciones de seguridad.

## Cómo informar de una vulnerabilidad
No abras un issue público. Usa **Security → Report a vulnerability** (aviso privado de GitHub) en
este repositorio, con los pasos para reproducirla y la versión afectada. Recibirás respuesta en un
plazo razonable y se publicará un aviso con la corrección.

## Buenas prácticas al desplegar
- Usa HTTPS. Mantén PHP y MariaDB/MySQL actualizados.
- Usuario de BD con privilegios solo sobre la base del CRM (nunca root).
- No sirvas nada fuera de `public/`; el Wizard comprueba que lo interno responde 403.
- Haz copias cifradas y guárdalas fuera del directorio web y del servidor.
