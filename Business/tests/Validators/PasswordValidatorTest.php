<?php
declare(strict_types=1);

namespace App\Tests\Validators;

use App\Validators\PasswordValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordValidatorTest extends TestCase
{

    private PasswordValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new PasswordValidator();
    }

    public function testAcceptsAValidPasswordChange(): void
    {
        self::assertSame([], $this->validator->validate($this->validPasswordChange()));
    }

    #[DataProvider('invalidFieldProvider')]
    public function testRejectsInvalidFields(string $field, mixed $value): void
    {
        $passwordChange = $this->validPasswordChange();
        $passwordChange[$field] = $value;

        self::assertArrayHasKey($field, $this->validator->validate($passwordChange));
    } 
    
    public static function invalidFieldProvider(): array
    {
        return [
            'missing current password' => ['password_actual', ''],
            'missing new password' => ['password_nueva', ''],
            'new password shorter than 8 characters' => ['password_nueva', 'Ab1#'],
            'missing confirmation' => ['password_confirmacion', ''],
            'confirmation does not match' => ['password_confirmacion', 'OtraClave123#'],
        ];
    }


    public function testRejectsANewPasswordEqualToTheCurrentOne(): void
    {
        $passwordChange = $this->validPasswordChange();
        $passwordChange['password_nueva'] = $passwordChange['password_actual'];
        $passwordChange['password_confirmacion'] = $passwordChange['password_actual'];

        self::assertArrayHasKey('password_nueva', $this->validator->validate($passwordChange));
    }


    public function testAcceptsAValidTemporaryPassword(): void
    {
        self::assertSame([], $this->validator->validateReset(['password_nueva' => 'Temporal123#']));
    }

    public function testRejectsATemporaryPasswordShorterThan8Characters(): void
    {
        self::assertArrayHasKey('password_nueva', $this->validator->validateReset(['password_nueva' => 'Ab1#']));
    }

    private function validPasswordChange(): array
    {
        return [
            'password_actual' => 'Clave123#',
            'password_nueva' => 'NuevaClave123#',
            'password_confirmacion' => 'NuevaClave123#',
        ];
    }
}