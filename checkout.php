<?php
/**
 * NicaFood ERP - Checkout / Finalizar Pedido
 * Archivo: checkout.php (Versión Final Completa)
 */

session_start();
require_once 'config/database.php';

$db = getDB();

// Obtener empleados activos
$empleados = $db->query("
    SELECT e.id_empleado, p.primer_nombre, p.Apellidos, c.nombre as cargo 
    FROM empleado e 
    INNER JOIN persona p ON e.id_persona = p.id_persona 
    INNER JOIN cargo c ON e.id_cargo = c.id_cargo 
    WHERE e.estado = 'Activo' 
    ORDER BY p.primer_nombre, p.Apellidos
")->fetchAll();

// Obtener zonas de envío
$zonas_envio = $db->query("
    SELECT id_tarifa, nombre_zona, costo_envio 
    FROM tarifa_zona 
    WHERE activo = 1 
    ORDER BY nombre_zona
")->fetchAll();

// Obtener países
$paises = $db->query("SELECT id_pais, nombre, telefono_codigo FROM pais WHERE activo = 1 ORDER BY nombre ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finalizar Pedido - NicaFood ERP</title>
    
    <!-- CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    
    <style>
        :root { --primary: #0b3185; --primary-dark: #082566; --success: #10b981; --warning: #f59e0b; --danger: #ef4444; --light: #f8f9fa; --dark: #1e293b; --shadow: 0 4px 20px rgba(0,0,0,0.08); --radius: 12px; }
        body { background: var(--light); font-family: 'Segoe UI', system-ui, sans-serif; color: var(--dark); line-height: 1.6; }
        .required::after { content: " *"; color: var(--danger); font-weight: 600; }
        .section-card { border: none; border-radius: var(--radius); box-shadow: var(--shadow); margin-bottom: 24px; overflow: hidden; }
        .section-header { background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%); color: white; padding: 16px 20px; }
        .section-header i { margin-right: 8px; }
        .form-label { font-weight: 500; font-size: 0.9rem; margin-bottom: 6px; }
        .form-control, .form-select { border-radius: 8px; border: 1px solid #d1d5db; padding: 10px 14px; }
        .form-control:focus, .form-select:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(11,49,133,0.1); }
        .btn-success { background: linear-gradient(135deg, var(--success), #059669); border: none; padding: 12px 24px; border-radius: 50px; font-weight: 600; }
        .cart-summary { background: white; border-radius: var(--radius); padding: 20px; box-shadow: var(--shadow); margin-bottom: 24px; }
        .cart-item { display: flex; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid #f1f5f9; }
        .cart-item:last-child { border-bottom: none; }
        .cart-total { background: #f8fafc; border-radius: 10px; padding: 16px; margin-top: 16px; display: flex; justify-content: space-between; align-items: center; font-size: 1.2rem; }
        .cart-total strong { color: var(--primary); font-size: 1.4rem; }
        #seccionEnvio { display: none; background: #fff3cd; border-radius: 10px; padding: 20px; margin-top: 16px; border-left: 5px solid var(--warning); }
        #seccionEnvio.active { display: block; animation: slideDown 0.3s ease; }
        @keyframes slideDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .card-identidad { background: #f8fafc; border-left: 5px solid #8b5cf6; }
    </style>
</head>
<body>

<nav class="navbar navbar-dark bg-dark mb-4 sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php"><i class="fas fa-utensils me-2"></i>NicaFood ERP</a>
        <a href="index.php" class="btn btn-outline-light btn-sm"><i class="fas fa-arrow-left me-1"></i>Volver al Menú</a>
    </div>
</nav>

<div class="container py-3">
    <h2 class="mb-4 fw-bold"><i class="fas fa-credit-card me-2 text-primary"></i>Finalizar Pedido</h2>
    
    <!-- Resumen del Pedido -->
    <div class="cart-summary">
        <h5 class="mb-3 fw-bold"><i class="fas fa-shopping-cart me-2"></i>Resumen del Pedido</h5>
        <div id="resumen-pedido"><p class="text-muted text-center py-3">Cargando productos...</p></div>
        <div class="cart-total">
            <span>Total a Pagar:</span>
            <strong id="total-pagar">C$0.00</strong>
        </div>
    </div>
    
    <form id="formCheckout" novalidate>
        
        <!-- DATOS PERSONALES -->
        <div class="card section-card">
            <div class="section-header"><h5 class="mb-0"><i class="fas fa-id-card"></i>Datos Personales del Cliente</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    <!-- Tipo de Persona (SIN CAMBIOS - Nacional/Extranjero) -->
                    <div class="col-md-3">
                        <label class="form-label required">Tipo de Persona</label>
                        <select class="form-select" name="persona[tipo_persona]" required>
                            <option value="Nacional" selected>Nacional</option>
                            <option value="Extranjero">Extranjero</option>
                        </select>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label required">Tipo de Identificación</label>
                        <select class="form-select" name="persona[tipo_identificacion]" required>
                            <option value="Cedula" selected>Cédula</option>
                            <option value="Pasaporte">Pasaporte</option>
                            <option value="RUC">RUC</option>
                            <option value="DNI">DNI</option>
                        </select>
                    </div>
                    
                    <div class="col-md-5">
                        <label class="form-label required">Número de Identificación</label>
                        <input type="text" class="form-control" name="persona[numero_identificacion]" required placeholder="001-010595-1000A">
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label required">Método de Pago</label>
                        <select class="form-select" name="persona[metodo_pago_preferido]" required>
                            <option value="Efectivo" selected>Efectivo</option>
                            <option value="Tarjeta">Tarjeta</option>
                            <option value="Transferencia">Transferencia</option>
                        </select>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label required">Primer Nombre</label>
                        <input type="text" class="form-control" name="persona[primer_nombre]" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Segundo Nombre</label>
                        <input type="text" class="form-control" name="persona[segundo_nombre]">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label required">Apellidos</label>
                        <input type="text" class="form-control" name="persona[Apellidos]" required>
                    </div>
                    
                    <div class="col-md-3">
                        <label class="form-label">Fecha de Nacimiento</label>
                        <input type="date" class="form-control" name="persona[fecha_nacimiento]" max="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Sexo</label>
                        <select class="form-select" name="persona[sexo]">
                            <option value="">Seleccionar</option>
                            <option value="Masculino">Masculino</option>
                            <option value="Femenino">Femenino</option>
                        </select>
                        <small class="text-muted">Registro administrativo</small>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" name="persona[email]" placeholder="correo@ejemplo.com">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">Teléfono</label>
                        <input type="tel" class="form-control" name="persona[telefono_principal]" required placeholder="+505 8888-9999">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Teléfono Emergencia</label>
                        <input type="tel" class="form-control" name="persona[telefono_emergencia]" placeholder="+505 8888-9999">
                    </div>
                    
                    <div class="col-12">
                        <label class="form-label required">Dirección</label>
                        <textarea class="form-control" name="persona[direccion]" rows="2" required placeholder="Dirección completa"></textarea>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label">Ciudad</label>
                        <input type="text" class="form-control" name="persona[ciudad]" value="Managua">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Departamento</label>
                        <input type="text" class="form-control" name="persona[departamento_estado]" value="Managua">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">País</label>
                        <select class="form-select" name="persona[id_pais]" required>
                            <option value="">Seleccionar...</option>
                            <?php foreach ($paises as $pais): ?>
                            <option value="<?= $pais['id_pais'] ?>" <?= $pais['nombre'] === 'Nicaragua' ? 'selected' : '' ?>><?= htmlspecialchars($pais['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- IDENTIDAD Y GÉNERO (OPCIONAL) -->
        <div class="card section-card card-identidad">
            <div class="section-header" style="background: linear-gradient(135deg, #8b5cf6, #7c3aed);">
                <h5 class="mb-0"><i class="fas fa-venus-mars"></i>Identidad y Género <small class="text-muted fw-normal">(Opcional y confidencial)</small></h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Identidad de Género</label>
                        <select class="form-select" name="persona[genero]">
                            <option value="">Prefiero no decir</option>
                            <option value="Hombre">Hombre</option>
                            <option value="Mujer">Mujer</option>
                            <option value="No_Binario">No binario</option>
                            <option value="Otro">Otra identidad</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Orientación Sexual</label>
                        <select class="form-select" name="persona[orientacion_sexual]">
                            <option value="">Prefiero no decir</option>
                            <option value="Heterosexual">Heterosexual</option>
                            <option value="Homosexual">Homosexual</option>
                            <option value="Bisexual">Bisexual</option>
                            <option value="Otro">Otra orientación</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Pronombres Preferidos</label>
                        <select class="form-select" name="persona[pronombres_preferidos]">
                            <option value="">No especificar</option>
                            <option value="El">Él</option>
                            <option value="Ella">Ella</option>
                            <option value="Elle">Elle</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="consentimiento" name="persona[consentimiento_datos_sensibles]" value="1">
                            <label class="form-check-label" for="consentimiento">
                                <strong>Consentimiento de datos sensibles</strong><br>
                                <small class="text-muted">Autorizo el registro bajo estricta confidencialidad.</small>
                            </label>
                        </div>
                        <input type="hidden" name="persona[fecha_consentimiento]" value="<?= date('Y-m-d H:i:s') ?>">
                    </div>
                </div>
            </div>
        </div>
        
        <!-- EMPLEADO QUE DESPACHA -->
        <div class="card section-card">
            <div class="section-header" style="background: linear-gradient(135deg, #059669, #047857);">
                <h5 class="mb-0"><i class="fas fa-user-tie"></i>Empleado que Despacha</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label required">Empleado Responsable</label>
                        <select class="form-select" name="id_empleado_despacha" required>
                            <option value="">Seleccionar...</option>
                            <?php foreach ($empleados as $emp): ?>
                            <option value="<?= $emp['id_empleado'] ?>"><?= htmlspecialchars($emp['primer_nombre'] . ' ' . $emp['Apellidos'] . ' - ' . $emp['cargo']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- ENVÍO -->
        <div class="card section-card">
            <div class="section-header" style="background: linear-gradient(135deg, var(--warning), #d97706);">
                <h5 class="mb-0"><i class="fas fa-shipping-fast"></i>Información de Envío</h5>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="tieneEnvio" name="tiene_envio" value="1">
                        <label class="form-check-label fw-bold" for="tieneEnvio">¿Requiere envío a domicilio?</label>
                    </div>
                </div>
                <div id="seccionEnvio">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Zona de Entrega</label>
                            <select class="form-select" name="envio[id_tarifa_zona]" id="zonaEntrega">
                                <option value="">Seleccionar...</option>
                                <?php foreach ($zonas_envio as $zona): ?>
                                <option value="<?= $zona['id_tarifa'] ?>" data-costo="<?= $zona['costo_envio'] ?>">
                                    <?= htmlspecialchars($zona['nombre_zona']) ?> - C$<?= number_format($zona['costo_envio'], 2) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label required">Dirección de Entrega</label>
                            <textarea class="form-control" name="envio[direccion_entrega]" rows="2" placeholder="Referencias, color de casa, puntos cercanos..."></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Costo de Envío</label>
                            <input type="number" step="0.01" class="form-control" name="envio[costo_envio]" value="0.00" readonly id="costoEnvioInput">
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- DESCUENTO Y EMAIL -->
        <div class="card section-card border-0 shadow-sm mb-4">
            <div class="card-body">
                <div class="row g-3 align-items-center">
                    <div class="col-md-4">
                        <label class="form-label">Descuento (C$)</label>
                        <input type="number" step="0.01" class="form-control" name="descuento" value="0.00" min="0" id="descuentoInput">
                        <small class="text-muted">Aplicar descuento al total</small>
                    </div>
                    <div class="col-md-8">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" id="enviarEmail" name="enviar_factura_email" value="1" checked>
                            <label class="form-check-label fw-bold" for="enviarEmail">
                                <i class="fas fa-envelope me-2"></i>Enviar factura a mi correo electrónico
                            </label>
                        </div>
                        <small class="text-muted">Recibirás una copia de tu factura con todos los detalles</small>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- BOTONES -->
        <div class="d-flex justify-content-end gap-3 pb-5">
            <a href="index.php" class="btn btn-secondary"><i class="fas fa-times me-2"></i>Cancelar</a>
            <button type="submit" class="btn btn-success btn-lg" id="btnSubmit"><i class="fas fa-check-circle me-2"></i>Confirmar Pedido</button>
        </div>
    </form>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
let carrito = JSON.parse(localStorage.getItem('nicafood_cart')) || [];

function mostrarResumen() {
    const container = document.getElementById('resumen-pedido');
    const totalEl = document.getElementById('total-pagar');
    
    if (!carrito.length) { 
        container.innerHTML = '<p class="text-muted text-center py-3">Carrito vacío. <a href="index.php">Ir al menú</a></p>'; 
        totalEl.textContent = 'C$0.00'; 
        document.getElementById('btnSubmit').disabled = true; 
        return; 
    }
    
    let html = '', subtotal = 0;
    carrito.forEach(item => { 
        const sub = item.precio * item.cantidad; 
        subtotal += sub; 
        html += `<div class="cart-item"><div><strong>${item.nombre}</strong><br><small class="text-muted">${item.cantidad} x C$${item.precio.toFixed(2)}</small></div><div class="fw-bold">C$${sub.toFixed(2)}</div></div>`; 
    });
    
    const tieneEnvio = document.getElementById('tieneEnvio').checked;
    const costoEnvio = tieneEnvio ? (parseFloat(document.getElementById('costoEnvioInput').value) || 0) : 0;
    const descuento = parseFloat(document.getElementById('descuentoInput').value) || 0;
    
    const impuesto = subtotal * 0.15;
    const totalConImpuesto = subtotal + impuesto;
    const totalFinal = totalConImpuesto + costoEnvio - descuento;
    
    html += `<div class="cart-item mt-3 pt-3 border-top border-2"><div><strong>Subtotal Productos</strong></div><strong>C$${subtotal.toFixed(2)}</strong></div>`;
    html += `<div class="cart-item"><div>IVA (15%)</div><div>C$${impuesto.toFixed(2)}</div></div>`;
    
    if (costoEnvio > 0) {
        html += `<div class="cart-item text-warning"><div><i class="fas fa-truck me-1"></i> Envío a domicilio</div><div class="fw-bold">C$${costoEnvio.toFixed(2)}</div></div>`;
    }
    
    if (descuento > 0) {
        html += `<div class="cart-item text-success"><div><i class="fas fa-tag me-1"></i> Descuento</div><div>- C$${descuento.toFixed(2)}</div></div>`;
    }
    
    container.innerHTML = html;
    totalEl.textContent = 'C$' + totalFinal.toFixed(2);
    document.getElementById('btnSubmit').disabled = false;
}

// Actualizar totales cuando cambien inputs
document.getElementById('tieneEnvio')?.addEventListener('change', function() {
    const seccion = document.getElementById('seccionEnvio');
    const costoInput = document.getElementById('costoEnvioInput');
    if (this.checked) { 
        seccion.classList.add('active'); 
        const zona = document.getElementById('zonaEntrega');
        if(zona.value && zona.options[zona.selectedIndex].dataset.costo) {
            costoInput.value = zona.options[zona.selectedIndex].dataset.costo;
        } else {
            costoInput.value = '0.00';
        }
    } else { 
        seccion.classList.remove('active'); 
        costoInput.value = '0.00'; 
    }
    mostrarResumen();
});

document.getElementById('zonaEntrega')?.addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    if (opt?.dataset.costo) {
        document.getElementById('costoEnvioInput').value = opt.dataset.costo;
        mostrarResumen();
    }
});

document.getElementById('descuentoInput')?.addEventListener('input', mostrarResumen);

function validarFormulario() {
    const form = document.getElementById('formCheckout');
    if (!form.checkValidity()) { 
        form.reportValidity(); 
        Swal.fire({ toast: true, position: 'top-end', icon: 'warning', title: 'Campos incompletos', showConfirmButton: false, timer: 3000 });
        return false; 
    }
    if (!carrito.length) { 
        Swal.fire({ icon: 'warning', title: 'Carrito vacío', text: 'Agrega productos antes de continuar' });
        return false; 
    }
    if (document.getElementById('tieneEnvio').checked && !document.querySelector('textarea[name="envio[direccion_entrega]"]')?.value.trim()) { 
        Swal.fire({ icon: 'warning', title: 'Dirección requerida', text: 'Ingrese la dirección exacta de entrega' });
        return false; 
    }
    return true;
}

document.getElementById('formCheckout')?.addEventListener('submit', async function(e) {
    e.preventDefault();
    if (!validarFormulario()) return;
    
    const btn = document.getElementById('btnSubmit');
    const original = btn.innerHTML;
    btn.disabled = true; 
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Procesando...';
    
    try {
        const formData = new FormData(this);
        const data = { 
            persona: {}, 
            items: carrito, 
            id_empleado_despacha: formData.get('id_empleado_despacha'), 
            tiene_envio: document.getElementById('tieneEnvio').checked 
        };
        
        data.descuento = parseFloat(formData.get('descuento')) || 0;
        data.enviar_factura_email = formData.get('enviar_factura_email') ? 1 : 0;
        
        if (data.tiene_envio) {
            data.envio = {
                costo_envio: parseFloat(formData.get('envio[costo_envio]')) || 0,
                id_tarifa_zona: formData.get('envio[id_tarifa_zona]'),
                direccion_entrega: formData.get('envio[direccion_entrega]')
            };
        }
        
        for (let [key, value] of formData.entries()) {
            if (key.startsWith('persona[')) { 
                const m = key.match(/persona\[(\w+)\]/); 
                if (m) data.persona[m[1]] = value; 
            }
        }
        
        // 1. Guardar pedido en BD (PHP)
        const res = await fetch('api/procesar_pedido_completo.php', { 
            method: 'POST', 
            headers: {'Content-Type':'application/json'}, 
            body: JSON.stringify(data) 
        });
        const result = await res.json();
        
        if (result.success) { 
            // 2. ENVIAR EMAIL USANDO API PYTHON (si está marcado)
            let emailEnviado = false;
            let emailError = '';
            
        // Busca esta parte donde se llama a la API Python
        if (data.enviar_factura_email && data.persona.email) {
            try {
                console.log('Enviando email para factura:', result.data);

                const emailResponse = await fetch('http://localhost:5001/enviar-factura', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        id_factura: result.data.id_factura || result.data.numero_factura,  // ← Usa el ID numérico
                        email: data.persona.email
                    })
            });
                    
                    const emailResult = await emailResponse.json();
                    emailEnviado = emailResult.success;
                    if (!emailEnviado) {
                        emailError = emailResult.message || 'Error al enviar';
                    }
                } catch (emailErr) {
                    emailError = 'No se pudo conectar con el servidor de email. Asegúrate de que Python esté corriendo.';
                    console.error('Error email:', emailErr);
                }
            }
            
            // Mostrar mensaje con SweetAlert2
            let htmlMsg = `
                <div class="text-start">
                    <p><strong>📄 Factura:</strong> ${result.data.numero_factura}</p>
                    <p><strong>👤 Cliente:</strong> ${result.data.codigo_cliente}</p>
                    <p><strong>💰 Total:</strong> C$${result.data.total.toFixed(2)}</p>
                    <hr>
            `;
            
            if (emailEnviado) {
                htmlMsg += `<p class="text-success"><i class="fas fa-check-circle me-2"></i>✅ Factura enviada a: <strong>${data.persona.email}</strong></p>`;
            } else if (data.enviar_factura_email && data.persona.email) {
                htmlMsg += `<p class="text-warning"><i class="fas fa-exclamation-triangle me-2"></i>⚠️ ${emailError}</p>`;
            } else {
                htmlMsg += `<p class="text-muted"><i class="fas fa-info-circle me-2"></i>ℹ️ Correo no enviado</p>`;
            }
            
            htmlMsg += `</div>`;
            
            await Swal.fire({
                icon: 'success',
                title: '¡Pedido Registrado!',
                html: htmlMsg,
                confirmButtonText: 'Aceptar',
                confirmButtonColor: '#10b981',
                width: 500
            });
            
            localStorage.removeItem('nicafood_cart'); 
            window.location.href = 'index.php';
        } else { 
            Swal.fire({ icon: 'error', title: 'Error', text: result.message });
            btn.disabled = false; 
            btn.innerHTML = original; 
        }
    } catch(err) { 
        console.error(err); 
        Swal.fire({ icon: 'error', title: 'Error', text: 'Error de conexión: ' + err.message });
        btn.disabled = false; 
        btn.innerHTML = original; 
    }
});

document.addEventListener('DOMContentLoaded', () => { mostrarResumen(); });
</script>
</body>
</html>