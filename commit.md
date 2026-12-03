# Formato de commits

Usar siempre este formato exacto. Sin "Co-Authored-By".

```
feat: ganaderia vX.X.X — descripción corta

════════════════════════════════════════
NombreArchivo.ts
════════════════════════════════════════
- Cambio 1
- Cambio 2

════════════════════════════════════════
OtroArchivo.ts
════════════════════════════════════════
- Cambio 1

════════════════════════════════════════
SEGURIDAD  (solo si aplica)
════════════════════════════════════════
- ...

════════════════════════════════════════
ARCHIVOS NUEVOS  (solo si aplica)
════════════════════════════════════════
- Archivo.ts — descripción

════════════════════════════════════════
ARCHIVOS MODIFICADOS
════════════════════════════════════════
- Archivo.ts
- OtroArchivo.ts

════════════════════════════════════════
CAMBIOS FUERA DEL CODIGO (ej cambios en servidor o infraestructura)
════════════════════════════════════════
- Migración ejecutada, despliegue, variable de entorno agregada, etc.

════════════════════════════════════════
DEPENDENCIAS  (solo si aplica)
════════════════════════════════════════
- Agrega @nestjs/config ^3.x para variables de entorno
- Actualiza expo de 57.x a 58.x
```
