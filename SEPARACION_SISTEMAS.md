# 🔀 GO Fitness Box — Separación de Sistemas

## El modelo: una base de datos, dos accesos

GO Fitness Box funciona con **un solo servidor XAMPP** y **una sola base de datos**.
Lo que separa el sistema de recepción del de administración son:

1. **La URL/página** que cada computadora tiene como favorita
2. **El rol del usuario** con el que inicia sesión

---

## Opción A — Misma computadora, dos ventanas (lo más simple)

Útil para el dueño que quiere ver ambos al mismo tiempo.

| Ventana | URL |
|---------|-----|
| Administración | `http://localhost/gymflow/index.php` |
| Check-in | `http://localhost/gymflow/checkin.php` |

---

## Opción B — Dos computadoras en la misma red (recomendado) ✅

```
📡 Red local (WiFi o cable)

[PC Admin / Servidor]          [PC Recepción]
   XAMPP corriendo          Solo navegador web
   192.168.1.10             Favorito en el navegador:
                            http://192.168.1.10/gymflow/checkin.php
```

### Pasos:

**1. En la PC que tiene XAMPP (servidor):**
```
Abrí CMD y escribí:  ipconfig
Buscá: "Dirección IPv4" → ej: 192.168.1.10
```

**2. En XAMPP → Apache → httpd.conf**, buscá:
```apache
# Cambiá esto:
Require local

# Por esto (permite acceso desde la red local):
Require all granted
```
O simplemente andá a `XAMPP → Apache → Config → httpd.conf`
y buscá `Allow from 127.0.0.1` → cambialo a `Allow from all`.

**3. En la PC de recepción** (solo navegador, sin XAMPP):
- Abrí Chrome / Firefox
- Entrá a: `http://192.168.1.10/gymflow/checkin.php`
  *(reemplazando con la IP real del servidor)*
- Guardalo como favorito o ponerlo como página de inicio

**4. Crear usuario para recepción:**
En phpMyAdmin, ejecutar (reemplazando el hash por uno generado en `setup_admin.php`):
```sql
-- Primero generá el hash ejecutando este PHP temporalmente:
-- echo password_hash('tu-contraseña-aqui', PASSWORD_BCRYPT);

INSERT INTO usuarios (nombre, username, password_hash, rol, activo)
VALUES ('Recepción', 'recepcion', '$2y$10$HASH_AQUI', 'recepcion', 1);
```

> 💡 Con rol `recepcion`, el sistema redirige automáticamente a `checkin.php`
> aunque el usuario intente acceder a cualquier otra página.

---

## Opción C — Dos carpetas separadas (máximo aislamiento)

Si querés que el check-in sea **completamente independiente** (distinta URL, sin riesgo de que alguien navegue al admin desde recepción):

```
C:\xampp\htdocs\
├── gymflow\           ← Sistema admin (acceso restringido)
│   ├── index.php
│   ├── checkin.php
│   └── ...
└── gymflow-kiosk\     ← Solo check-in (para recepción)
    ├── index.php      ← Redirige a ../gymflow/checkin.php
    └── .htaccess      ← Bloquea acceso a todo excepto index.php
```

**`gymflow-kiosk/index.php`:**
```php
<?php
// Redirige directo al check-in del sistema principal
header('Location: ../gymflow/checkin.php');
exit;
```

**`gymflow-kiosk/.htaccess`** (Apache):
```apache
Options -Indexes
DirectoryIndex index.php
<Files "*.php">
  Require all granted
</Files>
```

URL para recepción: `http://IP/gymflow-kiosk/`

---

## Roles y permisos

| Rol | Acceso | Redirige automáticamente |
|-----|--------|--------------------------|
| `admin` | Todo el sistema | — |
| `empleado` | Todo excepto configuración y exportar | — |
| `recepcion` | Solo `checkin.php` | Sí → a checkin.php si intenta ir a otra página |

---

## Resumen de flujo por computadora

```
PC ADMIN / DUEÑO
════════════════
  Login → admin / tu-contraseña
  URL → http://IP/gymflow/index.php
  Acceso → Dashboard completo, caja, stats, configuración

PC RECEPCIÓN / KIOSK
════════════════════
  Login → recepcion / contraseña-recepcion
  URL → http://IP/gymflow/checkin.php (o gymflow-kiosk/)
  Acceso → Solo pantalla de check-in
  Si intenta navegar → redirige automáticamente a check-in
```

---

## 🔒 Seguridad adicional recomendada

1. **No exponer XAMPP a internet.** Si necesitás acceso remoto, usá VPN o Cloudflare Tunnel.
2. **Cambiar la contraseña de MySQL root** en XAMPP (por defecto es vacía).
3. **Borrar phpMyAdmin de producción** (`C:\xampp\phpMyAdmin`) una vez que terminés la configuración.
4. **Contraseña de pantalla** en la PC de recepción cuando no se usa.
5. **Cerrar sesión automática** — podés agregar un `setTimeout` en `checkin.php` para recargar la página tras X minutos sin actividad.
