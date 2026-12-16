<?php

namespace App\Services;

/**
 * Error devuelto por la API de GLPI. Conserva el código de GLPI
 * (`ERROR_SESSION_TOKEN_INVALID`, `ERROR_WRONG_APP_TOKEN_PARAMETER`…) para
 * distinguir un token vencido de cualquier otro problema.
 */
class GlpiApiException extends \RuntimeException
{
    public function __construct(string $mensaje, public readonly ?string $codigoGlpi = null, public readonly ?int $estadoHttp = null)
    {
        parent::__construct($mensaje);
    }

    /** El token personal no sirve (inválido, regenerado o de un usuario inactivo). */
    public function esTokenInvalido(): bool
    {
        // GLPI responde 401 también cuando el perfil no tiene el derecho: eso
        // no es un token malo.
        if ($this->esFaltaDePermiso()) return false;

        return in_array($this->codigoGlpi, ['ERROR_LOGIN_PARAMETERS_MISSING', 'ERROR_GLPI_LOGIN_USER_TOKEN', 'ERROR_GLPI_LOGIN'], true)
            || ($this->estadoHttp === 401 && $this->codigoGlpi !== 'ERROR_WRONG_APP_TOKEN_PARAMETER');
    }

    /**
     * Lo rechazado es el App-Token global (o la IP de este servidor en el
     * cliente de API), no el token de la persona: lo corrige un admin.
     */
    public function esAppTokenMalo(): bool
    {
        return in_array($this->codigoGlpi, ['ERROR_WRONG_APP_TOKEN_PARAMETER', 'ERROR_NOT_ALLOWED_IP', 'ERROR_APP_TOKEN_PARAMETERS_MISSING'], true);
    }

    /** El perfil de GLPI del usuario no tiene el derecho para esa operación. */
    public function esFaltaDePermiso(): bool
    {
        return $this->codigoGlpi === 'ERROR_RIGHT_MISSING' || $this->estadoHttp === 403;
    }
}
