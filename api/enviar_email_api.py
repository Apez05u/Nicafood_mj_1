from flask import Flask, request, jsonify
from flask_cors import CORS
import smtplib
from email.mime.text import MIMEText
from email.mime.multipart import MIMEMultipart
import mysql.connector
from datetime import datetime
import traceback

app = Flask(__name__)
CORS(app)

# ================= CONFIGURACIÓN DEL CORREO =================
EMAIL_CONFIG = {
    'smtp_server': 'smtp.gmail.com',
    'smtp_port': 587,
    'email': 'apexl70m2@gmail.com',
    'password': 'opkt zzix jdxc vzel'
}

# ================= CONFIGURACIÓN DE LA BASE DE DATOS =================
DB_CONFIG = {
    'host': 'localhost',
    'user': 'root',
    'password': '',
    'database': 'nicafood_erp'
}

# ================= ENDPOINT DE PRUEBA =================
@app.route('/test', methods=['GET'])
def test():
    return jsonify({
        'status': 'ok',
        'message': 'Servidor de Email funcionando correctamente 🚀',
        'timestamp': datetime.now().isoformat()
    })

# ================= ENDPOINT PRINCIPAL =================
@app.route('/enviar-factura', methods=['POST'])
def enviar_factura():
    print("\n" + "="*60)
    print("📧 ENVIANDO EMAIL DE FACTURA")
    print("="*60)
    
    try:
        data = request.json
        id_factura = data.get('id_factura')
        email_cliente = data.get('email')
        
        print(f"\n📋 Datos recibidos:")
        print(f"   • ID Factura: {id_factura}")
        print(f"   • Email: {email_cliente}")
        
        if not id_factura or not email_cliente:
            print("   ❌ Faltan datos requeridos")
            return jsonify({
                'success': False,
                'message': 'Faltan datos: id_factura y email son requeridos'
            }), 400
        
        # ================= CONEXIÓN A MYSQL =================
        print(f"\n🗄️  Conectando a MySQL...")
        try:
            conn = mysql.connector.connect(**DB_CONFIG)
            print(f"   ✅ Conexión exitosa")
            
            cursor = conn.cursor(dictionary=True)
            
            # ✅ CONSULTA CORREGIDA - Todos los JOINs necesarios
            query = """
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
                    pv.primer_nombre as vendedor_nombre, 
                    pv.Apellidos as vendedor_apellido,
                    GROUP_CONCAT(
                        CONCAT(pr.nombre, ' x', fd.cantidad, ' = C$', FORMAT(fd.subtotal, 2)) 
                        SEPARATOR '\n'
                    ) as productos_detalle
                FROM factura_cabecera fc
                INNER JOIN cliente c ON fc.id_cliente = c.id_cliente
                INNER JOIN persona p ON c.id_persona = p.id_persona
                INNER JOIN empleado e ON fc.id_empleado = e.id_empleado
                INNER JOIN persona pv ON e.id_persona = pv.id_persona
                LEFT JOIN factura_detalle fd ON fc.id_factura = fd.id_factura
                LEFT JOIN producto pr ON fd.id_producto = pr.id_producto
                WHERE fc.id_factura = %s
                GROUP BY fc.id_factura
            """
            
            print(f"   🔍 Buscando factura: {id_factura}")
            cursor.execute(query, (id_factura,))
            factura = cursor.fetchone()
            cursor.close()
            conn.close()
            
            if not factura:
                print(f"   ❌ Factura NO encontrada en la BD")
                return jsonify({
                    'success': False,
                    'message': f'Factura {id_factura} no encontrada en la base de datos'
                }), 404
            
            print(f"   ✅ Factura encontrada: {factura['numero_factura']}")
            print(f"   💰 Total: C$ {float(factura['total_pagar']):.2f}")
            print(f"   📦 Productos:\n{factura['productos_detalle']}")
            
        except mysql.connector.Error as db_err:
            print(f"   ❌ Error de base de datos: {db_err}")
            return jsonify({
                'success': False,
                'message': f'Error de base de datos: {str(db_err)}'
            }), 500
        
        # ================= CREAR HTML =================
        print(f"\n🎨 Generando HTML del email...")
        
        # Formatear fecha
        try:
            fecha = datetime.strptime(str(factura['fecha_emision']), '%Y-%m-%d %H:%M:%S').strftime('%d/%m/%Y %H:%M')
        except:
            fecha = datetime.now().strftime('%d/%m/%Y %H:%M')
        
        # ✅ Construir nombre del cliente SIN DUPLICAR
        partes_nombre = []
        if factura['primer_nombre']:
            partes_nombre.append(factura['primer_nombre'].strip())
        
        if factura['segundo_nombre'] and factura['segundo_nombre'].strip():
            segundo = factura['segundo_nombre'].strip()
            primero = factura['primer_nombre'].strip() if factura['primer_nombre'] else ''
            # Solo agregar si es diferente al primero
            if segundo.lower() != primero.lower():
                partes_nombre.append(segundo)
        
        if factura['Apellidos']:
            partes_nombre.append(factura['Apellidos'].strip())
        
        cliente_nombre = ' '.join(partes_nombre).strip()
        
        # Nombre del vendedor
        vendedor_nombre = ""
        if factura['vendedor_nombre'] or factura['vendedor_apellido']:
            vendedor_parts = []
            if factura['vendedor_nombre']:
                vendedor_parts.append(factura['vendedor_nombre'].strip())
            if factura['vendedor_apellido']:
                vendedor_parts.append(factura['vendedor_apellido'].strip())
            vendedor_nombre = ' '.join(vendedor_parts).strip()
        
        # Productos (convertir \n a <br>)
        productos_html = factura['productos_detalle'] or 'Sin productos'
        productos_html = productos_html.replace('\n', '<br>')
        
        # Descuento
        descuento = float(factura['descuento']) if factura['descuento'] else 0
        
        # Generar HTML completo
        html = f"""
        <!DOCTYPE html>
        <html lang="es">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <style>
                body {{
                    font-family: 'Segoe UI', Arial, sans-serif;
                    background: #f4f4f4;
                    margin: 0;
                    padding: 20px;
                    line-height: 1.6;
                }}
                .container {{
                    max-width: 650px;
                    margin: 0 auto;
                    background: #ffffff;
                    padding: 40px;
                    border-radius: 12px;
                    box-shadow: 0 4px 20px rgba(0,0,0,0.1);
                }}
                .header {{
                    background: linear-gradient(135deg, #0b3185 0%, #06225e 100%);
                    color: #ffffff;
                    padding: 35px;
                    margin: -40px -40px 30px -40px;
                    border-radius: 12px 12px 0 0;
                    text-align: center;
                }}
                .header h1 {{
                    margin: 0;
                    font-size: 32px;
                    font-weight: 700;
                }}
                .header p {{
                    margin: 10px 0 0 0;
                    font-size: 16px;
                    opacity: 0.95;
                }}
                .info-box {{
                    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
                    padding: 25px;
                    border-radius: 10px;
                    margin-bottom: 25px;
                    border-left: 5px solid #0b3185;
                }}
                .info-box h3 {{
                    margin-top: 0;
                    color: #0b3185;
                    font-size: 20px;
                    border-bottom: 2px solid #0b3185;
                    padding-bottom: 10px;
                }}
                .detalle-row {{
                    display: flex;
                    justify-content: space-between;
                    padding: 10px 0;
                    border-bottom: 1px solid #dee2e6;
                }}
                .detalle-row:last-child {{
                    border-bottom: none;
                }}
                .detalle-label {{
                    font-weight: 600;
                    color: #495057;
                }}
                .detalle-value {{
                    color: #212529;
                }}
                .productos-box {{
                    background: #ffffff;
                    border: 2px solid #e9ecef;
                    padding: 20px;
                    border-radius: 8px;
                    margin: 20px 0;
                }}
                .productos-box h3 {{
                    color: #0b3185;
                    margin-top: 0;
                    font-size: 18px;
                }}
                .productos-lista {{
                    line-height: 2;
                    font-size: 15px;
                    color: #495057;
                }}
                .totales {{
                    background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
                    padding: 20px;
                    border-radius: 8px;
                    margin-top: 20px;
                    border-left: 5px solid #4caf50;
                }}
                .total-row {{
                    display: flex;
                    justify-content: space-between;
                    padding: 8px 0;
                    font-size: 16px;
                }}
                .total-final {{
                    font-size: 28px;
                    font-weight: 800;
                    color: #0b3185;
                    margin-top: 15px;
                    padding-top: 15px;
                    border-top: 4px solid #0b3185;
                }}
                .footer {{
                    text-align: center;
                    margin-top: 40px;
                    padding-top: 20px;
                    border-top: 2px solid #e9ecef;
                    font-size: 13px;
                    color: #868e96;
                }}
                .footer p {{
                    margin: 5px 0;
                }}
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>🍴 NicaFood ERP</h1>
                    <p>¡Gracias por tu compra!</p>
                </div>
                
                <div class="info-box">
                    <h3 style="margin-top: 0;">📄 Factura: {factura['numero_factura']}</h3>
                    <div class="detalle-row">
                        <span class="detalle-label">👤 Cliente:</span>
                        <span class="detalle-value">{cliente_nombre}</span>
                    </div>
                    <div class="detalle-row">
                        <span class="detalle-label">📅 Fecha:</span>
                        <span class="detalle-value">{fecha}</span>
                    </div>
                    <div class="detalle-row">
                        <span class="detalle-label">📞 Teléfono:</span>
                        <span class="detalle-value">{factura['telefono_principal']}</span>
                    </div>
                    <div class="detalle-row">
                        <span class="detalle-label">📍 Dirección:</span>
                        <span class="detalle-value">{factura['direccion']}, {factura['ciudad']}</span>
                    </div>
                    {f'<div class="detalle-row"><span class="detalle-label">👨‍ Vendedor:</span><span class="detalle-value">{vendedor_nombre}</span></div>' if vendedor_nombre else ''}
                </div>
                
                <div class="info-box">
                    <h3>🛒 Productos Comprados</h3>
                    <div class="productos-box">
                        <div class="productos-lista">
                            {productos_html}
                        </div>
                    </div>
                    
                    <div class="totales">
                        <div class="total-row">
                            <span>Subtotal:</span>
                            <strong>C$ {float(factura['total_neto']):.2f}</strong>
                        </div>
                        <div class="total-row">
                            <span>IVA (15%):</span>
                            <strong>C$ {float(factura['total_impuesto']):.2f}</strong>
                        </div>
                        {f'<div class="total-row" style="color: #2e7d32;"><span>Descuento:</span><strong>- C$ {descuento:.2f}</strong></div>' if descuento > 0 else ''}
                        <div class="total-row total-final">
                            <span>TOTAL:</span>
                            <span>C$ {float(factura['total_pagar']):.2f}</span>
                        </div>
                    </div>
                </div>
                
                <div class="footer">
                    <p style="font-size: 16px; color: #0b3185; font-weight: 600;">
                        NicaFood ERP - Los mejores sabores de Nicaragua
                    </p>
                    <p>© {datetime.now().year} Todos los derechos reservados</p>
                    <p style="font-size: 11px; margin-top: 15px; color: #adb5bd;">
                        Este es un correo automático. Por favor no responda.
                    </p>
                </div>
            </div>
        </body>
        </html>
        """
        
        print(f"   ✅ HTML generado")
        print(f"   📧 Cliente: {cliente_nombre}")
        print(f"   💰 Total: C$ {float(factura['total_pagar']):.2f}")
        
        # ================= ENVIAR EMAIL =================
        print(f"\n📤 Iniciando envío SMTP...")
        print(f"   • De: {EMAIL_CONFIG['email']}")
        print(f"   • Para: {email_cliente}")
        print(f"   • Asunto: Factura {factura['numero_factura']} - NicaFood ERP")
        print(f"   • SMTP: {EMAIL_CONFIG['smtp_server']}:{EMAIL_CONFIG['smtp_port']}")
        
        try:
            msg = MIMEMultipart('alternative')
            msg['Subject'] = f"Factura {factura['numero_factura']} - NicaFood ERP"
            msg['From'] = EMAIL_CONFIG['email']
            msg['To'] = email_cliente
            
            parte_html = MIMEText(html, 'html', 'utf-8')
            msg.attach(parte_html)
            
            print(f"\n🔌 Conectando a Gmail SMTP...")
            server = smtplib.SMTP(EMAIL_CONFIG['smtp_server'], EMAIL_CONFIG['smtp_port'], timeout=30)
            server.set_debuglevel(1)
            print(f"   ✅ Conectado")
            
            print(f"\n🔐 Iniciando TLS...")
            server.starttls()
            server.ehlo()
            print(f"   ✅ TLS activado")
            
            print(f"\n🔑 Intentando login...")
            server.login(EMAIL_CONFIG['email'], EMAIL_CONFIG['password'])
            print(f"   ✅ Login exitoso ✓")
            
            print(f"\n📦 Enviando mensaje...")
            server.sendmail(EMAIL_CONFIG['email'], email_cliente, msg.as_string())
            print(f"   ✅ Email enviado ✓")
            
            server.quit()
            
            print(f"\n🎉 ENVÍO COMPLETADO EXITOSAMENTE")
            print("="*60 + "\n")
            
            return jsonify({
                'success': True,
                'message': 'Email enviado correctamente'
            })
            
        except smtplib.SMTPAuthenticationError as auth_err:
            print(f"\n❌ ERROR DE AUTENTICACIÓN:")
            print(f"   {auth_err}")
            print(f"\n💡 Soluciones:")
            print(f"   1. Verifica la contraseña de aplicación")
            print(f"   2. Ve a https://myaccount.google.com/apppasswords")
            print(f"   3. Genera una nueva contraseña")
            
            return jsonify({
                'success': False,
                'message': f'Error de autenticación: {str(auth_err)}'
            }), 500
            
        except smtplib.SMTPConnectError as conn_err:
            print(f"\n❌ ERROR DE CONEXIÓN SMTP: {conn_err}")
            return jsonify({
                'success': False,
                'message': f'No se pudo conectar al servidor SMTP: {str(conn_err)}'
            }), 500
            
        except Exception as smtp_err:
            print(f"\n❌ ERROR AL ENVIAR EMAIL:")
            print(f"   {smtp_err}")
            traceback.print_exc()
            return jsonify({
                'success': False,
                'message': f'Error al enviar email: {str(smtp_err)}'
            }), 500
        
    except Exception as e:
        error_msg = f"Error inesperado: {str(e)}"
        print(f"\n❌ {error_msg}")
        traceback.print_exc()
        return jsonify({
            'success': False,
            'message': error_msg
        }), 500

if __name__ == '__main__':
    print("\n" + "="*60)
    print("🚀 SERVIDOR DE EMAIL DE NICAFood ERP")
    print("="*60)
    print(f"✅ Servidor iniciado en http://localhost:5001")
    print(f"📡 Endpoints disponibles:")
    print(f"   • GET  /test")
    print(f"   • POST /enviar-factura")
    print("="*60)
    print(f"📧 Configuración:")
    print(f"   • SMTP: {EMAIL_CONFIG['smtp_server']}:{EMAIL_CONFIG['smtp_port']}")
    print(f"   • Email: {EMAIL_CONFIG['email']}")
    print("="*60)
    print("💡 Presiona Ctrl+C para detener el servidor")
    print("="*60 + "\n")
    app.run(host='0.0.0.0', port=5001, debug=True)