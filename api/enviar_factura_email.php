<?php
/**
 * NicaFood ERP - Enviar Factura por Email
 * Archivo: api/enviar_factura_email.php
 * 
 * Este archivo contiene la función que genera el HTML del correo
 * y lo envía al cliente usando la función mail() de PHP.
 */

// Función para enviar el correo
// Se llama desde procesar_pedido_completo.php
function enviarFacturaEmail($id_factura, $email_cliente, $datos_extra = []) {
    try {
        // Necesitamos conexión a la BD para obtener los detalles de la factura
        require_once '../config/database.php'; 
        $db = getDB();

        // 1. Obtener datos de la factura y productos
        $stmt = $db->prepare("
            SELECT 
                fc.numero_factura, 
                fc.fecha_emision, 
                fc.total_neto, 
                fc.total_impuesto, 
                fc.total_pagar, 
                fc.descuento,
                p.primer_nombre, 
                p.segundo_nombre, 
                p.Apellidos, 
                p.email, 
                p.telefono_principal,
                p.direccion, 
                p.ciudad,
                e.primer_nombre as vendedor_nombre, 
                e.Apellidos as vendedor_apellido,
                GROUP_CONCAT(
                    CONCAT(fd.nombre_producto, ' (', fd.cantidad, ') = C$', FORMAT(fd.subtotal, 2)) 
                    SEPARATOR '<br>'
                ) as productos_detalle
            FROM factura_cabecera fc
            INNER JOIN cliente c ON fc.id_cliente = c.id_cliente
            INNER JOIN persona p ON c.id_persona = p.id_persona
            INNER JOIN empleado e ON fc.id_empleado = e.id_empleado
            LEFT JOIN factura_detalle fd ON fc.id_factura = fd.id_factura
            WHERE fc.id_factura = ?
            GROUP BY fc.id_factura
        ");
        
        $stmt->execute([$id_factura]);
        $factura = $stmt->fetch();
        
        if (!$factura) {
            return "Error: Factura no encontrada con ID " . $id_factura;
        }

        // 2. Formatear datos para el HTML
        $fecha = date('d/m/Y H:i', strtotime($factura['fecha_emision']));
        $cliente_nombre = htmlspecialchars($factura['primer_nombre'] . ' ' . ($factura['segundo_nombre'] ?? '') . ' ' . $factura['Apellidos']);
        $vendedor = htmlspecialchars($factura['vendedor_nombre'] . ' ' . $factura['vendedor_apellido']);
        
        // 3. Generar HTML del correo (Diseño profesional)
        $html = '
        <!DOCTYPE html>
        <html lang="es">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Factura ' . htmlspecialchars($factura['numero_factura']) . '</title>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; background-color: #f4f4f4; margin: 0; padding: 20px; }
                .container { max-width: 600px; margin: 0 auto; background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
                .header { text-align: center; border-bottom: 2px solid #0b3185; padding-bottom: 15px; margin-bottom: 20px; }
                .header h1 { margin: 0; color: #0b3185; font-size: 24px; }
                .header p { margin: 5px 0 0; color: #666; }
                .info-section { margin-bottom: 20px; }
                .info-section h3 { color: #0b3185; border-bottom: 1px solid #ddd; padding-bottom: 5px; font-size: 18px; }
                .info-row { display: flex; justify-content: space-between; margin-bottom: 5px; }
                .info-label { font-weight: bold; color: #555; }
                .table-products { width: 100%; border-collapse: collapse; margin-top: 10px; }
                .table-products th { background-color: #0b3185; color: white; padding: 8px; text-align: left; }
                .table-products td { padding: 8px; border-bottom: 1px solid #ddd; }
                .totals { margin-top: 20px; text-align: right; }
                .total-row { font-size: 18px; font-weight: bold; color: #0b3185; margin-top: 10px; }
                .footer { text-align: center; margin-top: 30px; font-size: 12px; color: #888; border-top: 1px solid #ddd; padding-top: 10px; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1> NicaFood ERP</h1>
                    <p>¡Gracias por tu compra!</p>
                </div>

                <div class="info-section">
                    <h3>Detalles de la Factura</h3>
                    <div class="info-row">
                        <span class="info-label">Número:</span>
                        <span>' . htmlspecialchars($factura['numero_factura']) . '</span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Fecha:</span>
                        <span>' . $fecha . '</span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Vendedor:</span>
                        <span>' . $vendedor . '</span>
                    </div>
                </div>

                <div class="info-section">
                    <h3>Cliente</h3>
                    <div class="info-row"><span class="info-label">Nombre:</span><span>' . $cliente_nombre . '</span></div>
                    <div class="info-row"><span class="info-label">Teléfono:</span><span>' . htmlspecialchars($factura['telefono_principal']) . '</span></div>
                    <div class="info-row"><span class="info-label">Dirección:</span><span>' . htmlspecialchars($factura['direccion']) . ', ' . htmlspecialchars($factura['ciudad']) . '</span></div>
                </div>

                <div class="info-section">
                    <h3>Productos</h3>
                    <table class="table-products">
                        <thead>
                            <tr>
                                <th>Descripción</th>
                                <th style="text-align: right;">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>' . ($factura['productos_detalle'] ?? 'No hay detalles') . '</td>
                                <td style="text-align: right;"></td>
                            </tr>
                        </tbody>
                    </table>
                    
                    <div class="totals">
                        <div class="info-row"><span class="info-label">Subtotal:</span><span>C$ ' . number_format($factura['total_neto'], 2) . '</span></div>
                        <div class="info-row"><span class="info-label">IVA (15%):</span><span>C$ ' . number_format($factura['total_impuesto'], 2) . '</span></div>';
                        
                        if ($factura['descuento'] > 0) {
                            $html .= '<div class="info-row" style="color: green;"><span class="info-label">Descuento:</span><span>- C$ ' . number_format($factura['descuento'], 2) . '</span></div>';
                        }
                        
                        $html .= '<div class="total-row">TOTAL: C$ ' . number_format($factura['total_pagar'], 2) . '</div>
                    </div>
                </div>

                <div class="footer">
                    <p>Este es un correo automático generado por NicaFood ERP.</p>
                    <p>&copy; ' . date('Y') . ' NicaFood. Todos los derechos reservados.</p>
                </div>
            </div>
        </body>
        </html>';

        // 4. Configurar y enviar el email
        $asunto = "Factura " . $factura['numero_factura'] . " - NicaFood ERP";
        
        // Headers importantes para que se vea como HTML y no texto plano
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/html; charset=UTF-8\r\n";
        $headers .= "From: NicaFood ERP <no-reply@nicafood.com>\r\n";
        $headers .= "Reply-To: soporte@nicafood.com\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion();

        // Intentar enviar
        // ️ IMPORTANTE: En localhost (XAMPP), mail() falla si no está configurado sendmail/php.ini
        $resultado = @mail($email_cliente, $asunto, $html, $headers);

        if ($resultado) {
            return true; // Éxito
        } else {
            // Si falla, retornamos mensaje de error para debug
            return "Error al enviar el email. Revisa la configuración de sendmail en php.ini (smtp_host) o usa un plugin SMTP.";
        }

    } catch (Exception $e) {
        return "Excepción interna: " . $e->getMessage();
    }
}
?>