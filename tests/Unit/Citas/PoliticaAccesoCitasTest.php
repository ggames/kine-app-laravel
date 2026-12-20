<?php

namespace Tests\Unit\Citas;

use App\Modulos\Citas\Aplicacion\PoliticaAccesoCitas;
use App\Modulos\Usuarios\Dominio\Valores\UsuarioAutenticado;
use PHPUnit\Framework\TestCase;

class PoliticaAccesoCitasTest extends TestCase
{
    public function test_detecta_roles_admin_y_staff(): void
    {
        $politica = new PoliticaAccesoCitas();
        $admin = new UsuarioAutenticado('u1', 'a@test.com', null, 'ADMIN', ['ADMIN'], 0);
        $staff = new UsuarioAutenticado('u2', 's@test.com', 'c1', 'STAFF', ['STAFF'], 0);
        $patient = new UsuarioAutenticado('u3', 'p@test.com', 'c1', 'PATIENT', ['PATIENT'], 0);

        $this->assertTrue($politica->esAdmin($admin));
        $this->assertFalse($politica->esAdmin($staff));
        $this->assertTrue($politica->esStaff($admin));
        $this->assertTrue($politica->esStaff($staff));
        $this->assertFalse($politica->esStaff($patient));
    }
}
