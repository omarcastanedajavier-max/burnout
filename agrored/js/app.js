const pagina = window.location.pathname.split('/').pop() || 'index.html';

let chatDestinoId = null;
let chatProductoId = null;
let chatTimer = null;

document.addEventListener('DOMContentLoaded', () => {
    if (pagina === 'index.html' || pagina === '') {
        initAuth();
    } else {
        verificarSesionYIniciar();
    }
});

function escapeHtml(texto) {
    return String(texto ?? '')
        .replace(/&/g, '&')
        .replace(/</g, '<')
        .replace(/>/g, '>')
        .replace(/"/g, '"');
}

function initAuth() {
    const formLogin = document.getElementById('form-login');
    const formReg   = document.getElementById('form-registro');
    const msg       = document.getElementById('mensaje-auth');

    if (formLogin) {
        formLogin.addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await fetch('api/auth.php?accion=login', {
                    method: 'POST',
                    body: new FormData(formLogin)
                });
                const data = await res.json();
                if (data.ok) {
                    window.location.href = data.destino;
                } else if (msg) {
                    msg.textContent = data.mensaje || 'Error al iniciar sesión.';
                }
            } catch (err) {
                console.error(err);
                if (msg) msg.textContent = 'Error de comunicación con el servidor.';
            }
        });
    }

    if (formReg) {
        formReg.addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const res = await fetch('api/auth.php?accion=registro', {
                    method: 'POST',
                    body: new FormData(formReg)
                });
                const data = await res.json();
                if (msg) msg.textContent = data.mensaje || '';
                if (data.ok) {
                    formReg.reset();
                    if (typeof mostrarTab === 'function') mostrarTab('login');
                }
            } catch (err) {
                console.error(err);
                if (msg) msg.textContent = 'Error de comunicación con el servidor.';
            }
        });
    }
}

async function verificarSesionYIniciar() {
    try {
        const res = await fetch('api/auth.php?accion=sesion');
        const data = await res.json();

        if (!data.ok) {
            window.location.href = 'index.html';
            return;
        }

        const u = data.usuario;
        const infoEl = document.getElementById('info-usuario');
        if (infoEl) {
            infoEl.textContent = `${u.nombre} | Rol: ${u.rol.toUpperCase()} | Municipio: ${u.municipio}`;
        }

        if (pagina === 'productor.html') {
            if (u.rol !== 'productor') return (window.location.href = 'index.html');
            initProductor(Number(u.membresia_activa) === 1);
        } else if (pagina === 'comprador.html') {
            if (u.rol !== 'comprador') return (window.location.href = 'index.html');
            initComprador();
        } else if (pagina === 'dueno.html') {
            if (u.rol !== 'dueno') return (window.location.href = 'index.html');
            initDueno();
        }
    } catch (err) {
        console.error('Error verificando sesión:', err);
    }
}

async function cerrarSesion() {
    await fetch('api/auth.php?accion=logout');
    window.location.href = 'index.html';
}

/* ================= PRODUCTOR ================= */
function initProductor(membresiaActiva) {
    const bloqueMem = document.getElementById('bloque-membresia');
    const panelAct  = document.getElementById('panel-activo');

    if (!membresiaActiva) {
        if (bloqueMem) bloqueMem.classList.remove('oculto');
        if (panelAct) panelAct.classList.add('oculto');
        return;
    }

    if (bloqueMem) bloqueMem.classList.add('oculto');
    if (panelAct) panelAct.classList.remove('oculto');

    const formProd = document.getElementById('form-producto');
    if (formProd && !formProd.dataset.bound) {
        formProd.dataset.bound = '1';
        formProd.addEventListener('submit', async (e) => {
            e.preventDefault();
            const res = await fetch('api/productos.php?accion=guardar', {
                method: 'POST',
                body: new FormData(formProd)
            });
            const data = await res.json();
            alert(data.mensaje);
            if (data.ok) {
                resetFormProducto();
                cargarMisProductos();
            }
        });
    }

    const formCam = document.getElementById('form-camion');
    if (formCam && !formCam.dataset.bound) {
        formCam.dataset.bound = '1';
        formCam.addEventListener('submit', async (e) => {
            e.preventDefault();
            const res = await fetch('api/camiones.php?accion=crear', {
                method: 'POST',
                body: new FormData(formCam)
            });
            const data = await res.json();
            alert(data.mensaje);
            if (data.ok) {
                formCam.reset();
                sugerirCapacidad();
                cargarCamionesYPedidos();
            }
        });
    }

    cargarMisProductos();
    cargarCamionesYPedidos();
    cargarConversacionesProductor();
}

async function activarMembresia() {
    const res = await fetch('api/productos.php?accion=activar_membresia', { method: 'POST' });
    const data = await res.json();
    alert(data.mensaje);
    if (data.ok) {
        initProductor(true);
    }
}

function sugerirCapacidad() {
    const tam = document.getElementById('camion-tamano')?.value;
    const capInput = document.getElementById('camion-capacidad');
    if (!capInput) return;
    if (tam === 'pequeno') capInput.value = 50;
    else if (tam === 'mediano') capInput.value = 150;
    else capInput.value = 300;
}

function editarProducto(id) {
    const prod = window._misProductos?.[id];
    if (!prod) return;
    document.getElementById('prod-id').value = prod.id;
    document.getElementById('prod-nombre').value = prod.nombre;
    document.getElementById('prod-desc').value = prod.descripcion || '';
    document.getElementById('prod-precio').value = prod.precio_caja;
    document.getElementById('prod-cajas').value = prod.cajas_disponibles;
    document.getElementById('titulo-form-producto').textContent = 'Editar Producto';
    document.getElementById('btn-cancelar-edicion').classList.remove('oculto');
}

function resetFormProducto() {
    document.getElementById('form-producto').reset();
    document.getElementById('prod-id').value = '0';
    document.getElementById('titulo-form-producto').textContent = 'Publicar Nueva Cosecha';
    document.getElementById('btn-cancelar-edicion').classList.add('oculto');
}

async function cargarMisProductos() {
    const res = await fetch('api/productos.php?accion=mis_productos');
    const data = await res.json();
    const tbody = document.getElementById('tabla-mis-productos');
    if (!data.ok || !tbody) return;

    window._misProductos = {};
    data.productos.forEach(p => { window._misProductos[p.id] = p; });

    tbody.innerHTML = data.productos.map(p => `
        <tr>
            <td><img src="${escapeHtml(p.foto_url)}" style="width:60px;height:45px;object-fit:cover;border-radius:4px;"></td>
            <td><strong>${escapeHtml(p.nombre)}</strong><br><small>${escapeHtml(p.descripcion || '')}</small></td>
            <td>${escapeHtml(p.municipio)}</td>
            <td>$${Number(p.precio_caja).toFixed(2)}</td>
            <td>${p.cajas_disponibles} cajas</td>
            <td>
                <button class="btn-secundario" onclick="editarProducto(${p.id})">Editar</button>
                <button class="btn-peligro" onclick="eliminarProducto(${p.id})">Baja</button>
            </td>
        </tr>
    `).join('');
}

async function eliminarProducto(id) {
    if (!confirm('¿Dar de baja este producto?')) return;
    const fd = new FormData();
    fd.append('id', id);
    await fetch('api/productos.php?accion=eliminar', { method: 'POST', body: fd });
    cargarMisProductos();
}

async function cargarCamionesYPedidos() {
    const resCam = await fetch('api/camiones.php?accion=listar');
    const dataCam = await resCam.json();
    const tbodyCam = document.getElementById('tabla-camiones');

    if (dataCam.ok && tbodyCam) {
        tbodyCam.innerHTML = dataCam.camiones.map(c => `
            <tr>
                <td>${escapeHtml(c.alias_unidad)}</td>
                <td>${escapeHtml(c.tamano)}</td>
                <td>${c.capacidad_cajas} cajas</td>
                <td><button class="btn-peligro" onclick="eliminarCamion(${c.id})">Quitar</button></td>
            </tr>
        `).join('');
    }

    const resPed = await fetch('api/pedidos.php?accion=recibidos_productor');
    const dataPed = await resPed.json();
    const tbodyPed = document.getElementById('tabla-pedidos-productor');

    if (dataPed.ok && tbodyPed) {
        const camionesDisp = dataPed.camiones || [];
        tbodyPed.innerHTML = dataPed.pedidos.map(pe => {
            const aptos = camionesDisp.filter(c => Number(c.capacidad_cajas) >= Number(pe.cantidad_cajas));
            const opcionesCam = [`<option value="">-- Seleccionar camión --</option>`]
                .concat(aptos.map(c => `<option value="${c.id}" ${Number(pe.camion_id) === Number(c.id) ? 'selected' : ''}>${escapeHtml(c.alias_unidad)} (${escapeHtml(c.tamano)} - ${c.capacidad_cajas} cajas)</option>`))
                .join('');

            return `
                <tr>
                    <td>#${pe.id}</td>
                    <td>${escapeHtml(pe.comprador_nombre)}<br><small>${escapeHtml(pe.comprador_municipio)}</small></td>
                    <td>${escapeHtml(pe.producto_nombre)}<br><strong>${pe.cantidad_cajas} cajas</strong></td>
                    <td>$${Number(pe.subtotal).toFixed(2)}</td>
                    <td><select id="cam-pedido-${pe.id}">${opcionesCam}</select></td>
                    <td>
                        <select id="est-pedido-${pe.id}">
                            <option value="pendiente" ${pe.estado === 'pendiente' ? 'selected' : ''}>Pendiente</option>
                            <option value="en_camino" ${pe.estado === 'en_camino' ? 'selected' : ''}>En camino</option>
                            <option value="completado" ${pe.estado === 'completado' ? 'selected' : ''}>Completado</option>
                            <option value="cancelado" ${pe.estado === 'cancelado' ? 'selected' : ''}>Cancelado</option>
                        </select>
                        <button class="btn-secundario" onclick="guardarEstadoPedido(${pe.id})">Actualizar</button>
                    </td>
                </tr>
            `;
        }).join('');
    }
}

async function eliminarCamion(id) {
    const fd = new FormData();
    fd.append('id', id);
    await fetch('api/camiones.php?accion=eliminar', { method: 'POST', body: fd });
    cargarCamionesYPedidos();
}

async function guardarEstadoPedido(pedidoId) {
    const camionId = document.getElementById(`cam-pedido-${pedidoId}`)?.value || '';
    const estado   = document.getElementById(`est-pedido-${pedidoId}`)?.value || 'pendiente';

    const fd = new FormData();
    fd.append('pedido_id', pedidoId);
    fd.append('camion_id', camionId);
    fd.append('estado', estado);

    const res = await fetch('api/pedidos.php?accion=actualizar_estado', { method: 'POST', body: fd });
    const data = await res.json();
    alert(data.mensaje);
    if (data.ok) {
        cargarCamionesYPedidos();
        cargarMisProductos();
    }
}

/* ================= COMPRADOR ================= */
function initComprador() {
    cargarCatalogo();
    cargarMisCompras();
}

async function cargarCatalogo() {
    const mun = document.getElementById('filtro-municipio')?.value || '';
    const q   = document.getElementById('filtro-producto')?.value || '';
    const minCajas = Number(document.getElementById('filtro-cajas-min')?.value || 0);

    const params = new URLSearchParams({ accion: 'listar_catalogo', municipio: mun, q });
    const res = await fetch(`api/productos.php?${params.toString()}`);
    const data = await res.json();
    const grid = document.getElementById('catalogo-grid');
    if (!data.ok || !grid) return;

    const filtrados = data.productos.filter(p => Number(p.cajas_disponibles) >= minCajas);

    if (filtrados.length === 0) {
        grid.innerHTML = `<div class="card"><p>No hay cosechas que coincidan con ese filtro.</p></div>`;
        return;
    }

    grid.innerHTML = filtrados.map(p => `
        <article class="card">
            <img src="${escapeHtml(p.foto_url)}" class="producto-img" alt="${escapeHtml(p.nombre)}">
            <h4 style="margin: 0.7rem 0 0.2rem;">${escapeHtml(p.nombre)}</h4>
            <div><strong>Municipio:</strong> ${escapeHtml(p.municipio)}</div>
            <div><strong>Cajas disponibles:</strong> ${p.cajas_disponibles}</div>
            <div><strong>Precio por caja:</strong> $${Number(p.precio_caja).toFixed(2)} MXN <small>(Prueba)</small></div>
            <p style="font-size:0.85rem;color:#4b5563;">${escapeHtml(p.descripcion || '')} — Prod: ${escapeHtml(p.productor_nombre)}</p>

            <label>Cajas a solicitar</label>
            <input type="number" id="cant-prod-${p.id}" min="1" max="${p.cajas_disponibles}" value="1">
            <button type="button" class="btn-primario" onclick="solicitarPedido(${p.id})">Solicitar Pedido</button>
            <button type="button" class="btn-secundario" style="width:100%;" onclick="abrirChat(${p.productor_id}, '${escapeHtml(p.productor_nombre)}', ${p.id})">Contactar Vendedor</button>
        </article>
    `).join('');
}

async function solicitarPedido(productoId) {
    const inputCant = document.getElementById(`cant-prod-${productoId}`);
    const cant = inputCant ? inputCant.value : 1;

    try {
        const fd = new FormData();
        fd.append('producto_id', productoId);
        fd.append('cantidad_cajas', cant);

        const res = await fetch('api/pedidos.php?accion=crear', { method: 'POST', body: fd });
        const text = await res.text();
        let data;
        try {
            data = JSON.parse(text);
        } catch {
            alert('Respuesta inesperada del servidor: ' + text);
            return;
        }
        alert(data.mensaje || 'Operación procesada.');
        if (data.ok) {
            cargarMisCompras();
        }
    } catch (err) {
        console.error(err);
        alert('Error al enviar el pedido: ' + err.message);
    }
}

async function cargarMisCompras() {
    const res = await fetch('api/pedidos.php?accion=mis_compras');
    const data = await res.json();
    const tbody = document.getElementById('tabla-mis-compras');
    if (!data.ok || !tbody) return;

    tbody.innerHTML = data.pedidos.map(pe => `
        <tr>
            <td>#${pe.id}</td>
            <td>${escapeHtml(pe.producto_nombre)}</td>
            <td>${escapeHtml(pe.municipio)}</td>
            <td>${pe.cantidad_cajas}</td>
            <td>$${Number(pe.subtotal).toFixed(2)}</td>
            <td>${pe.alias_unidad ? `${escapeHtml(pe.alias_unidad)} (${escapeHtml(pe.tamano)})` : 'Por asignar'}</td>
            <td><strong>${escapeHtml(pe.estado)}</strong></td>
        </tr>
    `).join('');
}

/* ================= DUEÑO ================= */
async function initDueno() {
    const res = await fetch('api/finanzas.php');
    const data = await res.json();
    if (!data.ok) return;

    const r = data.resumen;
    document.getElementById('kpi-total').textContent = `$${Number(r.ganancia_total_neta).toFixed(2)}`;
    document.getElementById('kpi-membresias').textContent = `$${Number(r.membresias_total).toFixed(2)}`;
    document.getElementById('kpi-cant-membresias').textContent = `${r.membresias_cantidad} pagos registrados`;
    document.getElementById('kpi-comisiones').textContent = `$${Number(r.comisiones_liberadas).toFixed(2)}`;
    document.getElementById('kpi-retenidas').textContent = `En proceso (sin liberar): $${Number(r.comisiones_retenidas).toFixed(2)}`;

    const tbody = document.getElementById('tabla-finanzas');
    tbody.innerHTML = data.movimientos.map(m => `
        <tr>
            <td>#${m.id}</td>
            <td>${escapeHtml(m.producto_nombre)} (${escapeHtml(m.municipio)})</td>
            <td>${escapeHtml(m.productor_nombre)}</td>
            <td>${m.cantidad_cajas}</td>
            <td>$${Number(m.subtotal).toFixed(2)}</td>
            <td>${Number(m.porcentaje_comision).toFixed(1)}%</td>
            <td><strong>$${Number(m.ganancia_plataforma).toFixed(2)}</strong></td>
            <td>${Number(m.dinero_liberado) === 1 ? 'Liberado (Completado)' : `Retenido (${escapeHtml(m.estado)})`}</td>
        </tr>
    `).join('');
}

/* ================= CHAT COMPRADOR <-> PRODUCTOR ================= */
function abrirChat(destinatarioId, nombrePersona, productoId = null) {
    chatDestinoId = destinatarioId;
    chatProductoId = productoId;
    const titulo = document.getElementById('chat-titulo');
    const modal  = document.getElementById('modal-chat');
    if (titulo) titulo.textContent = `Chat con ${nombrePersona}`;
    if (modal) modal.classList.remove('oculto');
    cargarMensajesChat();

    if (chatTimer) clearInterval(chatTimer);
    chatTimer = setInterval(cargarMensajesChat, 3000);
}

function cerrarChat() {
    const modal = document.getElementById('modal-chat');
    if (modal) modal.classList.add('oculto');
    if (chatTimer) clearInterval(chatTimer);
    chatTimer = null;
}

async function cargarMensajesChat() {
    if (!chatDestinoId) return;
    const res = await fetch(`api/chat.php?accion=historial&otro_id=${chatDestinoId}`);
    const data = await res.json();
    const caja = document.getElementById('chat-mensajes');
    if (!data.ok || !caja) return;

    if (data.mensajes.length === 0) {
        caja.innerHTML = `<small style="color:#6b7280;text-align:center;">Aún no hay mensajes. Inicia la conversación.</small>`;
        return;
    }

    caja.innerHTML = data.mensajes.map(m => {
        const esMio = Number(m.remitente_id) === Number(data.mi_id);
        return `
            <div class="burbuja ${esMio ? 'burbuja-mia' : 'burbuja-otra'}">
                <div>${escapeHtml(m.mensaje)}</div>
                <small>${escapeHtml(m.remitente_nombre)} • ${escapeHtml(m.creado_en)}</small>
            </div>
        `;
    }).join('');

    caja.scrollTop = caja.scrollHeight;
}

document.addEventListener('submit', async (e) => {
    if (e.target && e.target.id === 'form-chat') {
        e.preventDefault();
        const input = document.getElementById('chat-input');
        const texto = input ? input.value.trim() : '';
        if (!texto || !chatDestinoId) return;

        const fd = new FormData();
        fd.append('destinatario_id', chatDestinoId);
        if (chatProductoId) fd.append('producto_id', chatProductoId);
        fd.append('mensaje', texto);

        if (input) input.value = '';
        const res = await fetch('api/chat.php?accion=enviar', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.ok) {
            cargarMensajesChat();
            if (pagina === 'productor.html') cargarConversacionesProductor();
        }
    }
});

async function cargarConversacionesProductor() {
    const res = await fetch('api/chat.php?accion=conversaciones');
    const data = await res.json();
    const cont = document.getElementById('lista-chats-productor');
    if (!data.ok || !cont) return;

    if (data.contactos.length === 0) {
        cont.innerHTML = `<p><small>Aún no has recibido mensajes de compradores.</small></p>`;
        return;
    }

    cont.innerHTML = data.contactos.map(c => `
        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid #e5e7eb;">
            <div><strong>${escapeHtml(c.nombre)}</strong> <small>(${escapeHtml(c.municipio)})</small></div>
            <button type="button" class="btn-secundario" style="margin:0;" onclick="abrirChat(${c.id}, '${escapeHtml(c.nombre)}')">Abrir Chat</button>
        </div>
    `).join('');
}