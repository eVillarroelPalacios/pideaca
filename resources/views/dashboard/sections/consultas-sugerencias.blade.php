@php
    // Estadisticas reales desde DashboardController ($visitStats). Fallback
    // a vacio si la seccion se renderiza sin esas variables.
    $visitStats = $visitStats ?? ['total' => 0, 'today' => 0, 'dailyAvg' => 0, 'ranges' => []];
    $visitRanges = $visitStats['ranges'] ?? [];
    $visitDefault = $visitRanges['d7'] ?? ['countries' => [], 'days' => [], 'top' => []];
    $visitCountries = $visitDefault['countries'] ?? [];
    $visitTop = $visitDefault['top'] ?? [];
@endphp
            <section id="dash-consultas-sugerencias" class="dash-section" data-ci-mode="{{ (($user->isAdminPrincipal() ?? false) || ($user->isSupportAssistant() ?? false)) ? 'bandeja' : 'mine' }}" data-ci-user-id="{{ $user->id ?? '' }}" data-ci-admin="{{ ($user->isAdminPrincipal() ?? false) ? '1' : '0' }}" style="display:none;max-width:1200px;margin:24px auto;padding:0 20px;">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:10px;">
                    <div>
                        <h2 style="font-size:18px;font-weight:700;color:#0c2a4d;margin:0;">{{ $page->description }}</h2>
                        <p id="ci-subtitle" style="font-size:13px;color:#6b7280;margin:4px 0 0;">Mensajes enviados desde el formulario de contacto del sitio</p>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center;">
                    @if($user->isAdminPrincipal() ?? false)
                    <button type="button" onclick="openAssignModal()" style="background:#ffffff;border:1px solid #0c2a4d;border-radius:4px;padding:8px 14px;cursor:pointer;color:#0c2a4d;display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600;white-space:nowrap;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path stroke-linecap="round" stroke-linejoin="round" d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        Asignar a Asistentes
                    </button>
                    <button type="button" onclick="openCountryVisitsModal()" style="background:#ea580c;border:1px solid #ea580c;border-radius:4px;padding:8px 14px;cursor:pointer;color:#ffffff;display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600;white-space:nowrap;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                        Ver Visitas por País
                    </button>
                    @endif
                    </div>
                </div>

                <div id="ci-filters" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px;">
                    <label for="ci-filter-status" style="font-size:12px;font-weight:600;color:#374151;">Estado</label>
                    <select id="ci-filter-status" onchange="setContactInquiryFilter(this.value)" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:4px;background:#fff;color:#374151;font-size:12px;font-weight:600;cursor:pointer;outline:none;">
                        <option value="all">Todas (0)</option>
                        <option value="new">Nuevas (0)</option>
                        <option value="in_progress">En proceso (0)</option>
                        <option value="resolved">Resueltas (0)</option>
                        <option value="closed">Cerradas (0)</option>
                    </select>
                    <label for="ci-filter-type" style="font-size:12px;font-weight:600;color:#374151;">Categoría</label>
                    <select id="ci-filter-type" onchange="setContactInquiryTypeFilter(this.value)" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:4px;background:#fff;color:#374151;font-size:12px;font-weight:600;cursor:pointer;outline:none;">
                        <option value="all">Todas</option>
                        <option value="consulta">Consulta</option>
                        <option value="sugerencia">Sugerencia</option>
                        <option value="reclamo">Reclamo</option>
                        <option value="pedido">Pedido / servicio</option>
                        <option value="pagos">Pagos</option>
                        <option value="cuenta">Cuenta</option>
                        <option value="error_app">Error de la app</option>
                        <option value="rubro">Rubro / zona</option>
                        <option value="otro">Otro</option>
                    </select>
                    <span id="ci-role-filter-wrap" style="display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <label for="ci-filter-role" style="font-size:12px;font-weight:600;color:#374151;">Rol</label>
                    <select id="ci-filter-role" onchange="setContactInquiryRoleFilter(this.value)" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:4px;background:#fff;color:#374151;font-size:12px;font-weight:600;cursor:pointer;outline:none;">
                        <option value="all">Todos</option>
                        <option value="visitante">Visitante</option>
                        <option value="cliente">Cliente</option>
                        <option value="prestador">Prestador</option>
                        <option value="comercio">Comercio</option>
                        <option value="repartidor">Repartidor</option>
                        <option value="admin">Admin</option>
                    </select>
                    </span>
                    <label for="ci-filter-priority" style="font-size:12px;font-weight:600;color:#374151;">Prioridad</label>
                    <select id="ci-filter-priority" onchange="setContactInquiryPriorityFilter(this.value)" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:4px;background:#fff;color:#374151;font-size:12px;font-weight:600;cursor:pointer;outline:none;">
                        <option value="all">Todas</option>
                        <option value="normal">Normal</option>
                        <option value="urgent">Urgente</option>
                    </select>
                    @if($user->isAdminPrincipal() ?? false)
                    <span id="ci-assignee-filter-wrap" style="display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <label for="ci-filter-assignee" style="font-size:12px;font-weight:600;color:#374151;">Asistente Asignado</label>
                    <select id="ci-filter-assignee" onchange="setContactInquiryAssigneeFilter(this.value)" style="padding:6px 12px;border:1px solid #d1d5db;border-radius:4px;background:#fff;color:#374151;font-size:12px;font-weight:600;cursor:pointer;outline:none;">
                        <option value="all">Todos</option>
                        <option value="unassigned">Sin asignar</option>
                    </select>
                    </span>
                    @endif
                </div>

                <div style="background:white;border:1px solid #e5e7eb;border-radius:0;overflow:hidden;">
                    <div style="padding:12px 16px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap;">
                        <button type="button" id="ci-new-toggle" onclick="toggleContactInquiryForm()" style="padding:7px 14px;background:#047857;border:1px solid #047857;border-radius:4px;font-size:12px;font-weight:700;cursor:pointer;color:#fff;">+ Nuevo caso</button>
                    </div>
                    <div id="ci-new-form" style="display:none;padding:16px;border-bottom:1px solid #e5e7eb;background:#f8fafc;">
                        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
                            <div style="flex:1 1 180px;">
                                <label for="ci-new-type" style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Categoría</label>
                                <select id="ci-new-type" style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;background:#fff;outline:none;">
                                    <option value="consulta">Consulta</option>
                                    <option value="sugerencia">Sugerencia</option>
                                    <option value="reclamo">Reclamo</option>
                                    <option value="pedido">Pedido / servicio</option>
                                    <option value="pagos">Pagos</option>
                                    <option value="cuenta">Cuenta</option>
                                    <option value="error_app">Error de la app</option>
                                    <option value="rubro">Rubro / zona</option>
                                    <option value="otro">Otro</option>
                                </select>
                            </div>
                            <div style="flex:1 1 140px;">
                                <label for="ci-new-priority" style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Prioridad</label>
                                <select id="ci-new-priority" style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;background:#fff;outline:none;">
                                    <option value="normal">Normal</option>
                                    <option value="urgent">Urgente</option>
                                </select>
                            </div>
                            <div style="flex:1 1 200px;">
                                <label for="ci-new-related" style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Pedido linkeado (opcional: tipo + número)</label>
                                <div style="display:flex;gap:6px;">
                                    <select id="ci-new-related-source" style="padding:8px 10px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;background:#fff;outline:none;">
                                        <option value="">Sin linkear</option>
                                        <option value="service">Servicio</option>
                                        <option value="commerce">Comercio</option>
                                    </select>
                                    <input id="ci-new-related-id" type="number" min="1" placeholder="#" style="flex:1;padding:8px 10px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;outline:none;" />
                                </div>
                            </div>
                        </div>
                        <label for="ci-new-message" style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Mensaje</label>
                        <textarea id="ci-new-message" rows="3" placeholder="Contanos qué pasó…" style="width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;resize:vertical;outline:none;"></textarea>
                        <div style="display:flex;gap:8px;align-items:center;margin-top:8px;flex-wrap:wrap;">
                            <label for="ci-new-photo" style="font-size:12px;font-weight:600;color:#374151;">📎 Foto (opcional)</label>
                            <input id="ci-new-photo" type="file" accept="image/*" style="font-size:12px;" />
                            <button type="button" id="ci-new-send" onclick="submitContactInquiryCase()" style="margin-left:auto;padding:8px 16px;background:#D24C19;border:1px solid #D24C19;border-radius:4px;font-size:13px;font-weight:700;cursor:pointer;color:#fff;">Enviar caso</button>
                        </div>
                        <p id="ci-new-msg" style="font-size:12px;margin:8px 0 0;display:none;"></p>
                    </div>
                    <div id="ci-loading" style="padding:40px;text-align:center;">
                        <p style="font-size:13px;color:#6b7280;">Cargando consultas...</p>
                    </div>
                    <div id="ci-empty" style="display:none;padding:40px;text-align:center;">
                        <p style="font-size:13px;color:#6b7280;">No se encontraron consultas.</p>
                    </div>
                    <div id="ci-table-wrap" style="display:none;overflow-x:auto;">
                        <table style="width:100%;border-collapse:collapse;">
                            <thead>
                                <tr style="background:linear-gradient(180deg,#0c2a4d 0%,#071a30 100%);">
                                    <th style="padding:10px 12px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Usuarios / Clientes</th>
                                    <th style="padding:10px 12px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Info</th>
                                    @if($user->isAdminPrincipal() ?? false)
                                    <th style="padding:10px 12px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Asistente Asignado</th>
                                    @endif
                                    <th style="padding:10px 12px;text-align:center;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="ci-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </section>

            <div id="ci-detail-overlay" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:200;align-items:center;justify-content:center;">
                <div style="background:white;border-radius:0;width:100%;max-width:620px;margin:20px;box-shadow:0 8px 32px rgba(0,0,0,0.2);max-height:90vh;overflow-y:auto;">
                    <div style="padding:16px 20px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;">
                        <h3 style="font-size:16px;font-weight:700;color:#0c2a4d;margin:0;">Detalle de la consulta</h3>
                        <button onclick="closeContactInquiryDetail()" style="background:none;border:none;cursor:pointer;padding:4px;color:#6b7280;font-size:18px;line-height:1;">&times;</button>
                    </div>
                    <div style="padding:20px;">
                        <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
                            <div style="flex:1 1 200px;">
                                <p style="font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;margin:0 0 2px;">Cliente</p>
                                <p id="ci-detail-name" style="font-size:14px;font-weight:600;color:#1f2937;margin:0;"></p>
                                <p id="ci-detail-role" style="font-size:11px;color:#64748b;margin:2px 0 0;"></p>
                            </div>
                            <div style="flex:1 1 200px;">
                                <p style="font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;margin:0 0 2px;">Correo</p>
                                <a id="ci-detail-email" href="#" style="font-size:14px;color:#D24C19;font-weight:600;text-decoration:none;word-break:break-all;"></a>
                            </div>
                            <div style="flex:1 1 120px;">
                                <p style="font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;margin:0 0 2px;">Tipo</p>
                                <p id="ci-detail-type" style="font-size:14px;font-weight:600;color:#1f2937;margin:0;"></p>
                                <p id="ci-detail-priority" style="font-size:11px;font-weight:700;margin:2px 0 0;"></p>
                            </div>
                            <div style="flex:1 1 140px;">
                                <p style="font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;margin:0 0 2px;">Fecha</p>
                                <p id="ci-detail-date" style="font-size:14px;color:#1f2937;margin:0;"></p>
                            </div>
                            <div style="flex:1 1 140px;">
                                <p style="font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;margin:0 0 2px;">Asistente del usuario</p>
                                <p id="ci-detail-assistant" style="font-size:14px;font-weight:600;color:#1f2937;margin:0;">—</p>
                            </div>
                        </div>

                        <div style="margin-bottom:16px;">
                            <p style="font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;margin:0 0 4px;">Mensaje</p>
                            <div id="ci-detail-message" style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:4px;padding:12px;font-size:13px;color:#374151;line-height:1.6;white-space:pre-wrap;word-break:break-word;"></div>
                            <div id="ci-detail-extra" style="margin-top:8px;font-size:12px;color:#64748b;"></div>
                        </div>

                        <div style="margin-bottom:16px;">
                            <p style="font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;margin:0 0 4px;">Conversación</p>
                            <div id="ci-detail-thread" style="display:flex;flex-direction:column;gap:8px;max-height:260px;overflow-y:auto;"></div>
                            <div style="display:flex;gap:8px;margin-top:8px;">
                                <textarea id="ci-detail-reply-body" rows="2" placeholder="Escribí tu respuesta…" style="flex:1;padding:8px 10px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;resize:vertical;outline:none;"></textarea>
                                <button type="button" id="ci-detail-send" onclick="sendContactInquiryReply()" style="padding:8px 14px;background:#0c2a4d;border:1px solid #0c2a4d;border-radius:4px;font-size:13px;font-weight:600;cursor:pointer;color:#fff;white-space:nowrap;align-self:flex-end;">Responder</button>
                            </div>
                        </div>

                        <div style="display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
                            <div style="flex:1 1 220px;">
                                <label for="ci-detail-status" style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Estado</label>
                                <select id="ci-detail-status" style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;outline:none;background:white;">
                                    <option value="new">Nueva</option>
                                    <option value="in_progress">En proceso</option>
                                    <option value="resolved">Resuelta</option>
                                    <option value="closed">Cerrada</option>
                                </select>
                            </div>
                            <a id="ci-detail-reply" href="#" style="padding:9px 14px;background:#ffffff;border:1px solid #d1d5db;border-radius:4px;font-size:13px;font-weight:600;color:#0c2a4d;text-decoration:none;white-space:nowrap;">Responder por correo</a>
                        </div>

                        <p id="ci-detail-msg" style="font-size:12px;margin:0 0 12px;display:none;"></p>
                    </div>
                    <div style="padding:12px 20px;border-top:1px solid #e5e7eb;display:flex;gap:8px;justify-content:flex-end;">
                        <button type="button" onclick="closeContactInquiryDetail()" style="padding:8px 16px;background:#f3f4f6;border:1px solid #d1d5db;border-radius:4px;font-size:13px;font-weight:500;cursor:pointer;color:#374151;">Cerrar</button>
                        <button type="button" id="ci-detail-save" onclick="saveContactInquiryStatus()" style="padding:8px 16px;background:#D24C19;border:1px solid #D24C19;border-radius:4px;font-size:13px;font-weight:600;cursor:pointer;color:white;">Guardar estado</button>
                    </div>
                </div>
            </div>

            @if($user->isAdminPrincipal() ?? false)
            {{-- Modal: Asignar Clientes a Asistentes (solo Admin) --}}
            <div id="ci-assign-overlay" onclick="if(event.target===this)closeAssignModal()" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:200;align-items:center;justify-content:center;padding:16px;">
                <div style="background:white;border-radius:8px;width:100%;max-width:860px;box-shadow:0 8px 32px rgba(0,0,0,0.2);max-height:90vh;overflow-y:auto;" role="dialog" aria-modal="true" aria-label="Asignar Clientes a Asistentes">
                    <div style="padding:16px 20px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;background:linear-gradient(180deg,#0c2a4d 0%,#071a30 100%);border-radius:8px 8px 0 0;">
                        <h3 style="font-size:16px;font-weight:700;color:#ffffff;margin:0;">Asignar Clientes a Asistentes</h3>
                        <button onclick="closeAssignModal()" style="background:none;border:none;cursor:pointer;padding:4px;color:#ffffff;font-size:18px;line-height:1;">&times;</button>
                    </div>
                    <div style="padding:20px;">
                        <div style="margin-bottom:12px;">
                            <label for="ci-assign-assistant" style="display:block;font-size:12px;font-weight:700;color:#0c2a4d;margin-bottom:4px;">Seleccionar Asistente (Usuario secundario)</label>
                            <select id="ci-assign-assistant" onchange="onAssignModalAssigneeChange(this.value)" style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;outline:none;background:white;">
                                <option value="">Elegir asistente...</option>
                            </select>
                        </div>
                        <p style="font-size:12px;font-weight:700;color:#0c2a4d;margin:0 0 4px;">Filtrar Usuarios por:</p>
                        <div style="display:flex;gap:8px;margin-bottom:12px;" role="tablist" aria-label="Vista del modal">
                            <button type="button" id="ci-assign-view-users" onclick="setAssignModalView('users')" style="padding:7px 14px;border-radius:9999px;font-size:12px;font-weight:700;cursor:pointer;background:#0c2a4d;border:1px solid #0c2a4d;color:#ffffff;">Usuarios</button>
                            <button type="button" id="ci-assign-view-visitors" onclick="setAssignModalView('visitors')" style="padding:7px 14px;border-radius:9999px;font-size:12px;font-weight:700;cursor:pointer;background:#ffffff;border:1px solid #d1d5db;color:#374151;">Solo visitantes</button>
                        </div>
                        <div id="ci-assign-filters" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px;">
                            <div style="flex:1 1 200px;">
                                <label for="ci-assign-filter-type" style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Tipo de usuario</label>
                                <select id="ci-assign-filter-type" onchange="renderAssignModalUsers()" style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;outline:none;background:white;">
                                    <option value="all">Todos</option>
                                </select>
                            </div>
                            <div style="flex:1 1 200px;">
                                <label for="ci-assign-filter-status" style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;">Status</label>
                                <select id="ci-assign-filter-status" onchange="renderAssignModalUsers()" style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:4px;font-size:13px;outline:none;background:white;">
                                    <option value="all">Todos</option>
                                </select>
                            </div>
                        </div>
                        <div id="ci-assign-loading" style="padding:24px;text-align:center;">
                            <p style="font-size:13px;color:#6b7280;">Cargando usuarios...</p>
                        </div>
                        <div id="ci-assign-empty" style="display:none;padding:24px;text-align:center;">
                            <p style="font-size:13px;color:#6b7280;">No hay usuarios con esos filtros.</p>
                        </div>
                        <div id="ci-assign-table-wrap" style="display:none;overflow-x:auto;border:1px solid #e5e7eb;border-radius:4px;">
                            <table style="width:100%;border-collapse:collapse;">
                                <thead id="ci-assign-head-users">
                                    <tr style="background:linear-gradient(180deg,#0c2a4d 0%,#071a30 100%);">
                                        <th style="padding:8px 10px;text-align:center;width:36px;"><input type="checkbox" id="ci-assign-select-all" onchange="toggleAssignModalUsers(this.checked)" title="Marcar/desmarcar todos" style="cursor:pointer;width:15px;height:15px;accent-color:#D24C19;"></th>
                                        <th style="padding:8px 10px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Usuario</th>
                                        <th style="padding:8px 10px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Tipo / Rol</th>
                                        <th style="padding:8px 10px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Status</th>
                                        <th style="padding:8px 10px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Asistente Actual</th>
                                    </tr>
                                </thead>
                                <thead id="ci-assign-head-visitors" style="display:none;">
                                    <tr style="background:linear-gradient(180deg,#0c2a4d 0%,#071a30 100%);">
                                        <th style="padding:8px 10px;text-align:center;width:36px;"><input type="checkbox" id="ci-assign-select-all-v" onchange="toggleAssignModalUsers(this.checked)" title="Marcar/desmarcar todos" style="cursor:pointer;width:15px;height:15px;accent-color:#D24C19;"></th>
                                        <th style="padding:8px 10px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Visitante</th>
                                        <th style="padding:8px 10px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Casos</th>
                                        <th style="padding:8px 10px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Último</th>
                                        <th style="padding:8px 10px;text-align:left;font-size:11px;font-weight:600;color:#ffffff;text-transform:uppercase;letter-spacing:0.5px;">Asistente Actual</th>
                                    </tr>
                                </thead>
                                <tbody id="ci-assign-tbody"></tbody>
                            </table>
                        </div>
                        <p id="ci-assign-msg" style="font-size:12px;margin:12px 0 0;display:none;"></p>
                    </div>
                    <div style="padding:12px 20px;border-top:1px solid #e5e7eb;display:flex;gap:8px;justify-content:flex-end;">
                        <button type="button" onclick="closeAssignModal()" style="padding:8px 16px;background:#f3f4f6;border:1px solid #d1d5db;border-radius:4px;font-size:13px;font-weight:500;cursor:pointer;color:#374151;">Cancelar</button>
                        <button type="button" id="ci-assign-save" onclick="saveAssignModal()" style="padding:8px 16px;background:#E65100;border:1px solid #E65100;border-radius:4px;font-size:13px;font-weight:700;cursor:pointer;color:white;">Guardar Asignación</button>
                    </div>
                </div>
            </div>
            @endif

            {{-- Modal: Estadísticas de Visitas por País (mock data, sin BD) --}}
            <style>
                #ci-visits-overlay { display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.55); z-index:210; align-items:center; justify-content:center; padding:16px; }
                #ci-visits-overlay.ci-open { display:flex; }
                .ci-visits-card { background:#fff; width:100%; max-width:920px; border-radius:8px; box-shadow:0 12px 40px rgba(0,0,0,.25); max-height:92vh; overflow-y:auto; }
                .ci-visits-grid { display:grid; grid-template-columns:1fr 1fr; gap:20px; padding:20px; }
                @media (max-width:768px){ .ci-visits-grid { grid-template-columns:1fr; } }
                .ci-kpi { flex:1 1 140px; background:#f8fafc; border:1px solid #e5e7eb; border-radius:8px; padding:10px 12px; }
                .ci-kpi-label { font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:.5px; margin:0 0 2px; }
                .ci-kpi-value { font-size:22px; font-weight:800; color:#0c2a4d; margin:0; }
                .ci-filter { padding:6px 12px; border:1px solid #d1d5db; border-radius:9999px; background:#fff; color:#374151; font-size:12px; font-weight:600; cursor:pointer; }
                .ci-filter.ci-active { background:#0c2a4d; border-color:#0c2a4d; color:#fff; }
                .ci-toptable { width:100%; border-collapse:collapse; font-size:12px; }
                .ci-toptable th { text-align:left; font-size:10.5px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:.5px; padding:6px 8px; border-bottom:1px solid #e5e7eb; }
                .ci-toptable td { padding:5px 8px; border-bottom:1px solid #f3f4f6; color:#1f2937; }
                .ci-toptable tr:last-child td { border-bottom:none; }
                .ci-toptable .num { text-align:right; font-variant-numeric:tabular-nums; }
                .ci-toptable .mono { font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size:11px; }
            </style>
            <div id="ci-visits-overlay" onclick="if(event.target===this)closeCountryVisitsModal()">
                <div class="ci-visits-card" role="dialog" aria-modal="true" aria-label="Estadísticas de Visitas por País">
                    <div style="padding:16px 20px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;">
                        <h3 style="font-size:16px;font-weight:700;color:#0c2a4d;margin:0;">Estadísticas de Visitas por País</h3>
                        <button type="button" onclick="closeCountryVisitsModal()" aria-label="Cerrar" style="background:none;border:none;cursor:pointer;padding:4px;color:#6b7280;font-size:20px;line-height:1;">&times;</button>
                    </div>
                    <div class="ci-visits-grid">
                        <div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
                        <div class="ci-kpi"><p class="ci-kpi-label">Total de visitas</p><p class="ci-kpi-value" id="ci-kpi-total">{{ number_format($visitStats['total'] ?? 0) }}</p></div>
                        <div class="ci-kpi"><p class="ci-kpi-label">Promedio diario</p><p class="ci-kpi-value" id="ci-kpi-avg">{{ number_format($visitStats['dailyAvg'] ?? 0) }}</p></div>
                        <div class="ci-kpi"><p class="ci-kpi-label">Visitas de hoy</p><p class="ci-kpi-value" id="ci-kpi-today">{{ number_format($visitStats['today'] ?? 0) }}</p></div>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;" role="group" aria-label="Rango de visitas">
                        <button type="button" class="ci-filter" data-range="today" onclick="ciSetVisitRange('today')">Hoy</button>
                        <button type="button" class="ci-filter ci-active" data-range="d7" onclick="ciSetVisitRange('d7')">Últimos 7 días</button>
                        <button type="button" class="ci-filter" data-range="d30" onclick="ciSetVisitRange('d30')">Mensual</button>
                    </div>
                    <p style="font-size:12px;font-weight:700;color:#0c2a4d;margin:0 0 8px;text-transform:uppercase;letter-spacing:.5px;">Top 10 visitas por país e IP</p>
                    <div style="overflow-x:auto;">
                    <table class="ci-toptable" id="ci-visits-top">
                        <thead><tr><th>País</th><th>IP</th><th class="num">Visitas</th><th class="num">%</th></tr></thead>
                        <tbody id="ci-visits-top-body">
                        @forelse($visitTop as $t)
                        <tr>
                            <td><span style="font-size:14px;">{{ $t['flag'] }}</span> {{ $t['name'] }}</td>
                            <td class="mono">{{ $t['ip'] }}</td>
                            <td class="num">{{ number_format($t['visits']) }}</td>
                            <td class="num"><strong>{{ number_format((float) $t['pct'], 1) }}%</strong></td>
                        </tr>
                        @empty
                        <tr><td colspan="4" style="color:#6b7280;">Aún no hay visitas registradas.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                    </div>
                        </div>
                        <div>
                            <div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;padding:12px;">
                                <p style="font-size:12px;font-weight:700;color:#0c2a4d;margin:0 0 8px;text-transform:uppercase;letter-spacing:.5px;">Mapa mundial</p>
                                <svg viewBox="0 0 400 210" style="width:100%;height:auto;display:block;background:#eef2f7;border-radius:6px;" aria-hidden="true">
                                    <rect x="0" y="0" width="400" height="210" fill="#eef2f7"/>
                                    <g fill="#cbd5e1">
                                        <ellipse cx="95" cy="70" rx="55" ry="32"/>
                                        <ellipse cx="300" cy="60" rx="62" ry="30"/>
                                        <ellipse cx="310" cy="130" rx="45" ry="28"/>
                                        <ellipse cx="110" cy="150" rx="32" ry="38"/>
                                        <ellipse cx="215" cy="120" rx="28" ry="22"/>
                                    </g>
                                    <g stroke="#94a3b8" stroke-width="1" fill="none" opacity=".6">
                                        <ellipse cx="95" cy="70" rx="55" ry="32"/>
                                        <ellipse cx="300" cy="60" rx="62" ry="30"/>
                                    </g>
                                    <g>
                                        <circle cx="80" cy="85" r="12" fill="#ea580c" opacity=".95"><title>México</title></circle>
                                        <circle cx="80" cy="85" r="16" fill="none" stroke="#ea580c" stroke-width="2" opacity=".4"/>
                                        <circle cx="200" cy="62" r="10" fill="#0c2a4d" opacity=".95"><title>España</title></circle>
                                        <circle cx="200" cy="62" r="14" fill="none" stroke="#0c2a4d" stroke-width="2" opacity=".35"/>
                                        <circle cx="118" cy="168" r="10" fill="#f97316" opacity=".95"><title>Argentina</title></circle>
                                        <circle cx="100" cy="135" r="8" fill="#1e40af" opacity=".95"><title>Colombia</title></circle>
                                    </g>
                                    <g font-family="sans-serif" font-size="10" font-weight="bold" fill="#0c2a4d">
                                        <text id="ci-map-l0" x="80" y="112" text-anchor="middle">{{ ($visitCountries[0]['code'] ?? '—').' '.($visitCountries[0]['pct'] ?? 0).'%' }}</text>
                                        <text id="ci-map-l1" x="200" y="86" text-anchor="middle">{{ ($visitCountries[1]['code'] ?? '—').' '.($visitCountries[1]['pct'] ?? 0).'%' }}</text>
                                        <text id="ci-map-l2" x="118" y="192" text-anchor="middle">{{ ($visitCountries[2]['code'] ?? '—').' '.($visitCountries[2]['pct'] ?? 0).'%' }}</text>
                                        <text id="ci-map-l3" x="100" y="152" text-anchor="middle">{{ ($visitCountries[3]['code'] ?? '—').' '.($visitCountries[3]['pct'] ?? 0).'%' }}</text>
                                    </g>
                                </svg>
                                <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:10px;font-size:12px;color:#374151;">
                                    <span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#ea580c;margin-right:4px;"></span>Mayor tráfico</span>
                                    <span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#0c2a4d;margin-right:4px;"></span>Tráfico alto</span>
                                    <span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#cbd5e1;margin-right:4px;"></span>Base</span>
                                </div>
                            </div>
                            <p style="font-size:12px;font-weight:700;color:#0c2a4d;margin:14px 0 8px;text-transform:uppercase;letter-spacing:.5px;">Visitas por día</p>
                            <div id="ci-visits-daily" style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:6px;padding:10px 8px 4px;">
                                @php
                                    $visitDays = $visitDefault['days'] ?? [];
                                    $visitMax = max(1, (int) collect($visitDays)->max('visits'));
                                    $visitW = 300; $visitH = 110; $visitBase = 88;
                                @endphp
                                <svg viewBox="0 0 {{ $visitW }} {{ $visitH }}" style="width:100%;height:auto;display:block;" role="img" aria-label="Visitas por día">
                                    @foreach($visitDays as $i => $d)
                                        @php
                                            $bw = $visitW / max(1, count($visitDays));
                                            $bx = $i * $bw + 2;
                                            $bh = $visitMax > 0 ? max(2, round($d['visits'] / $visitMax * 64)) : 2;
                                        @endphp
                                        <rect x="{{ $bx }}" y="{{ $visitBase - $bh }}" width="{{ max(2, $bw - 4) }}" height="{{ $bh }}" rx="2" fill="#ea580c"><title>{{ $d['label'] }}: {{ $d['visits'] }} visitas</title></rect>
                                        @if(count($visitDays) <= 10 || $i % 5 === 0)
                                        <text x="{{ $bx + max(2, $bw - 4) / 2 }}" y="{{ $visitH - 4 }}" text-anchor="middle" font-size="8" fill="#64748b">{{ $d['label'] }}</text>
                                        @endif
                                    @endforeach
                                </svg>
                            </div>
                        </div>
                    </div>
                    <div style="padding:12px 20px;border-top:1px solid #e5e7eb;display:flex;justify-content:flex-end;">
                        <button type="button" onclick="closeCountryVisitsModal()" style="padding:8px 18px;background:#f3f4f6;border:1px solid #d1d5db;border-radius:4px;font-size:13px;font-weight:600;cursor:pointer;color:#374151;">Cerrar</button>
                    </div>
                </div>
            </div>
            <script>
                function openCountryVisitsModal(){ var m=document.getElementById('ci-visits-overlay'); if(m){ m.classList.add('ci-open'); document.body.style.overflow='hidden'; } }
                function closeCountryVisitsModal(){ var m=document.getElementById('ci-visits-overlay'); if(m){ m.classList.remove('ci-open'); document.body.style.overflow=''; } }
                document.addEventListener('keydown', function(e){ if(e.key==='Escape'){ closeCountryVisitsModal(); } });
                var CI_VISITS = @json($visitRanges);
                function ciFmt(n){ try { return Number(n).toLocaleString('es'); } catch(e){ return n; } }
                function ciPct1(v){ var n = Math.round(Number(v) * 10) / 10; return (isFinite(n) ? n.toFixed(1) : '0.0'); }
                function ciTopRows(top){
                    var s = '', i, t;
                    for (i = 0; i < top.length; i++) {
                        t = top[i];
                        s += '<tr><td><span style="font-size:14px;">' + t.flag + '</span> ' + t.name + '</td>'
                            + '<td class="mono">' + t.ip + '</td>'
                            + '<td class="num">' + ciFmt(t.visits) + '</td>'
                            + '<td class="num"><strong>' + ciPct1(t.pct) + '%</strong></td></tr>';
                    }
                    if (!top.length) { s = '<tr><td colspan="4" style="color:#6b7280;">Aún no hay visitas registradas.</td></tr>'; }
                    return s;
                }
                function ciVisitBars(days){
                    var W=300,H=110,base=88,n=Math.max(1,days.length),bw=W/n,max=1,i;
                    for(i=0;i<days.length;i++){ if(days[i].visits>max){ max=days[i].visits; } }
                    var s='<svg viewBox="0 0 '+W+' '+H+'" style="width:100%;height:auto;display:block;" role="img" aria-label="Visitas por día">';
                    for(i=0;i<days.length;i++){
                        var bx=(i*bw+2).toFixed(1),bh=Math.max(2,Math.round(days[i].visits/max*64)),by=base-bh,bwid=Math.max(2,bw-4);
                        s+='<rect x="'+bx+'" y="'+by+'" width="'+bwid.toFixed(1)+'" height="'+bh+'" rx="2" fill="#ea580c"><title>'+days[i].label+': '+days[i].visits+' visitas</title></rect>';
                        if(n<=10||i%5===0){ s+='<text x="'+(parseFloat(bx)+bwid/2).toFixed(1)+'" y="'+(H-4)+'" text-anchor="middle" font-size="8" fill="#64748b">'+days[i].label+'</text>'; }
                    }
                    return s+'</svg>';
                }
                function ciSetVisitRange(key){
                    var r=(CI_VISITS&&CI_VISITS[key])?CI_VISITS[key]:{countries:[],days:[],top:[]};
                    var btns=document.querySelectorAll('#ci-visits-overlay .ci-filter'),i;
                    for(i=0;i<btns.length;i++){ btns[i].classList.toggle('ci-active',btns[i].getAttribute('data-range')===key); }
                    var table=document.getElementById('ci-visits-top-body');
                    if(table){ table.innerHTML=ciTopRows(r.top||[]); }
                    var daily=document.getElementById('ci-visits-daily'); if(daily){ daily.innerHTML=ciVisitBars(r.days||[]); }
                    for(i=0;i<4;i++){
                        var lab=document.getElementById('ci-map-l'+i);
                        if(lab){ lab.textContent=r.countries[i]?(r.countries[i].code+' '+r.countries[i].pct+'%'):'—'; }
                    }
                }
            </script>
