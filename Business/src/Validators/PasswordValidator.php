<?php
declare (strict_types=1);

namespace App\Validators;

use Respect\Validation\ValidatorBuilder as v;
use Respect\Validation\Exceptions\ValidationException;

final class PasswordValidator {
    private function reglas(): array {
        return [
            'password_actual' => [
                'regla' => v::stringType()->notBlank(),
                'mensaje' => 'La contraseña actual es obligatoria.',
            ],
            'password_nueva' => [
                'regla' => v::stringType()
                    ->notBlank()
                    ->length(v::between(8, 64)),
                'mensaje' => 'La nueva contraseña debe tener entre 8 y 64 caracteres.',
            ],
            'password_confirmacion' => [
                'regla' => v::stringType()->notBlank(),
                'mensaje' => 'La confirmación de la contraseña es obligatoria.',
            ],
        ];
    }

    // Cambio de la contraseña propia (CA-2)
    public function validate(array $data): array {
        $errores = [];

        foreach ($this->reglas() as $campo => $config) {
            $valor = $data[$campo] ?? null;
            $regla = $config['regla'];
            $mensaje = $config['mensaje'];
            if ($regla->validate($valor)->hasFailed()) {
                $errores[$campo] = $mensaje;
            }
        }

        if (!isset($errores['password_nueva']) && ($data['password_nueva'] ?? null) === ($data['password_actual'] ?? null)) {
            $errores['password_nueva'] = 'La nueva contraseña debe ser distinta de la actual.';
        }
        if (!isset($errores['password_confirmacion']) && ($data['password_confirmacion'] ?? null) !== ($data['password_nueva'] ?? null)) {
            $errores['password_confirmacion'] = 'La confirmación no coincide con la nueva contraseña.';
        }

        return $errores;
    }

    // Reseteo por el Admin con una contraseña temporal (CA-5)
    public function validateReset(array $data): array {
        $errores = [];
        $config = $this->reglas()['password_nueva'];

        if ($config['regla']->validate($data['password_nueva'] ?? null)->hasFailed()) {
            $errores['password_nueva'] = $config['mensaje'];
        }

        return $errores;
    }
}