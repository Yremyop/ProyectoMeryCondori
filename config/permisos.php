<?php

/**
 * Matriz de permisos: permiso => roles que lo tienen.
 * Se convierte en Gates (AppServiceProvider), se exige en rutas con el middleware "permiso:<permiso>"
 * y se consulta en vistas con @can('<permiso>').
 *
 * Roles activos: Administrador y Vendedor. Para habilitar otro rol (p. ej. Almacenero) hay que:
 * agregarlo a Usuario::ROLES, añadirlo a los permisos que corresponda aquí y crear sus cuentas.
 * Nota: el descuento de stock al vender y el alta de productos personalizados al registrar un pedido
 * son efectos de backend: no pasan por estos permisos.
 */

return [
    'dashboard.ver' => ['Administrador', 'Vendedor'],
    'buscar.ver' => ['Administrador', 'Vendedor'],

    'catalogo.ver' => ['Administrador', 'Vendedor'],
    'catalogo.registrar' => ['Administrador'],
    'catalogo.editar' => ['Administrador'],   // incluye desactivar productos

    'clientes.ver' => ['Administrador', 'Vendedor'],
    'clientes.registrar' => ['Vendedor'],
    'clientes.editar' => ['Vendedor'], // incluye eliminar

    'inventario.ver' => ['Administrador', 'Vendedor'],
    'inventario.registrar' => ['Administrador'], // ingresos de producción
    'inventario.editar' => ['Administrador'],    // ajuste de stock y precio

    'pedidos.ver' => ['Administrador', 'Vendedor'],
    'pedidos.registrar' => ['Vendedor'],
    'pedidos.editar' => ['Vendedor'],    // cambiar estado (solo definidos) y cancelar
    'pedidos.aprobar' => ['Administrador'], // aprueba, rechaza y entrega los pedidos personalizados

    'ventas.ver' => ['Administrador', 'Vendedor'],
    'ventas.registrar' => ['Vendedor'],
    'ventas.editar' => ['Vendedor'],     // incluye solicitar la anulación
    'ventas.anular' => ['Administrador'], // aprueba o rechaza las solicitudes de anulación

    'reportes.ver' => ['Administrador'],

    'usuarios.ver' => ['Administrador'],
    'usuarios.registrar' => ['Administrador'],
    'usuarios.editar' => ['Administrador'],
];
