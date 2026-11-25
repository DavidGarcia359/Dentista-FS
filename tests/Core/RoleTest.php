<?php

declare(strict_types=1);

namespace Tests\Core;

use Dental\Core\Role;
use PHPUnit\Framework\TestCase;

final class RoleTest extends TestCase
{
    public function testConstantsAndAllReturnExpectedRoleMap(): void
    {
        $this->assertSame('admin', Role::ADMIN);
        $this->assertSame('dentist', Role::DENTIST);
        $this->assertSame('assistant', Role::ASSISTANT);

        $expected = [
            'admin' => 'Administrador',
            'dentist' => 'Dentista',
            'assistant' => 'Asistente',
        ];

        $this->assertSame($expected, Role::LABELS);
        $this->assertSame($expected, Role::all());
    }

    public function testLabelReturnsSpanishLabelOrFallbackRawValue(): void
    {
        $this->assertSame('Administrador', Role::label(Role::ADMIN));
        $this->assertSame('Dentista', Role::label(Role::DENTIST));
        $this->assertSame('Asistente', Role::label(Role::ASSISTANT));

        $this->assertSame('custom_role', Role::label('custom_role'));
        $this->assertSame('', Role::label(null));
        $this->assertSame('', Role::label(''));
    }
}