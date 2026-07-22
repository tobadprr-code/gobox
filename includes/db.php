<?php
/**
 * includes/db.php
 * ===============
 * Conexión a la base de datos usando PDO.
 *
 * ¿Por qué PDO y no mysqli?
 * - PDO soporta "prepared statements" de forma muy simple,
 *   que es la defensa #1 contra SQL Injection.
 * - Lanza excepciones en caso de error, lo que evita que
 *   sigamos ejecutando código con datos corruptos.
 *
 * Esta variable $pdo está disponible en cualquier archivo
 * que incluya este include (gracias a require_once).
 */

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            // Si algo falla, lanza una excepción (no un warning silencioso)
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            // Los resultados vienen como arrays asociativos: $fila['nombre']
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            // Usa prepared statements REALES del motor MySQL (más seguro)
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    // No mostramos el error real al usuario (podría filtrar datos sensibles)
    // pero sí lo registramos para que el desarrollador lo pueda ver.
    error_log('Error de conexión a la base de datos: ' . $e->getMessage());
    die('No se pudo conectar a la base de datos. Verificá la configuración en config/database.php y que MySQL esté corriendo en XAMPP.');
}
