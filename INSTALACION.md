# 🏋️ GO Fitness Box — Guía de Instalación

Esta es la versión mejorada del sistema: misma idea, pero con
**seguridad real, roles de usuario, y los módulos que faltaban**
(socios, registro, perfil individual).

---

## 1. Requisitos

- XAMPP instalado y corriendo (Apache + MySQL).

---

## 2. Copiar el proyecto

Copiá toda la carpeta `gymflow_premium` (o como la llames) dentro de:

```
C:\xampp\htdocs\gymflow
```

---

## 3. Crear la base de datos

1. Iniciá Apache y MySQL desde el panel de XAMPP.
2. Abrí **phpMyAdmin**: http://localhost/phpmyadmin
3. Pestaña **"Importar"** → seleccioná el archivo `database/schema.sql`
   de este proyecto → **Ejecutar**.

Esto crea la base `gymflow` con las tablas:
`usuarios`, `clientes`, `avisos_log`, `configuracion`.

---

## 4. Configurar la conexión a la base de datos

1. Entrá a la carpeta `config/`.
2. Copiá `database.example.php` y renombrá la copia a `database.php`.
3. Si usás XAMPP por defecto (usuario `root`, sin contraseña), **no
   necesitás cambiar nada** — ya viene configurado así.

> 🔒 `database.php` está en `.gitignore` — nunca se sube a GitHub.

---

## 5. Crear tu usuario administrador

1. Abrí en el navegador:
   **http://localhost/gymflow/setup_admin.php**
2. Completá tu nombre, usuario y una contraseña (mínimo 8 caracteres).
3. Hacé clic en "Crear administrador".

🗑️ **Después de crear tu usuario, BORRÁ el archivo `setup_admin.php`**
del proyecto. Si lo dejás, cualquiera podría intentar crear otro admin.

---

## 6. ¡Listo! Iniciá sesión

Entrá a:
**http://localhost/gymflow/login.php**

Con el usuario y contraseña que creaste en el paso anterior.

---

## 7. Primeros pasos dentro del sistema

| Acción | Dónde |
|---|---|
| Registrar tu primer socio | Sidebar → "Nuevo socio" |
| Ver y buscar socios | Sidebar → "Socios" |
| Ejecutar el motor de estados | Sidebar → "Automatización" → botón ⚡ |
| Configurar nombre del gym y mensajes | Sidebar → "Configuración" (solo admin) |
| Crear más usuarios (empleados) | Por ahora, vía phpMyAdmin en la tabla `usuarios` (próxima mejora: pantalla de gestión de usuarios) |

---

## 🔐 Resumen de mejoras de seguridad vs la versión anterior

- ❌ Usuario/contraseña hardcodeados y visibles en el HTML
  → ✅ Usuarios reales en base de datos con `password_hash` (bcrypt)
- ❌ SQL armado con texto concatenado
  → ✅ 100% *prepared statements* (PDO)
- ❌ Sin protección CSRF
  → ✅ Token CSRF en todos los formularios y acciones POST
- ❌ `avisos.php` registraba avisos solo por cargar la página
  → ✅ El registro ocurre solo al hacer clic en "Enviar aviso"
- ❌ `cron_estados.php` accesible por cualquier link (GET)
  → ✅ Endpoint AJAX, requiere login + POST + CSRF
- ❌ Sin roles
  → ✅ Roles `admin` / `empleado`, con secciones restringidas
- ❌ Sin freno ante intentos de login repetidos
  → ✅ Bloqueo temporal tras 5 intentos fallidos

---

## 🆕 Páginas nuevas

- `index.php` — Dashboard principal con resumen y accesos rápidos
- `clientes.php` — Listado de socios con búsqueda, filtros y paginación
- `registro.php` — Alta de nuevo socio (calcula vencimiento automáticamente)
- `perfil_socio.php` — Ficha individual: editar, renovar, historial, eliminar
