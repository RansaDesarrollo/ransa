/**
 * RANSA - Capa de Front / Presentación / UI (DOM Manipulation, Events & Rendering)
 * 
 * Gestiona la interacción del usuario, el renderizado de vistas,
 * la captura de eventos, los estados visuales (carga/feedback)
 * y la delegación hacia las capas de Lógica y Conexión.
 */

(function (global) {
  'use strict';

  // Referencias a las capas colaboradoras
  const Connection = () => global.RansaConnection;
  const Logic = () => global.RansaLogic;

  const RansaUI = {
    /**
     * Sistema unificado de notificaciones visuales (Toasts o Alerts flotantes)
     */
    notify(type = 'info', message = '', title = '') {
      if (global.toast && typeof global.toast[type] === 'function') {
        global.toast[type](message, title);
        return;
      }

      // Si no existe el sistema de toast de CoolAdmin, renderizamos un banner accesible
      const containerId = 'ransa-alert-container';
      let container = document.getElementById(containerId);
      if (!container) {
        container = document.createElement('div');
        container.id = containerId;
        container.style.position = 'fixed';
        container.style.top = '20px';
        container.style.right = '20px';
        container.style.zIndex = '99999';
        container.style.maxWidth = '360px';
        document.body.appendChild(container);
      }

      const alertEl = document.createElement('div');
      const bsType = type === 'error' ? 'danger' : (type === 'warning' ? 'warning' : (type === 'success' ? 'success' : 'primary'));
      alertEl.className = `alert alert-${bsType} alert-dismissible fade show shadow-sm mb-2`;
      alertEl.role = 'alert';
      alertEl.innerHTML = `
        ${title ? `<strong>${title}</strong><br>` : ''}
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      `;

      container.appendChild(alertEl);
      setTimeout(() => {
        alertEl.classList.remove('show');
        setTimeout(() => alertEl.remove(), 250);
      }, 4000);
    },

    /**
     * Muestra diálogo de confirmación no bloqueante o estándar
     */
    confirm(message) {
      return window.confirm(message);
    },

    /**
     * Módulo de presentación para Gestión de Roles (roles.php / roles_l.php)
     */
    roles: {
      reset() {
        Connection().loadFragment('roles.php', {}, 'contenedor');
      },

      view(codigo) {
        Connection().loadFragment('roles.php', { cod: codigo }, 'contenedor');
      },

      save(op) {
        const form = document.getElementById('form') || (document.forms ? document.forms['form'] : null);
        const opInput = document.getElementById('op');
        const codigoInput = document.getElementById('codigo');
        const nombreInput = document.getElementById('nombre');

        const codigoVal = codigoInput ? codigoInput.value : '';
        const nombreVal = nombreInput ? nombreInput.value : '';

        // Construir payload a través de la capa de Lógica
        const payload = Logic().buildRolePayload(op, codigoVal, nombreVal);

        // Validar negocio mediante la capa de Lógica
        const validation = Logic().validateRole(payload);
        if (!validation.isValid) {
          RansaUI.notify('warning', validation.errors.join(' '));
          if (nombreInput && (!nombreVal || nombreVal.trim().length < 2)) {
            nombreInput.focus();
          }
          return;
        }

        // Si es eliminación, solicitar confirmación
        if (op === 'E') {
          const confirmed = RansaUI.confirm('¿Eliminar este rol y sus asignaciones de usuarios y aplicaciones? Esta acción no se puede deshacer.');
          if (!confirmed) return;
        }

        // Asignar al input oculto si existe
        if (opInput) opInput.value = op;

        // Delegar envío y actualización a la capa de Conexión
        Connection().loadFragment('roles_l.php', payload, 'contenedor');
      },

      insert() {
        this.save('I');
      },

      modify() {
        this.save('M');
      },

      remove() {
        this.save('E');
      }
    },

    /**
     * Módulo de presentación para Asociación Aplicaciones - Roles (roles_aplicaciones.php)
     */
    roleApps: {
      reset() {
        Connection().loadFragment('roles_aplicaciones.php', {}, 'contenedor');
      },

      query() {
        const selectRol = document.getElementById('rol');
        const rolVal = selectRol ? selectRol.value : '';
        if (!rolVal) {
          RansaUI.notify('warning', 'Por favor seleccione un rol.');
          if (selectRol) selectRol.focus();
          return;
        }
        Connection().loadFragment('roles_aplicaciones.php', { rol: rolVal }, 'contenedor');
      },

      toggle(checkboxId, codAplicacion, codRol) {
        const checkbox = document.getElementById(checkboxId);
        const isChecked = checkbox ? checkbox.checked : false;
        const op = isChecked ? 'I' : 'E';

        const payload = Logic().buildRoleAppPayload(op, codRol, codAplicacion);
        const validation = Logic().validateRoleAppAssociation(payload);

        if (!validation.isValid) {
          RansaUI.notify('warning', validation.errors.join(' '));
          if (checkbox) checkbox.checked = !isChecked; // Revertir visualmente
          return;
        }

        Connection().loadFragment('roles_aplicaciones_l.php', payload, 'contenedor', {
          onSuccess: () => {
            const msg = isChecked ? 'Aplicación asociada al rol.' : 'Aplicación desasociada del rol.';
            RansaUI.notify('info', msg);
          },
          onError: () => {
            if (checkbox) checkbox.checked = !isChecked; // Revertir en error
          }
        });
      }
    },

    /**
     * Módulo de presentación para Asociación Usuarios - Roles (apli_roles.php)
     */
    userRoles: {
      reset() {
        Connection().loadFragment('apli_roles.php', {}, 'contenedor');
      },

      query() {
        const selectUser = document.getElementById('rol');
        const userVal = selectUser ? selectUser.value : '';
        if (!userVal) {
          RansaUI.notify('warning', 'Por favor seleccione un usuario.');
          if (selectUser) selectUser.focus();
          return;
        }
        Connection().loadFragment('apli_roles.php', { rol: userVal }, 'contenedor');
      },

      toggle(checkboxId, codUsuario, codRol) {
        const checkbox = document.getElementById(checkboxId);
        const isChecked = checkbox ? checkbox.checked : false;
        const op = isChecked ? 'I' : 'E';

        const payload = Logic().buildUserRolePayload(op, codRol, codUsuario);
        const validation = Logic().validateUserRoleAssociation(payload);

        if (!validation.isValid) {
          RansaUI.notify('warning', validation.errors.join(' '));
          if (checkbox) checkbox.checked = !isChecked;
          return;
        }

        Connection().loadFragment('apli_roles_l.php', payload, 'contenedor', {
          onSuccess: () => {
            const msg = isChecked ? 'Rol asignado al usuario.' : 'Rol desasignado del usuario.';
            RansaUI.notify('info', msg);
          },
          onError: () => {
            if (checkbox) checkbox.checked = !isChecked;
          }
        });
      },

    },

    users: {
      save() {
        const fields = ['usuario', 'nombre', 'clave', 'tipo_identificacion', 'nit', 'email', 'rol', 'csrf_token'];
        const data = Object.fromEntries(fields.map((id) => {
          const input = document.getElementById(id);
          return [id, input ? input.value : ''];
        }));
        const payload = Logic().buildUserPayload(data);
        const validation = Logic().validateNewUser(payload);
        if (!validation.isValid) {
          RansaUI.notify('warning', validation.errors.join(' '));
          return;
        }

        Connection().loadFragment('usuarios_l.php', payload, 'contenedor');
      }
    },

    userApps: {
      save(payload) {
        const validation = Logic().validateUserAppOverride(payload);
        if (!validation.isValid) {
          RansaUI.notify('warning', validation.errors.join(' '));
          return;
        }

        Connection().loadFragment('usuario_aplicaciones_l.php', payload, 'contenedor', {
          onSuccess: (html) => {
            if (html.includes('data-ransa-type="error"')) {
              const checkbox = document.getElementById(payload.checkbox_id);
              if (checkbox) checkbox.checked = !checkbox.checked;
            }
          },
          onError: () => {
            const checkbox = document.getElementById(payload.checkbox_id);
            if (checkbox) checkbox.checked = !checkbox.checked;
          }
        });
      },

      toggle(checkboxId, codUsuario, codAplicacion, heredada) {
        const checkbox = document.getElementById(checkboxId);
        const permitido = checkbox && checkbox.checked ? 1 : 0;
        const base = Number(heredada) === 1 ? 1 : 0;
        const op = permitido === base ? 'D' : 'S';
        const token = document.getElementById('csrf_aplicaciones');
        this.save({
          ...Logic().buildUserAppPayload(op, codUsuario, codAplicacion, permitido),
          csrf_token: token ? token.value : '',
          checkbox_id: checkboxId
        });
      },

      reset(codUsuario, codAplicacion) {
        const token = document.getElementById('csrf_aplicaciones');
        this.save({ ...Logic().buildUserAppPayload('D', codUsuario, codAplicacion, 0), csrf_token: token ? token.value : '' });
      }
    },

    /**
     * Módulo de presentación para Cambio de Contraseña (cambio.php / cambio_l.php)
     */
    password: {
      change() {
        const claveActualInput = document.getElementById('clave_actual');
        const claveNuevaInput = document.getElementById('clave_nueva');
        const claveConfirmarInput = document.getElementById('clave_confirmar');

        const clave_actual = claveActualInput ? claveActualInput.value : '';
        const clave_nueva = claveNuevaInput ? claveNuevaInput.value : '';
        const clave_confirmar = claveConfirmarInput ? claveConfirmarInput.value : '';

        // Validar mediante la capa de Lógica
        const validation = Logic().validatePasswordChange({ clave_actual, clave_nueva, clave_confirmar });
        if (!validation.isValid) {
          RansaUI.notify('warning', validation.errors.join(' '));
          if (!clave_actual && claveActualInput) {
            claveActualInput.focus();
          } else if ((!clave_nueva || clave_nueva.length < 4) && claveNuevaInput) {
            claveNuevaInput.focus();
          } else if (claveConfirmarInput) {
            claveConfirmarInput.focus();
          }
          return;
        }

        // Delegar envío a la capa de Conexión
        Connection().loadFragment('cambio_l.php', { clave_actual, clave_nueva }, 'contenedor');
      },

      toggleVisibility(fieldId) {
        const input = document.getElementById(fieldId);
        const icon = document.getElementById('icon_' + fieldId);
        if (!input || !icon) return;

        if (input.type === 'password') {
          input.type = 'text';
          icon.classList.remove('fa-eye');
          icon.classList.add('fa-eye-slash');
        } else {
          input.type = 'password';
          icon.classList.remove('fa-eye-slash');
          icon.classList.add('fa-eye');
        }
      }
    },

    colaboradores: {
      getState() { try { return JSON.parse(global.sessionStorage?.getItem('ransa_dot_state') || '{}'); } catch (_) { return {}; } },
      setState(p = {}) {
        const next = { ...this.getState(), ...p };
        try { global.sessionStorage?.setItem('ransa_dot_state', JSON.stringify(next)); } catch (_) {}
        return next;
      },

      bind(container) {
        const root = (container || document).querySelector('[data-dot-module], [data-colaboradores-dotacion]');
        if (!root || root.dataset.bound === 'true') return;
        root.dataset.bound = 'true';

        const mod = root.dataset.dotModule || '';
        const standalone = Boolean(mod);
        const q = (s) => root.querySelector(s);
        const mk = (t, p = {}, txt = '') => {
          const el = document.createElement(t);
          Object.entries(p).forEach(([k, v]) => k === 'dataset' ? Object.assign(el.dataset, v) : (el[k] = v));
          if (txt) el.textContent = txt;
          return el;
        };

        const tabs = Array.from(root.querySelectorAll('[data-form-tab]'));
        const panels = Array.from(root.querySelectorAll('[data-form-panel]'));
        const canvas = q('#canvasFirma'), ctx = canvas ? canvas.getContext('2d') : null;
        let csrf = '', cat = { colaboradores: [], tipos_dotacion: [], elementos_dotacion: [], vigencias: [], tallas: [] };
        let colab = null, draw = false, hasSig = false, sigId = null;

        const go = (url) => Connection().loadFragment(url, {}, 'contenedor', { method: 'GET' });
        const msgSig = (t, c = '#374151') => { const e = q('#mensaje'); if (e) { e.textContent = t; e.style.color = c; } };
        const banner = (type, text, btns = []) => {
          const el = q('#form-message');
          if (!el) return;
          if (!text) { el.className = 'mt-3 no-print'; el.innerHTML = ''; return; }
          el.className = `alert alert-${type} d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 no-print`;
          el.innerHTML = '';
          el.appendChild(mk('span', {}, text));
          if (btns.length) {
            const g = mk('div', { className: 'd-flex flex-wrap gap-2' });
            btns.forEach(([l, u, cls = 'btn-sm btn-primary']) => {
              const b = mk('button', { type: 'button', className: `btn ${cls}` }, l);
              b.addEventListener('click', () => go(u));
              g.appendChild(b);
            });
            el.appendChild(g);
          }
        };

        const fillSel = (sel, items, empty, selected = '') => {
          if (!sel) return;
          sel.innerHTML = '';
          if (empty !== null) sel.appendChild(mk('option', { value: '' }, empty));
          items.forEach((it) => sel.appendChild(mk('option', { value: String(it?.value ?? it) }, String(it?.label ?? it))));
          if (selected !== undefined && selected !== null) sel.value = String(selected);
        };

        const syncCentroCosto = () => {
          const input = q('#lab-centro-costo');
          const nombre = q('#lab-nombre-centro-costo');
          const tipo = q('#lab-tipo-costo');
          if (!input || !nombre || !tipo) return;
          const codigo = input.value.trim().toLocaleUpperCase();
          const matches = (cat.centros_costo_detalle || []).filter((item) =>
            String(item.centro_costo || '').trim().toLocaleUpperCase() === codigo
          );
          const unique = new Map(matches.map((item) => [
            `${item.nombre_centro_costo || ''}\u0000${item.tipo_costo || ''}`,
            item
          ]));
          if (unique.size === 1) {
            const [item] = unique.values();
            nombre.value = item.nombre_centro_costo || '';
            tipo.value = item.tipo_costo || '';
          } else {
            nombre.value = '';
            tipo.value = '';
          }
        };
        q('#lab-centro-costo')?.addEventListener('input', syncCentroCosto);
        q('#lab-centro-costo')?.addEventListener('change', syncCentroCosto);

        const showMatches = (box, query, onPick, skipId = 0) => {
          if (!box) return;
          const m = cat.colaboradores.filter((c) => Number(c.id) !== Number(skipId) && (!query || Logic().matchesSearch(`${c.nombre} ${c.cedula}`, query))).slice(0, 20);
          box.innerHTML = '';
          if (!m.length) box.appendChild(mk('div', { className: 'p-2 text-muted small' }, 'Sin coincidencias.'));
          else m.forEach((c) => {
            const b = mk('button', { type: 'button', className: 'colab-picker__item' });
            b.append(mk('span', { className: 'fw-semibold' }, c.nombre), mk('span', { className: 'badge bg-light text-dark border' }, c.cedula));
            b.addEventListener('click', () => { box.hidden = true; onPick(c); });
            box.appendChild(b);
          });
          box.hidden = false;
        };

        const setColab = (c, lab = undefined) => {
          colab = c?.id ? { ...c, id: Number(c.id) } : null;
          if (!standalone) this.setState({ colabId: colab ? colab.id : null });
          const lbl = colab ? `${colab.nombre} · ${colab.cedula}` : (mod === 'personal' ? 'Nuevo colaborador' : 'Sin colaborador seleccionado');
          ['#active-colab-badge', '#laboral-colab-info', '#solicitud-colab-info'].forEach((s) => { const e = q(s); if (e) e.textContent = lbl; });
          if (colab) {
            [['#pers-id', colab.id], ['#pers-nombre', colab.nombre], ['#pers-cedula', colab.cedula], ['#pers-genero', colab.genero],
             ['#pers-nacimiento', colab.nacimiento], ['#pers-edad', Logic().calculateAgeFromBirthdate(colab.nacimiento || '')],
             ['#global-colaborador-select', colab.id], ['#acta-colaborador-select', colab.id]].forEach(([s, v]) => { const e = q(s); if (e) e.value = v || ''; });
            if (lab !== undefined) {
              ['ingreso', 'cargo', 'tipo_contrato', 'agencia', 'estado', 'jefe_inmediato_id', 'gerencia', 'centro_costo', 'nombre_centro_costo', 'tipo_costo', 'empresa', 'plataforma', 'proceso', 'funcion', 'motivo_retiro'].forEach((k) => {
                const e = q(`#form-laboral [name="${k}"]`);
                if (!e) return;
                if (k === 'tipo_contrato') {
                  const savedType = String(lab?.[k] || '').trim().toUpperCase();
                  e.value = savedType ? (savedType === 'DIRECTO' ? 'DIRECTO' : 'TEMPORAL') : '';
                } else {
                  e.value = lab?.[k] || (k === 'estado' ? 'ACTIVO' : '');
                }
              });
              const j = cat.colaboradores.find((x) => Number(x.id) === Number(lab?.jefe_inmediato_id));
              if (q('#lab-jefe-search')) q('#lab-jefe-search').value = j ? `${j.nombre} (${j.cedula})` : '';
            }
          } else {
            q('#form-personal')?.reset(); q('#form-laboral')?.reset();
            if (q('#pers-id')) q('#pers-id').value = '';
            if (q('#lab-jefe-id')) q('#lab-jefe-id').value = '';
            if (q('#lab-jefe-search')) q('#lab-jefe-search').value = '';
          }
        };

        const renderCatalogo = (f = '') => {
          const box = q('#sol-catalogo-container');
          if (!box) return;
          const chk = new Set(Array.from(box.querySelectorAll('input:checked')).map((i) => i.value));
          box.innerHTML = '';
          (cat.tipos_dotacion || []).forEach((t) => {
            const items = (cat.elementos_dotacion || []).filter((e) => Number(e.tipo_dotacion_id) === Number(t.id) && (!f || Logic().matchesSearch(e.nombre_elemento, f)));
            if (!items.length) return;
            const fs = mk('fieldset'), grid = mk('div', { className: 'choice-grid' });
            fs.appendChild(mk('legend', { className: 'form-label fw-bold mb-2' }, t.nombre_tipo));
            items.forEach((it) => {
              const l = mk('label', { className: 'choice-grid__item' });
              l.append(mk('input', { type: 'checkbox', name: 'dotacion_ids[]', value: String(it.id), checked: chk.has(String(it.id)) }), mk('span', {}, it.nombre_elemento));
              grid.appendChild(l);
            });
            fs.appendChild(grid);
            box.appendChild(fs);
          });
        };

        const renderActa = (a) => {
          if (!a) return;
          const c = a.colaborador || {};
          if (q('#acta-nombre')) q('#acta-nombre').textContent = c.nombre || '—';
          if (q('#acta-cedula')) q('#acta-cedula').textContent = c.cedula || '—';
          if (q('#acta-tallas')) q('#acta-tallas').textContent = a.tallas_resumen || 'Sin especificar';
          if (q('#acta-fecha')) q('#acta-fecha').textContent = a.fecha_firma || 'Pendiente de firma';
          if (q('#acta-numero-wrap')) q('#acta-numero-wrap').hidden = !a.numero_entrega;
          if (q('#acta-numero-entrega')) q('#acta-numero-entrega').textContent = a.numero_entrega || '—';
          [['#acta-ley-list', a.dotacion_ley], ['#acta-epp-list', a.dotacion_epp]].forEach(([s, arr]) => {
            const ul = q(s); if (!ul) return; ul.innerHTML = '';
            if (!arr?.length) return ul.appendChild(mk('li', { className: 'text-muted' }, 'Sin elementos aprobados.'));
            arr.forEach((it) => ul.appendChild(mk('li', {}, `${it.nombre_elemento}${it.talla ? ` (Talla: ${it.talla})` : ''}${it.observaciones ? ` — ${it.observaciones}` : ''}`)));
          });
          const fb = q('#acta-firma-preview');
          if (fb) { fb.innerHTML = ''; fb.appendChild(a.firma_url ? mk('img', { src: a.firma_url, alt: 'Firma' }) : mk('span', { className: 'text-muted small' }, 'Pendiente de firma electrónica')); }
        };

        const cargarActa = async (id) => {
          const cid = Number(id || colab?.id || q('#acta-colaborador-select')?.value || 0);
          if (!cid) return renderActa({ colaborador: {}, tallas_resumen: '—', dotacion_ley: [], dotacion_epp: [] });
          try { renderActa((await Connection().getActaDotacion(cid)).acta); } catch (e) { RansaUI.notify('warning', e.message); }
        };

        const loadColab = async (id, quiet = false) => {
          if (!id) return setColab(null, null);
          try {
            const r = await Connection().getDotacionColaborador({ id });
            setColab(r.colaborador, r.info_laboral);
            if (mod === 'acta' || tabs.find((t) => t.getAttribute('aria-selected') === 'true')?.dataset.formTab === 'panel-acta') await cargarActa(r.colaborador.id);
          } catch (e) {
            if (quiet) setColab(null, null); else RansaUI.notify('warning', e.message);
          }
        };

        const resolverAprobacion = async (ids, items, est, obs, mot, cid) => {
          const v = Logic().validateAprobacionDotacion({ id: items[0]?.id, estado_dotacion: est, motivo_rechazo: mot });
          if (!v.isValid) return RansaUI.notify('warning', v.errors.join(' '));
          try {
            const r = await Connection().resolverAprobacionDotacion({
              ids,
              estado_dotacion: est,
              tallas: Object.fromEntries(items.map((item) => [item.id, item.select.value])),
              observaciones: obs,
              motivo_rechazo: mot
            }, csrf);
            if (standalone) {
              RansaUI.notify('success', r.message);
              await cargarAprobaciones();
              return;
            }
            if (est === 'Aprobado') {
              this.setState({ colabId: Number(cid) });
              RansaUI.notify('success', 'Dotación aprobada. Redirigiendo a Firma y Acta...');
              if (mod === 'aprobacion') return go('dot_acta.html');
              await loadColab(cid); activateTab('panel-acta'); return;
            }
            RansaUI.notify('info', r.message); await cargarAprobaciones();
          } catch (e) { RansaUI.notify('error', e.message); }
        };

        const cargarAprobaciones = async () => {
          const tb = q('#tbody-aprobaciones');
          if (!tb) return;
          try {
            const r = await Connection().listAprobacionesDotacion({ q: q('#aprob-search')?.value.trim() || '', estado: q('#aprob-estado-filter')?.value || 'Pendiente' });
            if (r.kpis) {
              if (q('#kpi-pendientes')) q('#kpi-pendientes').textContent = `${r.kpis.Pendiente || 0} Pendientes`;
              if (q('#kpi-aprobadas')) q('#kpi-aprobadas').textContent = `${r.kpis.Aprobado || 0} Aprobadas`;
              if (q('#kpi-rechazadas')) q('#kpi-rechazadas').textContent = `${r.kpis.Rechazado || 0} Rechazadas`;
            }
            tb.innerHTML = '';
            const solicitudes = r.solicitudes || [];
            if (!solicitudes.length) { const tr = mk('tr'); tr.appendChild(mk('td', { colSpan: 8, className: 'text-center text-muted py-4' }, 'Sin resultados.')); return tb.appendChild(tr); }
            solicitudes.forEach((solicitud) => {
              const tr = mk('tr');
              const items = [];
              const tdItems = mk('td', { className: 'approval-items-cell' });
              const itemList = mk('div', { className: 'approval-items-list' });
              (solicitud.items || []).forEach((item) => {
                const itemRow = mk('div', { className: 'approval-item' });
                const detail = mk('div', { className: 'approval-item__detail' });
                detail.append(mk('span', { className: 'fw-semibold' }, item.nombre_elemento), mk('small', { className: 'text-muted' }, item.nombre_tipo));
                const select = mk('select', { className: 'form-select form-select-sm approval-talla-select', 'aria-label': `Talla para ${item.nombre_elemento}` });
                fillSel(select, cat.tallas || [], 'Talla...', item.talla_asignada || '');
                itemRow.append(detail, select);
                itemList.appendChild(itemRow);
                items.push({ id: item.id, select });
              });
              tdItems.append(itemList, mk('small', { className: 'approval-request-meta' }, `${items.length} elemento${items.length === 1 ? '' : 's'}${solicitud.periodo ? ` · ${solicitud.periodo}` : ''}`));
              const cls = solicitud.estado_dotacion === 'Aprobado' ? 'bg-success-subtle text-success border border-success-subtle' : (solicitud.estado_dotacion === 'Rechazado' ? 'bg-danger-subtle text-danger border border-danger-subtle' : (solicitud.estado_dotacion === 'Mixta' ? 'bg-secondary-subtle text-secondary border border-secondary-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'));
              const tdE = mk('td'); tdE.appendChild(mk('span', { className: `badge ${cls}` }, solicitud.estado_dotacion || 'Pendiente'));
              const inO = mk('input', { type: 'text', className: 'form-control form-control-sm approval-input', placeholder: 'Observaciones', value: solicitud.observaciones || '' });
              const inR = mk('input', { type: 'text', className: 'form-control form-control-sm approval-input', placeholder: 'Rechazo', value: solicitud.motivo_rechazo || '' });
              const tdO = mk('td'); tdO.appendChild(inO);
              const tdR = mk('td'); tdR.appendChild(inR);
              const tdA = mk('td', { className: 'text-end' }), wrap = mk('div', { className: 'approval-actions' });
              const bRej = mk('button', { type: 'button', className: 'btn btn-danger btn-approval-icon', title: 'Rechazar', innerHTML: '<i class="fa-regular fa-circle-xmark"></i>' });
              bRej.addEventListener('click', () => resolverAprobacion(solicitud.ids, items, 'Rechazado', inO.value, inR.value, solicitud.colaborador_id));
              const bOk = mk('button', { type: 'button', className: 'btn btn-success btn-sm fw-semibold', title: 'Aprobar e ir a firma', innerHTML: '<i class="fa-solid fa-check me-1"></i>Aprobar' });
              bOk.addEventListener('click', () => resolverAprobacion(solicitud.ids, items, 'Aprobado', inO.value, inR.value, solicitud.colaborador_id));
              wrap.append(bRej, bOk); tdA.appendChild(wrap);
              tr.append(mk('td', { className: 'fw-semibold' }, solicitud.nombre), mk('td', {}, solicitud.cedula), mk('td', {}, solicitud.centro_costo || '—'), tdItems, tdE, tdO, tdR, tdA);
              tb.appendChild(tr);
            });
          } catch (e) { RansaUI.notify('error', e.message); }
        };

        const prepCanvas = () => {
          if (!canvas || !ctx || !canvas.clientWidth || !canvas.clientHeight) return;
          const s = global.devicePixelRatio || 1, w = Math.round(canvas.clientWidth * s), h = Math.round(canvas.clientHeight * s);
          if ((canvas.width === w && canvas.height === h) || (hasSig && canvas.width > 0)) return;
          canvas.width = w; canvas.height = h; ctx.lineWidth = 2.5 * s; ctx.lineCap = 'round'; ctx.strokeStyle = '#111827';
        };
        const cargarFirmas = async () => {
          const l = q('#listaFirmas'); if (!l) return;
          try {
            const d = await Connection().listFirmas();
            l.innerHTML = d.firmas.length ? '' : '<p>No hay firmas guardadas.</p>';
            d.firmas.forEach((f) => {
              const art = mk('article', { className: 'firma-guardada' }), p = mk('p');
              p.append(mk('strong', {}, `Firma #${f.id}`), mk('br'), document.createTextNode(`${f.tipo_mime} · ${f.creado_en}`));
              art.append(p, mk('button', { type: 'button', className: 'firma-btn', textContent: 'Usar / Verificar', dataset: { id: String(f.id) } }));
              l.appendChild(art);
            });
          } catch (e) { l.textContent = e.message; }
        };
        const saveCanvas = async () => {
          if (!hasSig) throw new Error('Primero dibuja una firma.');
          const d = await Connection().saveFirma(canvas.toDataURL('image/png'));
          sigId = d.id;
          if (q('#idFirmaGuardada')) q('#idFirmaGuardada').value = String(d.id);
          if (q('#imagenFirmaGuardada')) q('#imagenFirmaGuardada').src = Connection().getFirmaUrl(d.id);
          if (q('#firmaFormulario')) q('#firmaFormulario').hidden = false;
          msgSig(d.mensaje, '#16a34a'); await cargarFirmas(); return d.id;
        };

        if (canvas && ctx) {
          const p = (e) => { const r = canvas.getBoundingClientRect(); return { x: (e.clientX - r.left - canvas.clientLeft) * (canvas.width / canvas.clientWidth), y: (e.clientY - r.top - canvas.clientTop) * (canvas.height / canvas.clientHeight) }; };
          canvas.onpointerdown = (e) => { e.preventDefault(); prepCanvas(); draw = true; hasSig = true; sigId = null; canvas.setPointerCapture(e.pointerId); const pt = p(e); ctx.beginPath(); ctx.moveTo(pt.x, pt.y); };
          canvas.onpointermove = (e) => { if (!draw) return; const pt = p(e); ctx.lineTo(pt.x, pt.y); ctx.stroke(); };
          canvas.onpointerup = canvas.onpointercancel = () => { if (draw) { draw = false; ctx.closePath(); } };
        }

        q('#guardar')?.addEventListener('click', async () => { try { await saveCanvas(); } catch (e) { msgSig(e.message, '#dc2626'); } });
        q('#limpiar')?.addEventListener('click', () => { ctx?.clearRect(0, 0, canvas.width, canvas.height); hasSig = false; sigId = null; if (q('#firmaFormulario')) q('#firmaFormulario').hidden = true; msgSig(''); });
        q('#descargar')?.addEventListener('click', () => { if (!sigId) return msgSig('Guarda la firma primero.', '#dc2626'); mk('a', { href: Connection().getFirmaUrl(sigId), download: `firma-${sigId}.png` }).click(); });
        q('#actualizarFirmas')?.addEventListener('click', cargarFirmas);
        q('#listaFirmas')?.addEventListener('click', (e) => {
          const b = e.target.closest('[data-id]'); if (!b) return;
          sigId = Number(b.dataset.id);
          if (q('#idFirmaGuardada')) q('#idFirmaGuardada').value = String(sigId);
          if (q('#imagenFirmaGuardada')) q('#imagenFirmaGuardada').src = Connection().getFirmaUrl(sigId);
          if (q('#firmaFormulario')) q('#firmaFormulario').hidden = false;
          const v = q('#verificacionFirma'); if (v) { v.hidden = false; v.innerHTML = ''; v.append(mk('strong', {}, `Firma #${sigId}`), mk('br'), mk('img', { src: Connection().getFirmaUrl(sigId), alt: 'Firma' })); }
          msgSig(`Firma #${sigId} seleccionada.`, '#16a34a');
        });
        q('#btn-firmar-acta')?.addEventListener('click', async () => {
          const cid = Number(colab?.id || q('#acta-colaborador-select')?.value || 0);
          if (!cid) return RansaUI.notify('warning', 'Selecciona un colaborador.');
          try {
            const fid = sigId || Number(q('#idFirmaGuardada')?.value || 0) || await saveCanvas();
            const r = await Connection().firmarActaDotacion({ colaborador_id: cid, firma_id: fid }, csrf);
            renderActa(r.acta); RansaUI.notify('success', r.message); banner('success', r.message);
          } catch (e) { msgSig(e.message, '#dc2626'); RansaUI.notify('warning', e.message); }
        });

        const activateTab = (id) => {
          tabs.forEach((t) => { const s = t.dataset.formTab === id; t.setAttribute('aria-selected', String(s)); t.tabIndex = s ? 0 : -1; });
          panels.forEach((p) => { p.hidden = p.id !== id; });
          if (id === 'panel-aprobacion') cargarAprobaciones();
          if (id === 'panel-acta') { prepCanvas(); cargarActa(); }
        };
        if (tabs.length) activateTab('panel-personal');

        const picker = q('[data-colab-picker]'), pIn = picker?.querySelector('[data-picker-input]'), pRes = picker?.querySelector('[data-picker-results]');
        pIn?.addEventListener('input', () => showMatches(pRes, pIn.value.trim(), (c) => { pIn.value = `${c.nombre} — ${c.cedula}`; loadColab(c.id); }));
        pIn?.addEventListener('focus', () => { if (cat.colaboradores.length) showMatches(pRes, pIn.value.trim(), (c) => { pIn.value = `${c.nombre} — ${c.cedula}`; loadColab(c.id); }); });
        picker?.querySelector('[data-picker-clear]')?.addEventListener('click', () => { if (pIn) pIn.value = ''; if (pRes) pRes.hidden = true; setColab(null, null); banner('', ''); });

        const jIn = q('#lab-jefe-search'), jRes = q('#lab-jefe-results');
        jIn?.addEventListener('input', () => { if (!jIn.value.trim() && q('#lab-jefe-id')) q('#lab-jefe-id').value = ''; showMatches(jRes, jIn.value.trim(), (c) => { if (q('#lab-jefe-id')) q('#lab-jefe-id').value = String(c.id); jIn.value = `${c.nombre} (${c.cedula})`; }, colab?.id || 0); });
        jIn?.addEventListener('focus', () => { if (cat.colaboradores.length) showMatches(jRes, jIn.value.trim(), (c) => { if (q('#lab-jefe-id')) q('#lab-jefe-id').value = String(c.id); jIn.value = `${c.nombre} (${c.cedula})`; }, colab?.id || 0); });

        root.addEventListener('click', (e) => {
          const t = e.target.closest('[data-form-tab], [data-go-tab]');
          if (t) activateTab(t.dataset.formTab || t.dataset.goTab);
          if (picker && !picker.contains(e.target) && pRes) pRes.hidden = true;
          if (jIn && !jIn.parentElement.contains(e.target) && jRes) jRes.hidden = true;
        });

        q('#btn-imprimir-acta')?.addEventListener('click', () => global.print());
        q('#btn-volver-aprobacion')?.addEventListener('click', () => go('dot_aprobacion.html'));
        q('#acta-colaborador-select')?.addEventListener('change', (e) => cargarActa(e.target.value));
        q('#btn-cargar-acta')?.addEventListener('click', () => cargarActa());
        q('#pers-nacimiento')?.addEventListener('change', (e) => { if (q('#pers-edad')) q('#pers-edad').value = Logic().calculateAgeFromBirthdate(e.target.value); });
        q('#btn-limpiar-personal')?.addEventListener('click', () => { setColab(null, null); banner('', ''); });

        q('#form-personal')?.addEventListener('submit', async (e) => {
          e.preventDefault();
          const p = Object.fromEntries(new FormData(e.currentTarget).entries()), v = Logic().validatePersonalDotacion(p);
          if (!v.isValid) return RansaUI.notify('warning', v.errors.join(' '));
          try {
            const r = await Connection().savePersonalDotacion(p, csrf);
            const idx = cat.colaboradores.findIndex((c) => Number(c.id) === Number(r.colaborador.id));
            if (idx >= 0) cat.colaboradores[idx] = r.colaborador; else cat.colaboradores.unshift(r.colaborador);
            setColab(r.colaborador);
            RansaUI.notify('success', `${r.message} Notificación: listo para entregar dotación.`);
            banner('success', `${r.message} Notificación para entregar dotación:`, [['Ir a Info. Laboral →', 'dot_laboral.html', 'btn-sm btn-outline-primary'], ['Entregar Dotación →', 'dot_solicitud.html', 'btn-sm btn-primary']]);
            if (tabs.length) activateTab('panel-laboral');
          } catch (err) { banner('danger', err.message); }
        });

        q('#form-laboral')?.addEventListener('submit', async (e) => {
          e.preventDefault();
          const p = { ...Object.fromEntries(new FormData(e.currentTarget).entries()), colaborador_id: colab?.id || 0 }, v = Logic().validateInfoLaboral(p);
          if (!v.isValid) { if (tabs.length) activateTab('panel-personal'); return RansaUI.notify('warning', v.errors.join(' ')); }
          try {
            const r = await Connection().saveLaboralDotacion(p, csrf);
            RansaUI.notify('success', `${r.message} Continúa con la dotación que necesita.`);
            banner('success', `${r.message} Continúa con la solicitud:`, [['Ir a Necesidad de Dotación →', 'dot_solicitud.html']]);
            if (tabs.length) activateTab('panel-solicitud');
          } catch (err) { banner('danger', err.message); }
        });

        q('#sol-filtro-elemento')?.addEventListener('input', (e) => renderCatalogo(e.target.value));
        q('#form-solicitud')?.addEventListener('submit', async (e) => {
          e.preventDefault();
          const boxes = Array.from(e.currentTarget.querySelectorAll('input[name="dotacion_ids[]"]:checked'));
          const talla = q('#sol-talla-default')?.value || '', obs = q('#sol-observaciones')?.value.trim() || '';
          const p = { colaborador_id: colab?.id || 0, vigencia_id: Number(q('#sol-vigencia')?.value || 0), observaciones: obs, items: boxes.map((b) => ({ dotacion_id: Number(b.value), talla_asignada: talla, observaciones: obs })) };
          const v = Logic().validateSolicitudDotacion(p);
          if (!v.isValid) return RansaUI.notify('warning', v.errors.join(' '));
          try {
            const r = await Connection().saveSolicitudDotacion(p, csrf);
            boxes.forEach((b) => { b.checked = false; }); if (q('#sol-observaciones')) q('#sol-observaciones').value = '';
            if (colab && !standalone) this.setState({ aprobQuery: colab.cedula });
            RansaUI.notify('success', `${r.message} Notificación: solicitud enviada para aprobación.`);
            banner('success', `${r.message} Notificación: solicitud lista para aprobación:`, [['Ir a Aprobar Dotación →', 'dot_aprobacion.html']]);
            if (tabs.length) { if (q('#aprob-search') && colab) q('#aprob-search').value = colab.cedula; activateTab('panel-aprobacion'); }
          } catch (err) { banner('danger', err.message); }
        });

        let timer = null;
        q('#aprob-search')?.addEventListener('input', () => { global.clearTimeout(timer); timer = global.setTimeout(cargarAprobaciones, 220); });
        q('#aprob-estado-filter')?.addEventListener('change', cargarAprobaciones);
        q('#btn-refresh-aprobaciones')?.addEventListener('click', cargarAprobaciones);

        Connection().getDotacionBootstrap().then(async (r) => {
          csrf = r.csrf_token || ''; cat = r.catalogos || cat;
          fillSel(q('#pers-genero'), cat.generos || ['FEMENINO', 'MASCULINO'], 'Seleccionar...');
          fillSel(q('#lab-tipo-contrato'), cat.tipos_contrato || [], 'Seleccionar...');
          fillSel(q('#lab-agencia'), cat.agencias || [], 'Seleccionar...');
          fillSel(q('#lab-estado'), cat.estados || ['ACTIVO', 'RETIRADO'], null, 'ACTIVO');
          fillSel(q('#lab-empresa'), cat.empresas || [], 'Seleccionar...');
          fillSel(q('#lab-plataforma'), cat.plataformas || [], 'Seleccionar...');
          [['dl-cargos', 'cargos'], ['dl-gerencias', 'gerencias'], ['dl-centros-costo', 'centros_costo'], ['dl-nombres-centro-costo', 'nombres_centro_costo'], ['dl-tipos-costo', 'tipos_costo'], ['dl-procesos', 'procesos']].forEach(([id, k]) => {
            const dl = q(`#${id}`); if (dl) { dl.innerHTML = ''; (cat[k] || []).forEach((v) => dl.appendChild(mk('option', { value: String(v) }))); }
          });
          fillSel(q('#sol-vigencia'), (cat.vigencias || []).map((v) => ({ value: v.id, label: `${v.periodo} (${v.estado_vigencia})` })), null);
          fillSel(q('#sol-talla-default'), cat.tallas || [], 'Definir en aprobación...');
          renderCatalogo();

          const st = standalone ? {} : this.getState();
          if (!standalone && st.colabId && mod !== 'aprobacion') await loadColab(st.colabId, true);
          else if (mod === 'acta') { prepCanvas(); await cargarActa(); }
          if (mod === 'aprobacion') {
            if (st.aprobQuery && q('#aprob-search')) { q('#aprob-search').value = st.aprobQuery; this.setState({ aprobQuery: '' }); }
            await cargarAprobaciones();
          }
          if (mod === 'acta') prepCanvas();
        }).catch((e) => banner('danger', e.message));

        if (mod === 'acta' || tabs.length) cargarFirmas();
      }
    },

    /**
     * Algoritmo de filtrado de filas de tabla en vivo
     */
    filterTableRows(tableId, term, columnIndex = 1) {
      const table = document.getElementById(tableId);
      if (!table) return;

      const rows = table.getElementsByTagName('tr');
      // Empezar en 1 para saltar fila header
      for (let i = 1; i < rows.length; i++) {
        // Si es fila de footer (colspan), no ocultarla
        if (rows[i].querySelector('th[colspan]')) continue;

        const cell = rows[i].getElementsByTagName('td')[columnIndex];
        if (cell) {
          const text = cell.textContent || cell.innerText || '';
          const match = Logic().matchesSearch(text, term);
          rows[i].style.display = match ? '' : 'none';
        }
      }
    },

    /**
     * Vinculación automática de eventos del DOM en vistas cargadas dinámicamente
     */
    bindLoadedView(container) {
      const target = container || document;

      // 1. Vincular filtro de búsqueda de tablas
      const searchInput = target.querySelector('#myInput');
      if (searchInput && !searchInput.dataset.bound) {
        searchInput.dataset.bound = 'true';
        searchInput.addEventListener('input', (e) => {
          this.filterTableRows('myTable', e.target.value, 1);
        });
      }

      // 2. Prevenir submit recargador en formularios estándar
      const forms = target.querySelectorAll('form[onsubmit="return false;"]');
      forms.forEach((f) => {
        if (!f.dataset.bound) {
          f.dataset.bound = 'true';
          f.addEventListener('submit', (e) => e.preventDefault());
        }
      });

      // 3. Vincular módulo de colaboradores, dotación y firma
      this.colaboradores.bind(target);
    },

    /**
     * Inicialización global de la capa de UI
     */
    init() {
      // Escuchar eventos de carga de fragmentos dinámicos en el contenedor
      document.addEventListener('ransa:fragment-loaded', (e) => {
        this.bindLoadedView(e.detail && e.detail.container);
      });

      // Delegación de eventos para enlaces de navegación del sidebar
      document.addEventListener('click', (e) => {
        const link = e.target.closest('[data-app-url], .js-app-link');
        if (link) {
          e.preventDefault();
          const url = link.getAttribute('data-app-url') || link.getAttribute('href');
          if (url && url !== '#' && !url.startsWith('javascript:')) {
            Connection().loadFragment(url, {}, 'contenedor');
          }
        }
      });

      // Vinculación inicial de la vista actual
      if (document.readyState !== 'loading') {
        this.bindLoadedView(document);
      } else {
        document.addEventListener('DOMContentLoaded', () => this.bindLoadedView(document));
      }
    }
  };

  // Exponer globalmente
  global.RansaUI = RansaUI;

  // Auto-iniciar la capa de UI
  RansaUI.init();

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = RansaUI;
  }
})(typeof window !== 'undefined' ? window : globalThis);
