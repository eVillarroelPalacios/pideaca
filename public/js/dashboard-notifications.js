/**
 * Campana de notificaciones del NAV (Fase campana).
 *
 * Lee/escribe user_notifications (la misma tabla que alimenta a la app
 * móvil): sin base nueva, sin tocar dashboard-app.js. Vive en su propio
 * archivo para no engordar el bundle principal.
 */
(function () {
  'use strict';

  var POLL_MS = 30000;
  var items = [];
  var polling = false;

  var ICONS = {
    support_reply: '💬',
    support_resolved: '✅',
    support_closed: '✅',
    support_assigned: '📌',
    order_assigned: '🧾',
    order_confirmed: '🧾',
    order_dispatched: '🚚',
    order_completed: '✅',
    order_cancelled: '❌',
    quote_proposal: '💰',
    rating_received: '⭐'
  };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.content : '';
  }

  function timeAgo(iso) {
    var t = new Date(iso).getTime();
    if (isNaN(t)) return '';
    var s = Math.max(0, Math.floor((Date.now() - t) / 1000));
    if (s < 60) return 'ahora mismo';
    var m = Math.floor(s / 60);
    if (m < 60) return 'hace ' + m + ' min';
    var h = Math.floor(m / 60);
    if (h < 24) return 'hace ' + h + (h === 1 ? ' hora' : ' horas');
    var d = Math.floor(h / 24);
    if (d < 30) return 'hace ' + d + (d === 1 ? ' día' : ' días');
    return new Date(t).toLocaleDateString('es-AR', { day: '2-digit', month: '2-digit', year: 'numeric' });
  }

  function toast(text, ok) {
    var el = document.getElementById('nb-toast');
    if (!el) {
      el = document.createElement('div');
      el.id = 'nb-toast';
      el.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:400;max-width:90vw;';
      document.body.appendChild(el);
    }
    el.innerHTML = '<div style="background:#0c2a4d;color:#fff;font-size:13px;font-weight:600;padding:10px 16px;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.3);">' + esc(text) + '</div>';
    el.style.display = 'block';
    clearTimeout(el._t);
    el._t = setTimeout(function () { el.style.display = 'none'; }, 3500);
  }

  function setBadge(n) {
    var badge = document.getElementById('nb-count');
    if (!badge) return;
    if (n > 0) {
      badge.textContent = n > 99 ? '99+' : String(n);
      badge.style.display = 'block';
    } else {
      badge.style.display = 'none';
    }
  }

  function renderList() {
    var box = document.getElementById('nb-list');
    if (!box) return;
    if (!items.length) {
      box.innerHTML = '<p style="font-size:13px;color:#6b7280;text-align:center;padding:28px 16px;margin:0;">Estás al día 🎉<br><span style="font-size:12px;">No tenés notificaciones nuevas.</span></p>';
      return;
    }
    var html = '';
    items.forEach(function (n) {
      var icon = ICONS[n.type] || '🔔';
      var unread = !n.read_at;
      html += '<button type="button" data-nb-id="' + n.id + '" style="display:flex;gap:10px;width:100%;text-align:left;background:' + (unread ? '#fff7ed' : '#ffffff') + ';border:none;border-bottom:1px solid #f1f5f9;padding:10px 14px;cursor:pointer;align-items:flex-start;">'
        + '<span style="font-size:18px;line-height:1.2;flex:none;">' + icon + '</span>'
        + '<span style="flex:1;min-width:0;">'
        + '<span style="display:flex;align-items:center;gap:6px;">'
        + '<strong style="font-size:13px;color:#0c2a4d;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc(n.title || 'Notificación') + '</strong>'
        + (unread ? '<span style="flex:none;width:8px;height:8px;border-radius:50%;background:#D24C19;"></span>' : '')
        + '</span>'
        + (n.body ? '<span style="display:block;font-size:12px;color:#6b7280;margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc(n.body) + '</span>' : '')
        + '<span style="display:block;font-size:11px;color:#94a3b8;margin-top:2px;">' + esc(timeAgo(n.created_at)) + '</span>'
        + '</span></button>';
    });
    box.innerHTML = html;
    var btns = box.querySelectorAll('[data-nb-id]');
    for (var i = 0; i < btns.length; i++) {
      (function (btn) {
        btn.addEventListener('click', function () {
          openNotification(Number(btn.getAttribute('data-nb-id')));
        });
      })(btns[i]);
    }
  }

  function loadRecent(silent) {
    return fetch(window.APP_BASE + '/notifications/recent', {
      headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }
    })
      .then(function (r) { return r.json().catch(function () { return {}; }); })
      .then(function (json) {
        if (!json || !json.success) {
          if (!silent) toast('No se pudieron cargar las notificaciones.', false);
          return;
        }
        items = Array.isArray(json.data) ? json.data : [];
        setBadge(Number(json.unread_count) || 0);
        renderList();
      })
      .catch(function () {
        if (!silent) toast('Error de conexión.', false);
      });
  }

  function markRead(id) {
    return fetch(window.APP_BASE + '/notifications/' + Number(id) + '/read', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({})
    }).catch(function () {});
  }

  function markAllReadUI() {
    items.forEach(function (n) { n.read_at = n.read_at || new Date().toISOString(); });
    setBadge(0);
    renderList();
  }

  window.notifMarkAll = function (e) {
    if (e) e.stopPropagation();
    fetch(window.APP_BASE + '/notifications/read-all', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({})
    })
      .then(function (r) { return r.json().catch(function () { return {}; }); })
      .then(function (json) {
        if (json && json.success) markAllReadUI();
        else toast('No se pudo actualizar.', false);
      })
      .catch(function () { toast('Error de conexión.', false); });
  };

  window.toggleNotifPanel = function (e) {
    if (e) e.stopPropagation();
    var panel = document.getElementById('nb-panel');
    if (!panel) return;
    if (panel.style.display === 'block') {
      panel.style.display = 'none';
      return;
    }
    panel.style.display = 'block';
    loadRecent(false);
  };

  document.addEventListener('click', function (e) {
    var panel = document.getElementById('nb-panel');
    if (!panel || panel.style.display !== 'block') return;
    if (e.target && e.target.closest && e.target.closest('#nb-panel,#nb-bell')) return;
    panel.style.display = 'none';
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      var panel = document.getElementById('nb-panel');
      if (panel) panel.style.display = 'none';
    }
  });

  function findNotification(id) {
    for (var i = 0; i < items.length; i++) {
      if (Number(items[i].id) === Number(id)) return items[i];
    }
    return null;
  }

  function openNotification(id) {
    var n = findNotification(id);
    var panel = document.getElementById('nb-panel');
    if (panel) panel.style.display = 'none';
    if (!n) return;
    markRead(id).then(function () {
      n.read_at = n.read_at || new Date().toISOString();
      var left = items.filter(function (x) { return !x.read_at; }).length;
      setBadge(left);
      renderList();
    });
    goToDestination(n);
  }

  function openSupportCase(inquiryId) {
    if (typeof showDashSection !== 'function') return;
    showDashSection('consultas-sugerencias');
    fetch(window.APP_BASE + '/contact-inquiries/' + Number(inquiryId) + '/detail', {
      headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }
    })
      .then(function (r) { return r.json().catch(function () { return {}; }); })
      .then(function (json) {
        if (!(json && json.success && json.data)) {
          toast('No se pudo abrir el caso.', false);
          return;
        }
        var item = json.data;
        try {
          if (typeof allContactInquiries !== 'undefined' && Array.isArray(allContactInquiries)) {
            var ix = -1;
            for (var i = 0; i < allContactInquiries.length; i++) {
              if (Number(allContactInquiries[i].id) === Number(item.id)) { ix = i; break; }
            }
            if (ix === -1) allContactInquiries.push(item);
            else allContactInquiries[ix] = item;
          }
        } catch (err) { /* sigue igual: el detalle igual abre */ }
        if (typeof openContactInquiryDetail === 'function') {
          openContactInquiryDetail(item.id);
        }
      })
      .catch(function () { toast('Error de conexión.', false); });
  }

  function flashOrder(orderId, label) {
    setTimeout(function () {
      var el = document.querySelector('[data-order-id="' + Number(orderId) + '"]');
      if (el && el.scrollIntoView) {
        try { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (err) {}
        var prev = el.style.boxShadow;
        el.style.boxShadow = '0 0 0 3px #D24C19';
        setTimeout(function () { el.style.boxShadow = prev; }, 2200);
      } else {
        toast(label + ' #' + orderId, true);
      }
    }, 600);
  }

  function sectionExists(key) {
    return !!document.getElementById('dash-' + key);
  }

  function firstExisting(keys) {
    for (var i = 0; i < keys.length; i++) {
      if (sectionExists(keys[i])) return keys[i];
    }
    return null;
  }

  function goToDestination(n) {
    var d = (n && n.data) || {};
    var show = (typeof showDashSection === 'function') ? showDashSection : null;

    // Soporte: abre el caso directo.
    if (d.inquiry_id) {
      openSupportCase(d.inquiry_id);
      return;
    }

    var orderId = typeof d.order_id === 'number' ? d.order_id : null;
    var kind = d.kind || 'service';

    // Pedidos de Mercado (comercio): cliente -> Mis pedidos, comercio -> despacho.
    if (kind === 'market' || d.order_type === 'commerce') {
      if (!show) return;
      if (sectionExists('mis-pedidos')) {
        show('mis-pedidos');
        if (orderId) flashOrder(orderId, 'Pedido');
      } else if (sectionExists('pedidos')) {
        show('pedidos');
        if (orderId) flashOrder(orderId, 'Pedido');
      } else {
        toast(n.title || 'Tenés una novedad en un pedido.', true);
      }
      return;
    }

    // Servicios del hogar: cliente -> Mis servicios, prestador -> sus tableros.
    if (orderId) {
      if (!show) return;
      var target = firstExisting(['mis-servicios', 'ordenes-servicio', 'gestionar-solicitudes', 'ordenes-gestion']);
      if (target) {
        show(target);
        flashOrder(orderId, 'Solicitud');
      } else {
        toast(n.title || 'Tenés una novedad en una solicitud.', true);
      }
      return;
    }

    // Resto (calificación, propuesta, etc.): a Mis servicios si existe.
    if (show && sectionExists('mis-servicios')) {
      show('mis-servicios');
    } else if (show && sectionExists('inicio-cliente')) {
      show('inicio-cliente');
    } else {
      toast(n.title || 'Tenés una notificación nueva.', true);
    }
  }

  function startPolling() {
    if (polling) return;
    polling = true;
    loadRecent(true);
    setInterval(function () {
      if (document.hidden) return;
      var panel = document.getElementById('nb-panel');
      if (panel && panel.style.display === 'block') return;
      loadRecent(true);
    }, POLL_MS);
  }

  document.addEventListener('DOMContentLoaded', function () {
    if (!document.getElementById('nb-bell')) return;
    startPolling();
  });
})();
