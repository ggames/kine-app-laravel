<?php

use App\Providers\AppServiceProvider;

use App\Modulos\Auditoria\Infraestructura\Proveedores\ProveedorAuditoria;
use App\Modulos\Autenticacion\Infraestructura\Proveedores\ProveedorAutenticacion;
use App\Modulos\Health\Infraestructura\Proveedores\ProveedorHealth;
use App\Modulos\ObrasSociales\Infraestructura\Proveedores\ProveedorObraSocial;
use App\Modulos\Profesionales\Infraestructura\Proveedores\ProveedorProfesionales;
use App\Modulos\Recursos\Infraestructura\Proveedores\ProveedorRecursos;
use App\Modulos\Tratamientos\Infraestructura\Proveedores\ProveedorTratamientos;
use App\Modulos\HistoriasClinicas\Infraestructura\Proveedores\ProveedorHistoriasClinicas;
use App\Modulos\Notificaciones\Infraestructura\Proveedores\ProveedorNotificaciones;
use App\Modulos\Privacidad\Infraestructura\Proveedores\ProveedorPrivacidad;
use App\Modulos\Reportes\Infraestructura\Proveedores\ProveedorReportes;
use App\Modulos\Facturacion\Infraestructura\Proveedores\ProveedorFacturacion;
use App\Modulos\Usuarios\Infraestructura\Proveedores\ProveedorUsuarios;

return [
    AppServiceProvider::class,
    ProveedorHealth::class,
    ProveedorObraSocial::class,
    ProveedorProfesionales::class,
    ProveedorRecursos::class,
    ProveedorTratamientos::class,
    ProveedorHistoriasClinicas::class,
    ProveedorNotificaciones::class,
    ProveedorPrivacidad::class,
    ProveedorReportes::class,
    ProveedorFacturacion::class,
    ProveedorUsuarios::class,
    ProveedorAuditoria::class,
    ProveedorAutenticacion::class,
];
