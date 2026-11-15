# Servicios Médicos a Distancia – API

Laravel 12 + MySQL + Firebase Auth. Base URL local: `http://127.0.0.1:8000/api`

## Levantar el proyecto

```bash
composer install
copy .env.example .env      # luego configura DB_* (BD: servicios_medicos)
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve --host=0.0.0.0 --port=8000
```

Para probar desde el celular usa la IP de tu PC (ej. `http://192.168.1.50:8000/api`);
el emulador Android usa `http://10.0.2.2:8000/api`.

## Autenticación (Firebase Auth)

El registro y el inicio de sesión los hace **la app con Firebase Auth** (`createUserWithEmailAndPassword`,
`signInWithEmailAndPassword`). Luego manda en cada petición `Authorization: Bearer <user.getIdToken()>`.
Laravel verifica la firma del token con las llaves públicas de Google y crea (o vincula por correo) el
registro en `usuarios` como `paciente` en el primer acceso. Completa teléfono y fecha de nacimiento con `PUT /auth/me`.
El token dura 1 hora; el SDK lo renueva, así que pide `getIdToken()` antes de cada llamada.

Interruptores en `.env`:

| Variable | Valor | Efecto |
|---|---|---|
| `FIREBASE_REQUIRE_AUTH` | `false` (actual) | **Modo desarrollo**: la API queda abierta; actúa como el usuario del header `X-Usuario-Id` (o el primer paciente) |
| `FIREBASE_REQUIRE_AUTH` | `true` | Exige ID token de Firebase válido; sin él responde 401 |
| `FIREBASE_PROJECT_ID` | id del proyecto Firebase | Necesario al activar la autenticación |

Para activar la autenticación: crear el proyecto en Firebase Console, habilitar *Authentication > Correo/contraseña*,
poner `FIREBASE_PROJECT_ID` y `FIREBASE_REQUIRE_AUTH=true`.

### Usuarios de la semilla (modo desarrollo, header `X-Usuario-Id`)

| X-Usuario-Id | Rol | Correo |
|---|---|---|
| 1 | administrador | admin@salud.test |
| 2 (por defecto) | paciente | paciente@salud.test |
| 3 | medico | medico@salud.test |

## Formato de respuesta

```json
{ "success": true, "message": "OK", "data": {}, "meta": { "current_page": 1, "per_page": 15, "total": 4, "last_page": 1 } }
```
Errores: `{ "success": false, "message": "...", "errors": {...} }` (401 sin token, 403 sin permiso, 409 conflicto, 422 validación).

## Endpoints

| Método | Ruta | Descripción |
|---|---|---|
| GET/PUT | /auth/me | Ver / editar mi perfil |
| GET | /especialidades, /estados-cita, /tipos-registro, /medicamentos | Catálogos |
| GET | /medicos?id_especialidad=&nombre=&idioma=&id_centro= | Búsqueda de médicos (paginado) |
| GET | /medicos/{id} | Detalle |
| GET | /centros-medicos[?id_especialidad=] | Centros con `latitud`/`longitud` para el mapa |
| GET | /centros-medicos/{id} | Detalle con sus médicos |
| GET/POST | /citas | Mis citas (según rol) / crear (estado inicial Pendiente) |
| GET/PUT/DELETE | /citas/{id} | Ver / reprogramar / eliminar |
| PATCH | /citas/{id}/estado | `{ "id_estado": 4 }` (paciente solo puede cancelar) |
| GET | /usuarios/{id}/citas | Citas de un usuario (él mismo o admin) |
| GET | /historial-medico, /historial-medico/{id} | Historial del usuario |
| GET | /recetas, /recetas/{id} | Recetas con medicamentos |
| GET/POST | /foro | Listar (`?q=`) / publicar |
| GET/PUT/DELETE | /foro/{id} | Ver / editar / borrar (autor o admin) |
| GET/POST | /conversaciones | Chat: listar / iniciar `{ "id_medico": 1 }` |
| GET/POST | /conversaciones/{id}/mensajes | Leer / enviar `{ "contenido": "..." }` |

Colección Postman: `postman/ServiciosMedicos.postman_collection.json`
(importar en Postman o Bruno; pega el ID token de Firebase en la variable `token`, o déjala vacía en modo
desarrollo y cambia la variable `usuario_dev`).

## Pruebas

```bash
php artisan test    # usa SQLite en memoria, no toca MySQL
```


## Administración web

Prefijo `/api/admin`, siempre requiere rol administrador, también en desarrollo.
- GET/POST `especialidades`, `medicos`, `centros-medicos`, `asignaciones`.
- GET/PUT/DELETE de cada recurso con `/{id}`.
- GET `usuarios?rol=paciente|medico|administrador&q=...&per_page=15`: solo datos mínimos para selectores; no crea cuentas ni cambia roles.
- GET `resumen`: totales y citas por estado.
- GET `reportes/citas`: filas paginadas con médico, paciente y estado; también filtra por `id_cita`.
- Reporte/resumen aceptan `desde`, `hasta` (YYYY-MM-DD), `id_estado`, `id_medico`. Fechas incluyen todo el día. Los totales de médicos/centros/especialidades del resumen son globales; las cifras de citas respetan filtros.
- GET `medicos` también acepta `nombre` e `id_especialidad`; los listados admiten per_page 1–100 y mantienen `{success,message,data,meta}`.
- PUT admite campos parciales; las reglas de alta están en MantenimientoController. id_usuario del médico es opcional y debe ser cuenta con rol medico, sin otro médico vinculado.
- DELETE devuelve 409 cuando hay relaciones que requieren conservar el registro. No elimina citas ni conversaciones en cascada. Retirar asignaciones es una acción explícita.
- PUT `/citas/{id}` y PATCH `/citas/{id}/estado` devuelven 409 si la operación deja al médico con dos citas activas en el mismo horario.
- Las rutas móviles existentes se conservaron. La contraseña local se ocultó en la serialización del modelo Usuario.
- Postman: importar `backend/postman/ServiciosMedicos.postman_collection.json`. Nueva carpeta «Administración web», admin_dev=1, id_admin=ID del recurso. Con Firebase usar token administrador; la cabecera de desarrollo se ignora cuando hay token.
