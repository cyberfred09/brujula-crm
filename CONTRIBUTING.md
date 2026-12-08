# Cómo contribuir

1. Abre un issue para hablar del cambio antes de dedicarle tiempo.
2. Trabaja en una rama `feature/<tema>` creada desde `develop` y abre el pull request contra `develop`
   (`main` solo recibe versiones publicadas con tag).
3. Commits en formato [Conventional Commits](https://www.conventionalcommits.org/es/) en español:
   `feat: …`, `fix: …`, `docs: …`.
4. Antes del pull request: `php tests/run.php` en verde y lint sin errores. Lee las reglas de código
   de [CLAUDE.md](CLAUDE.md) (permiso en cada ruta, escapado, CSP sin inline, auditoría, migraciones
   inmutables).
5. Las contribuciones se publican bajo AGPL-3.0.
