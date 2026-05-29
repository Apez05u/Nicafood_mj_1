<?php
session_start();
require_once '../config/database.php';
require_once 'enviar_factura_email.php';

header('Content-Type: application/json');

try {
    if (!isset($_SESSION['id_usuario'])) {
        throw new Exception("No autorizado");
    }

    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || empty($input['items'])) {
        throw new Exception("Datos inválidos o carrito vacío");
    }

    $db = getDB();
    $db->beginTransaction();

    $persona = $input['persona'] ?? [];
    $items = $input['items'] ?? [];
    $descuento = floatval($input['descuento'] ?? 0);

    // Validaciones
    if (empty($persona['numero_identificacion'])) throw new Exception("Identificación requerida");
    if (empty($persona['primer_nombre'])) throw new Exception("Nombre requerido");
    if (empty($persona['Apellidos'])) throw new Exception("Apellidos requeridos");
    if (empty($persona['telefono_principal'])) throw new Exception("Teléfono requerido");
    if (empty($persona['direccion'])) throw new Exception("Dirección requerida");

    // ================= 1. BUSCAR O CREAR PERSONA =================
    $id_persona = null;
    
    if (!empty($persona['email'])) {
        $stmt = $db->prepare("SELECT id_persona FROM persona WHERE email = ? LIMIT 1");
        $stmt->execute([$persona['email']]);
        $resultado = $stmt->fetch();
        if ($resultado) $id_persona = $resultado['id_persona'];
    }
    
    if (!$id_persona && !empty($persona['numero_identificacion'])) {
        $stmt = $db->prepare("SELECT id_persona FROM persona WHERE numero_identificacion = ? LIMIT 1");
        $stmt->execute([$persona['numero_identificacion']]);
        $resultado = $stmt->fetch();
        if ($resultado) $id_persona = $resultado['id_persona'];
    }
    
    if (!$id_persona) {
        $stmt = $db->prepare("INSERT INTO persona (
            tipo_persona, tipo_identificacion, numero_identificacion,
            primer_nombre, segundo_nombre, Apellidos, fecha_nacimiento,
            sexo, genero, orientacion_sexual, pronombres_preferidos,
            consentimiento_datos_sensibles, fecha_consentimiento,
            estado_civil, email, telefono_principal, telefono_emergencia,
            direccion, ciudad, departamento_estado, id_pais, Enfermedades, Tipo_sangre,
            fecha_registro, fecha_modificacion
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
        
        $stmt->execute([
            $persona['tipo_persona'] ?? 'Nacional', $persona['tipo_identificacion'] ?? 'Cedula', $persona['numero_identificacion'],
            $persona['primer_nombre'], $persona['segundo_nombre'] ?? null, $persona['Apellidos'],
            !empty($persona['fecha_nacimiento']) ? $persona['fecha_nacimiento'] : null,
            !empty($persona['sexo']) ? $persona['sexo'] : null, !empty($persona['genero']) ? $persona['genero'] : null,
            !empty($persona['orientacion_sexual']) ? $persona['orientacion_sexual'] : null,
            !empty($persona['pronombres_preferidos']) ? $persona['pronombres_preferidos'] : null,
            !empty($persona['consentimiento_datos_sensibles']) ? 1 : 0,
            !empty($persona['fecha_consentimiento']) ? $persona['fecha_consentimiento'] : null,
            $persona['estado_civil'] ?? 'Soltero', !empty($persona['email']) ? $persona['email'] : null,
            $persona['telefono_principal'], !empty($persona['telefono_emergencia']) ? $persona['telefono_emergencia'] : null,
            $persona['direccion'], $persona['ciudad'] ?? 'Managua', $persona['departamento_estado'] ?? 'Managua',
            !empty($persona['id_pais']) ? (int)$persona['id_pais'] : 1,
            !empty($persona['Enfermedades']) ? $persona['Enfermedades'] : null, !empty($persona['Tipo_sangre']) ? $persona['Tipo_sangre'] : null
        ]);
        $id_persona = $db->lastInsertId();
    } else {
        // Actualizar datos si ya existe
        $stmt = $db->prepare("UPDATE persona SET primer_nombre=?, Apellidos=?, telefono_principal=?, email=?, direccion=?, fecha_modificacion=NOW() WHERE id_persona=?");
        $stmt->execute([$persona['primer_nombre'], $persona['Apellidos'], $persona['telefono_principal'], !empty($persona['email'])?$persona['email']:null, $persona['direccion'], $id_persona]);
    }

    // ================= 2. BUSCAR O CREAR CLIENTE =================
    $stmt = $db->prepare("SELECT id_cliente, codigo_cliente FROM cliente WHERE id_persona = ? LIMIT 1");
    $stmt->execute([$id_persona]);
    $cliente_existente = $stmt->fetch();
    
    if ($cliente_existente) {
        $id_cliente = $cliente_existente['id_cliente'];
        $codigo_cliente = $cliente_existente['codigo_cliente'];
    } else {
        $codigo_cliente = 'CLI-' . date('Ymd') . '-' . str_pad($id_persona, 4, '0', STR_PAD_LEFT);
        $stmt = $db->prepare("INSERT INTO cliente (id_persona, codigo_cliente, metodo_pago_preferido, fecha_registro, fecha_modificacion) VALUES (?, ?, ?, NOW(), NOW())");
        $stmt->execute([$id_persona, $codigo_cliente, $persona['metodo_pago_preferido'] ?? 'Efectivo']);
        $id_cliente = $db->lastInsertId();
    }

    // ================= 3. CALCULAR TOTALES =================
    $subtotal = 0;
    foreach ($items as $item) {
        if ($item['tipo'] === 'producto' && !empty($item['id_producto']) && $item['id_producto'] > 0) {
            $subtotal += ($item['precio'] ?? 0) * ($item['cantidad'] ?? 1);
        }
    }
    
    $costo_envio = isset($input['envio']['costo_envio']) ? floatval($input['envio']['costo_envio']) : 0;
    $impuesto = $subtotal * 0.15;
    $total_pagar = $subtotal + $impuesto + $costo_envio - $descuento;
    $numero_factura = 'FAC-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);

    // ================= 4. CREAR FACTURA =================
    $stmt = $db->prepare("INSERT INTO factura_cabecera (numero_factura, id_cliente, id_empleado, id_unidad, total_neto, total_impuesto, descuento, total_pagar, estado, fecha_emision) VALUES (?, ?, ?, 1, ?, ?, ?, ?, 'Pagada', NOW())");
    $stmt->execute([$numero_factura, $id_cliente, $input['id_empleado_despacha'] ?? 1, $subtotal, $impuesto, $descuento, $total_pagar]);
    $id_factura = $db->lastInsertId();

    // ================= 5. DETALLES =================
    $stmt_detalle = $db->prepare("INSERT INTO factura_detalle (id_factura, id_producto, cantidad, precio_u, subtotal) VALUES (?, ?, ?, ?, ?)");
    foreach ($items as $item) {
        if ($item['tipo'] === 'producto' && !empty($item['id_producto']) && $item['id_producto'] > 0) {
            $check = $db->prepare("SELECT id_producto, precio_venta, activo FROM producto WHERE id_producto = ?");
            $check->execute([$item['id_producto']]);
            $producto = $check->fetch();
            if ($producto && $producto['activo'] == 1) {
                $precio = $item['precio'] ?? $producto['precio_venta'] ?? 0;
                $stmt_detalle->execute([$id_factura, $item['id_producto'], $item['cantidad'] ?? 1, $precio, $precio * ($item['cantidad'] ?? 1)]);
            }
        }
    }

    $db->commit();

    // ================= 6. ENVIAR EMAIL =================
    $email_enviado = false;
    $email_error = '';
    $email_status = 'skipped'; // skipped, sent, failed

    if (!empty($persona['email']) && isset($input['enviar_factura_email']) && $input['enviar_factura_email'] == 1) {
        $email_status = 'attempting';
        $email_result = enviarFacturaEmail($id_factura, $persona['email'], ['descuento' => $descuento]);
        
        if ($email_result === true) {
            $email_enviado = true;
            $email_status = 'sent';
        } else {
            $email_enviado = false;
            $email_status = 'failed';
            $email_error = $email_result; // Capturamos el mensaje de error
        }
    }
        echo json_encode([
            'success' => true,
            'message' => 'Pedido registrado correctamente',
            'data' => [
                'id_factura' => $id_factura,  // ← AGREGA ESTO
                'numero_factura' => $numero_factura,
                'codigo_cliente' => $codigo_cliente,
                'total' => $total_pagar,
                'email_enviado' => false
            ]
        ]);

} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log("❌ Error en procesar_pedido: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>