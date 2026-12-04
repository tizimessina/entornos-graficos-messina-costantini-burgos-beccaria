<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Intentos fallidos de login, contados por par IP + email.
 *
 * El contador no está en la tabla de usuarios a propósito:
 *  - Quien falla desde su conexión solo bloquea esa conexión para ese email.
 *    Desde otra IP no se puede dejar afuera al dueño de la cuenta.
 *  - Se cuenta igual si el email no está registrado, así el bloqueo aparece
 *    en los mismos casos para cualquier dirección y no revela cuáles existen.
 */
class IntentoLogin
{
    public static function estaBloqueado(string $ip, string $email): bool
    {
        $stmt = Database::getInstance()->prepare(
            'SELECT 1
               FROM intentos_login
              WHERE ipIntento = :ip AND emailIntento = :email
                AND bloqueadoHasta IS NOT NULL AND bloqueadoHasta > NOW()'
        );
        $stmt->execute(['ip' => $ip, 'email' => self::normalizar($email)]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Suma un intento fallido. Al llegar a $maximo bloquea el par $minutos y
     * vuelve el contador a cero, así el próximo bloqueo necesita otros
     * $maximo intentos.
     *
     * En el UPDATE de ON DUPLICATE KEY, MySQL asigna de izquierda a derecha:
     * bloqueadoHasta va primero para leer cantidadIntentos sin incrementar.
     */
    public static function registrarFallo(string $ip, string $email, int $maximo, int $minutos): void
    {
        $db = Database::getInstance();

        $stmt = $db->prepare(
            'INSERT INTO intentos_login (ipIntento, emailIntento, cantidadIntentos, bloqueadoHasta, ultimoIntento)
             VALUES (:ip, :email, 1, IF(1 >= :maximo1, NOW() + INTERVAL :minutos1 MINUTE, NULL), NOW())
             ON DUPLICATE KEY UPDATE
                bloqueadoHasta   = IF(cantidadIntentos + 1 >= :maximo2, NOW() + INTERVAL :minutos2 MINUTE, bloqueadoHasta),
                cantidadIntentos = IF(cantidadIntentos + 1 >= :maximo3, 0, cantidadIntentos + 1),
                ultimoIntento    = NOW()'
        );
        $stmt->bindValue(':ip', $ip);
        $stmt->bindValue(':email', self::normalizar($email));
        foreach ([':maximo1', ':maximo2', ':maximo3'] as $param) {
            $stmt->bindValue($param, $maximo, PDO::PARAM_INT);
        }
        $stmt->bindValue(':minutos1', $minutos, PDO::PARAM_INT);
        $stmt->bindValue(':minutos2', $minutos, PDO::PARAM_INT);
        $stmt->execute();

        // Limpieza: los pares sin actividad en el último día ya no bloquean nada.
        $db->exec('DELETE FROM intentos_login WHERE ultimoIntento < NOW() - INTERVAL 1 DAY');
    }

    /** Login correcto desde esa conexión: se olvidan sus intentos. */
    public static function olvidar(string $ip, string $email): void
    {
        Database::getInstance()
            ->prepare('DELETE FROM intentos_login WHERE ipIntento = :ip AND emailIntento = :email')
            ->execute(['ip' => $ip, 'email' => self::normalizar($email)]);
    }

    /**
     * Contraseña restablecida: se levantan los bloqueos de ese email desde
     * cualquier conexión, porque quien lo hizo demostró tener acceso al correo.
     */
    public static function olvidarEmail(string $email): void
    {
        Database::getInstance()
            ->prepare('DELETE FROM intentos_login WHERE emailIntento = :email')
            ->execute(['email' => self::normalizar($email)]);
    }

    private static function normalizar(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
