            <section id="dash-repartidor" class="dash-section" data-csrf="{{ csrf_token() }}" style="display:none;max-width:1550px;margin:10px auto;padding:0 10px;">
                @php
                    // La sección se puede incluir desde /dashboard/repartidor
                    // (con $stats) o desde el dashboard unificado (sin $stats):
                    // en ese caso se calculan acá para no romper el render.
                    if (! isset($stats)) {
                        $stats = \App\Http\Controllers\DeliveryOrderController::driverStats($user);
                    }
                    $nameParts = preg_split('/\s+/', trim($user->name));
                    $initials = strtoupper(substr($nameParts[0], 0, 1))
                        . (isset($nameParts[1]) ? strtoupper(substr($nameParts[1], 0, 1)) : '');
                    $acceptanceLabel = $stats['acceptance'] !== null ? $stats['acceptance'] . '%' : '—';
                    $ratingLabel = $stats['rating'] !== null ? number_format($stats['rating'], 1, ',', '.') : '—';
                @endphp

                <style>
                    #dash-repartidor{font-family:'Inter','Instrument Sans',system-ui,-apple-system,sans-serif;}
                    #dash-repartidor .drv-shell{background:#f1f5f9;border:1px solid #e2e8f0;border-radius:0;overflow:hidden;box-shadow:0 10px 30px rgba(15,23,42,.06);}

                    /* ── Header ── */
                    #dash-repartidor .drv-header{background:linear-gradient(180deg,#0c2a4d 0%,#071a30 100%);border-bottom:3px solid #D24C19;padding:16px 24px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;border-radius:0;}
                    #dash-repartidor .drv-brand{display:flex;align-items:center;gap:13px;}
                    #dash-repartidor .drv-logo{width:46px;height:46px;border-radius:12px;background:#fff;display:flex;align-items:center;justify-content:center;color:#D24C19;box-shadow:0 6px 16px rgba(0,0,0,.22);flex-shrink:0;}
                    #dash-repartidor .drv-logo svg{width:25px;height:25px;}
                    #dash-repartidor .drv-title{color:#fff;font-size:20px;font-weight:800;letter-spacing:-.3px;line-height:1.1;display:flex;align-items:center;gap:9px;}
                    #dash-repartidor .drv-badge{display:inline-flex;align-items:center;background:#D24C19;color:#fff;font-size:10px;font-weight:800;padding:4px 10px;border-radius:9999px;letter-spacing:.8px;line-height:1.5;}
                    #dash-repartidor .drv-subtitle{color:rgba(255,255,255,.68);font-size:12.5px;margin-top:4px;font-weight:500;}
                    #dash-repartidor .drv-head-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap;}
                    #dash-repartidor .drv-pill{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.22);color:#fff;font-size:12px;font-weight:700;padding:9px 16px;border-radius:9999px;cursor:pointer;transition:.15s;font-family:inherit;line-height:1;}
                    #dash-repartidor .drv-pill:hover{background:rgba(255,255,255,.18);}
                    #dash-repartidor .drv-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.28);flex:none;}
                    #dash-repartidor .drv-dot.paused{background:#f59e0b;box-shadow:0 0 0 3px rgba(245,158,11,.28);}
                    #dash-repartidor .drv-avatar{width:42px;height:42px;border-radius:50%;background:#D24C19;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;border:2px solid rgba(255,255,255,.38);flex-shrink:0;overflow:hidden;}
                    #dash-repartidor .drv-driver{display:flex;align-items:center;gap:10px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.18);border-radius:9999px;padding:5px 16px 5px 5px;}
                    #dash-repartidor .drv-driver-meta{display:flex;flex-direction:column;line-height:1.25;min-width:0;}
                    #dash-repartidor .drv-driver-name{color:#fff;font-size:13px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:170px;}
                    #dash-repartidor .drv-driver-id{display:inline-flex;align-items:center;width:fit-content;margin-top:2px;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.16);border-radius:9999px;padding:1px 8px;color:rgba(255,255,255,.72);font-size:10.5px;font-weight:700;letter-spacing:.7px;}

                    /* ── Barra de contexto: vehículo / zona / radar / GPS ── */
                    #dash-repartidor .drv-toolbar{display:flex;align-items:center;gap:16px;flex-wrap:wrap;padding:14px 24px;background:#fff;border-bottom:1px solid #e8edf3;}
                    #dash-repartidor .drv-tool{display:inline-flex;align-items:center;gap:8px;min-width:0;}
                    #dash-repartidor .drv-tool--grow{flex:1;min-width:220px;}
                    #dash-repartidor .drv-tool-label{font-size:10.5px;font-weight:800;letter-spacing:.8px;text-transform:uppercase;color:#94a3b8;white-space:nowrap;}
                    #dash-repartidor .drv-tool-input{font-family:inherit;font-size:13px;font-weight:700;color:#0f172a;background:#f8fafc;border:1px solid #e2e8f0;border-radius:9999px;padding:9px 16px;outline:none;transition:border-color .15s;}
                    #dash-repartidor .drv-tool-input:focus{border-color:#D24C19;}
                    #dash-repartidor .drv-tool .save-msg{align-self:center;white-space:nowrap;}
                    #dash-repartidor .drv-tool-input{width:100%;font-weight:600;}

                    /* ── Ficha del vehículo configurado (solo lectura) ── */
                    #dash-repartidor .drv-vehicle-badge{display:inline-flex;align-items:center;gap:8px;background:#0c2a4d;color:#fff;font-size:12.5px;font-weight:800;padding:9px 16px;border-radius:9999px;letter-spacing:.2px;white-space:nowrap;}
                    #dash-repartidor .drv-vehicle-plate{background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.25);border-radius:9999px;padding:3px 10px;font-size:11.5px;letter-spacing:1.2px;}
                    #dash-repartidor .drv-vehicle-edit{display:inline-flex;align-items:center;gap:6px;background:transparent;border:1px solid #cbd5e1;color:#64748b;font-size:11.5px;font-weight:700;padding:8px 14px;border-radius:9999px;cursor:pointer;font-family:inherit;transition:.15s;}
                    #dash-repartidor .drv-vehicle-edit:hover{color:#D24C19;border-color:#FED7AA;background:#FFF7ED;}
                    #dash-repartidor .drv-vehicle-edit svg{width:13px;height:13px;}
                    #dash-repartidor .drv-vehicle-setup{display:inline-flex;align-items:center;gap:7px;background:#FEF2F2;border:1px solid #FECACA;color:#B91C1C;font-size:12.5px;font-weight:800;padding:9px 16px;border-radius:9999px;cursor:pointer;font-family:inherit;transition:.15s;}
                    #dash-repartidor .drv-vehicle-setup:hover{background:#FEE2E2;}
                    #dash-repartidor .drv-vehicle-setup svg{width:15px;height:15px;}

                    /* ── KPIs ── */
                    #dash-repartidor .drv-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;padding:20px 24px 6px;}
                    #dash-repartidor .drv-kpi{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:16px 18px;display:flex;justify-content:space-between;align-items:center;gap:12px;box-shadow:0 4px 16px rgba(15,23,42,.05);}
                    #dash-repartidor .drv-kpi.accent{background:#FFF7ED;border-color:#FED7AA;}
                    #dash-repartidor .drv-kpi-label{font-size:10.5px;font-weight:800;color:#94a3b8;letter-spacing:.7px;text-transform:uppercase;line-height:1.4;}
                    #dash-repartidor .drv-kpi-body{min-width:0;flex:1;}
                    #dash-repartidor .drv-kpi-value{font-size:27px;font-weight:800;color:#0f172a;line-height:1.1;margin-top:7px;letter-spacing:-.5px;}
                    #dash-repartidor .drv-kpi-value.orange{color:#D24C19;}
                    #dash-repartidor .drv-kpi-value.green{color:#16a34a;}
                    #dash-repartidor .drv-kpi-value small{font-size:14px;font-weight:800;color:#0f172a;letter-spacing:0;}
                    #dash-repartidor .drv-kpi-value .drv-kpi-delta{font-size:13px;font-weight:800;color:#16a34a;letter-spacing:0;margin-left:4px;}
                    #dash-repartidor .drv-kpi-value .drv-kpi-goal-of{font-size:13px;font-weight:700;color:#64748b;letter-spacing:0;}
                    #dash-repartidor .drv-kpi-sub{font-size:11px;font-weight:600;color:#94a3b8;margin-top:7px;}
                    #dash-repartidor .drv-kpi-progress{height:6px;background:#e8edf3;border-radius:9999px;margin-top:10px;overflow:hidden;}
                    #dash-repartidor .drv-kpi-progress span{display:block;height:100%;background:#D24C19;border-radius:9999px;transition:width .4s ease;}
                    #dash-repartidor .drv-kpi.kpi-goal{cursor:pointer;}
                    #dash-repartidor .drv-kpi-icon{width:46px;height:46px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
                    #dash-repartidor .drv-kpi-icon svg{width:21px;height:21px;}
                    #dash-repartidor .ico-earn{background:#FFE3D0;color:#D24C19;}
                    #dash-repartidor .ico-done{background:#EEF2F7;color:#64748b;}
                    #dash-repartidor .ico-acc{background:#DCFCE7;color:#16a34a;}
                    #dash-repartidor .ico-star{background:#FFF1E4;color:#D24C19;}

                    /* ── Tabs ── */
                    #dash-repartidor .drv-tabs-wrap{padding:18px 24px 0;}
                    #dash-repartidor .drv-tabs{display:inline-flex;background:#e8edf3;border:1px solid #e2e8f0;border-radius:9999px;padding:5px;gap:4px;flex-wrap:wrap;}
                    #dash-repartidor .drv-tab{display:inline-flex;align-items:center;gap:9px;border:none;background:transparent;color:#64748b;font-size:13px;font-weight:700;padding:10px 20px;border-radius:9999px;cursor:pointer;transition:.18s;font-family:inherit;}
                    #dash-repartidor .drv-tab:hover{color:#0f172a;}
                    #dash-repartidor .drv-tab.active{background:#fff;color:#D24C19;box-shadow:0 3px 8px rgba(15,23,42,.12);}
                    #dash-repartidor .drv-count{min-width:23px;height:23px;padding:0 7px;border-radius:9999px;background:#D24C19;color:#fff;font-size:11px;font-weight:800;display:inline-flex;align-items:center;justify-content:center;}
                    #dash-repartidor .drv-tab:not(.active) .drv-count{background:#cbd5e1;color:#475569;}
                    /* Ícono de tab: solo se muestra en móvil (ver media query). */
                    #dash-repartidor .drv-tab-ico{display:none;width:18px;height:18px;flex:none;}

                    /* ── Radar row ── */
                    #dash-repartidor .drv-radar-row{display:flex;align-items:center;gap:16px;padding:16px 24px 0;flex-wrap:wrap;}
                    #dash-repartidor .drv-radar{display:inline-flex;align-items:center;gap:8px;background:#FFF7ED;border:1px solid #FED7AA;color:#D24C19;font-size:12.5px;font-weight:800;padding:9px 16px;border-radius:9999px;cursor:pointer;transition:.15s;font-family:inherit;}
                    #dash-repartidor .drv-radar:hover{background:#FFE8D6;}
                    #dash-repartidor .drv-radar.off{background:#fff;border-color:#e2e8f0;color:#94a3b8;}
                    #dash-repartidor .drv-radar svg{width:15px;height:15px;}
                    #dash-repartidor .drv-live{font-size:12.5px;color:#94a3b8;font-weight:500;display:flex;align-items:center;gap:7px;}
                    #dash-repartidor .drv-classic{margin-left:auto;font-size:12px;font-weight:700;color:#D24C19;text-decoration:none;display:inline-flex;align-items:center;gap:5px;}
                    #dash-repartidor .drv-classic:hover{text-decoration:underline;}

                    /* ── Section head ── */
                    #dash-repartidor .drv-section-head{display:flex;align-items:center;gap:11px;padding:22px 24px 6px;flex-wrap:wrap;}
                    #dash-repartidor .drv-section-dot{width:12px;height:12px;border-radius:50%;background:#D24C19;flex-shrink:0;box-shadow:0 0 0 4px rgba(210,76,25,.14);}
                    #dash-repartidor .drv-section-title{font-size:18px;font-weight:800;color:#0f172a;letter-spacing:-.3px;}
                    #dash-repartidor .drv-section-hint{margin-left:auto;font-size:12px;color:#94a3b8;font-weight:500;}
                    #dash-repartidor .drv-scroll-btn{width:36px;height:36px;border-radius:9999px;background:#fff;border:1px solid #e2e8f0;display:flex;align-items:center;justify-content:center;color:#64748b;cursor:pointer;box-shadow:0 3px 8px rgba(15,23,42,.10);transition:.15s;}
                    #dash-repartidor .drv-scroll-btn:hover{color:#D24C19;border-color:#FED7AA;transform:translateY(2px);}
                    #dash-repartidor .drv-scroll-btn svg{width:17px;height:17px;}

                    /* ── List & cards ── */
                    #dash-repartidor .drv-list{padding:14px 24px 26px;display:flex;flex-direction:column;gap:16px;}
                    #dash-repartidor .drv-card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:20px;box-shadow:0 4px 16px rgba(15,23,42,.05);transition:.18s;}
                    #dash-repartidor .drv-card:hover{box-shadow:0 10px 26px rgba(15,23,42,.09);border-color:#e2e8f0;}
                    #dash-repartidor .drv-card-top{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;}
                    #dash-repartidor .drv-order-no{font-size:11.5px;font-weight:800;color:#D24C19;background:#FFF7ED;border:1px solid #FED7AA;padding:5px 12px;border-radius:9999px;display:inline-block;letter-spacing:.2px;}
                    #dash-repartidor .drv-shop{font-size:16px;font-weight:800;color:#0f172a;margin-top:9px;letter-spacing:-.2px;}
                    #dash-repartidor .drv-shop-sub{font-size:12.5px;color:#64748b;margin-top:3px;}
                    #dash-repartidor .drv-fee{text-align:right;flex-shrink:0;}
                    #dash-repartidor .drv-fee-value{font-size:32px;font-weight:800;color:#D24C19;line-height:1;letter-spacing:-1px;}
                    #dash-repartidor .drv-fee-label{font-size:10.5px;color:#94a3b8;font-weight:700;margin-top:6px;text-transform:uppercase;letter-spacing:.6px;}

                    /* ── Route ── */
                    #dash-repartidor .drv-route{display:flex;gap:15px;margin:18px 0 6px;padding:16px;background:#f8fafc;border:1px solid #eef2f7;border-radius:12px;}
                    #dash-repartidor .drv-rail{display:flex;flex-direction:column;align-items:center;padding-top:4px;}
                    #dash-repartidor .drv-node{width:13px;height:13px;border-radius:50%;flex-shrink:0;}
                    #dash-repartidor .drv-node.origin{background:#16a34a;box-shadow:0 0 0 4px rgba(22,163,74,.16);}
                    #dash-repartidor .drv-node.dest{background:#D24C19;box-shadow:0 0 0 4px rgba(210,76,25,.16);}
                    #dash-repartidor .drv-line{width:2px;flex:1;min-height:40px;background:repeating-linear-gradient(to bottom,#cbd5e1 0 5px,transparent 5px 10px);margin:5px 0;}
                    #dash-repartidor .drv-legs{flex:1;display:flex;flex-direction:column;justify-content:space-between;gap:18px;min-width:0;}
                    #dash-repartidor .drv-leg-label{font-size:10px;font-weight:800;letter-spacing:.9px;text-transform:uppercase;color:#94a3b8;}
                    #dash-repartidor .drv-leg-main{font-size:14px;font-weight:700;color:#0f172a;margin-top:3px;overflow:hidden;text-overflow:ellipsis;}
                    #dash-repartidor .drv-leg-sub{font-size:12.5px;color:#64748b;margin-top:2px;}

                    /* ── Chips ── */
                    #dash-repartidor .drv-chips{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0 18px;}
                    #dash-repartidor .drv-chip{font-size:11px;font-weight:700;color:#475569;background:#f1f5f9;border:1px solid #e2e8f0;padding:6px 12px;border-radius:9999px;display:inline-flex;align-items:center;gap:5px;}
                    #dash-repartidor .drv-chip svg{width:12px;height:12px;}
                    #dash-repartidor .drv-chip.hot{background:#FFF7ED;border-color:#FED7AA;color:#D24C19;}
                    #dash-repartidor .drv-chip.ok{background:#F0FDF4;border-color:#BBF7D0;color:#16a34a;}

                    /* ── Buttons ── */
                    #dash-repartidor .drv-take{width:100%;background:#D24C19;color:#fff;border:none;border-radius:8px;padding:16px;font-size:15px;font-weight:800;letter-spacing:.3px;cursor:pointer;box-shadow:0 8px 20px rgba(210,76,25,.30);transition:.16s;display:flex;align-items:center;justify-content:center;gap:9px;font-family:inherit;}
                    #dash-repartidor .drv-take:hover{background:#bd4115;transform:translateY(-2px);box-shadow:0 12px 26px rgba(210,76,25,.36);}
                    #dash-repartidor .drv-take:active{transform:translateY(0);}
                    #dash-repartidor .drv-take svg{width:17px;height:17px;}

                    /* ── Viaje en curso ── */
                    #dash-repartidor .drv-section-dot.green{background:#16a34a;box-shadow:0 0 0 4px rgba(22,163,74,.15);}
                    #dash-repartidor .drv-card--trip{border:2px solid #BBF7D0;background:#fff;box-shadow:0 6px 22px rgba(22,163,74,.08);border-radius:14px;}
                    #dash-repartidor .drv-card--trip:hover{border-color:#86EFAC;box-shadow:0 12px 30px rgba(22,163,74,.13);}
                    
                    #dash-repartidor .drv-trip-top{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap;}
                    #dash-repartidor .drv-trip-left{display:flex;align-items:center;gap:10px;flex-wrap:wrap;min-width:0;}
                    #dash-repartidor .drv-badge-progress{display:inline-flex;align-items:center;gap:7px;background:#16a34a;color:#fff;font-size:11.5px;font-weight:800;padding:6px 14px;border-radius:9999px;letter-spacing:.2px;box-shadow:0 4px 10px rgba(22,163,74,.25);}
                    #dash-repartidor .drv-badge-progress .pulse{width:7px;height:7px;border-radius:50%;background:#fff;animation:drvPulse 1.4s ease-in-out infinite;}
                    @keyframes drvPulse{0%,100%{opacity:1;transform:scale(1);}50%{opacity:.45;transform:scale(.7);}}
                    #dash-repartidor .drv-gain{text-align:right;line-height:1.1;}
                    #dash-repartidor .drv-gain-label{font-size:12.5px;color:#64748b;font-weight:600;display:block;}
                    #dash-repartidor .drv-gain-value{font-size:29px;font-weight:800;color:#D24C19;letter-spacing:-.9px;}

                    #dash-repartidor .drv-steps{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:17px 0 18px;}
                    #dash-repartidor .drv-step{display:flex;align-items:center;justify-content:center;gap:7px;padding:12px 8px;border-radius:9999px;font-size:12.5px;font-weight:800;background:#eef2f7;color:#94a3b8;text-align:center;transition:.2s;letter-spacing:-.1px;}
                    #dash-repartidor .drv-step.done{background:#D24C19;color:#fff;box-shadow:0 4px 11px rgba(210,76,25,.24);}
                    #dash-repartidor .drv-step.current{background:#D24C19;color:#fff;box-shadow:0 5px 14px rgba(210,76,25,.34);}
                    #dash-repartidor .drv-step svg{width:14px;height:14px;flex-shrink:0;}

                    #dash-repartidor .drv-info{background:#f8fafc;border:1px solid #eef2f7;border-radius:12px;padding:17px 19px;display:flex;flex-direction:column;gap:15px;}
                    #dash-repartidor .drv-info-label{font-size:10.5px;font-weight:800;letter-spacing:.9px;text-transform:uppercase;color:#94a3b8;}
                    #dash-repartidor .drv-info-name{font-size:15px;font-weight:800;color:#0f172a;margin-top:5px;letter-spacing:-.2px;}
                    #dash-repartidor .drv-info-line{font-size:13px;color:#64748b;margin-top:3px;line-height:1.5;}
                    #dash-repartidor .drv-info-phone{font-size:13px;font-weight:700;color:#D24C19;margin-top:6px;display:flex;align-items:center;gap:6px;}
                    #dash-repartidor .drv-info-phone svg{width:13px;height:13px;}
                    
                    #dash-repartidor .drv-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:17px;}
                    #dash-repartidor .drv-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border-radius:9999px;padding:14px 22px;font-size:13.5px;font-weight:800;cursor:pointer;text-decoration:none;transition:.16s;font-family:inherit;border:none;}
                    #dash-repartidor .drv-btn svg{width:16px;height:16px;}
                    #dash-repartidor .drv-btn-pickup{background:#D24C19;color:#fff;box-shadow:0 6px 16px rgba(210,76,25,.30);margin-left:auto;}
                    #dash-repartidor .drv-btn-pickup:hover{background:#bd4115;transform:translateY(-1px);}
                    #dash-repartidor .drv-btn-done{background:#16a34a;color:#fff;box-shadow:0 6px 16px rgba(22,163,74,.30);margin-left:auto;}
                    #dash-repartidor .drv-btn-done:hover{background:#15803d;transform:translateY(-1px);}
                    
                    #dash-repartidor .drv-pin-row{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px;padding:14px;background:#F0FDF4;border:1px dashed #BBF7D0;border-radius:12px;}
                    #dash-repartidor .drv-pin{flex:1;min-width:170px;border:1px solid #cbd5e1;border-radius:12px;padding:14px 15px;font-size:15px;font-weight:700;letter-spacing:3px;outline:none;font-family:inherit;background:#fff;text-align:center;}
                    #dash-repartidor .drv-pin:focus{border-color:#16a34a;box-shadow:0 0 0 3px rgba(22,163,74,.14);}
                    #dash-repartidor .drv-pin-hint{font-size:11.5px;color:#64748b;width:100%;font-weight:600;}

                    /* ── Mapa de navegación en vivo (paso 2. En entrega) ── */
                    /* Reutiliza Leaflet + OSM como el mapa del cliente (fdTrack*):
                       origen = GPS vivo del repartidor, destino = cliente. */
                    #dash-repartidor .drv-nav{margin-top:17px;background:#0c2a4d;border-radius:12px;overflow:hidden;border:1px solid #0c2a4d;}
                    #dash-repartidor .drv-nav-head{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:12px 14px;}
                    #dash-repartidor .drv-nav-badge{display:inline-flex;align-items:center;gap:7px;background:#D24C19;color:#fff;font-size:12.5px;font-weight:800;padding:8px 15px;border-radius:9999px;letter-spacing:.2px;box-shadow:0 4px 10px rgba(210,76,25,.35);}
                    #dash-repartidor .drv-nav-badge.sim{background:rgba(255,255,255,.14);box-shadow:none;color:#fff;border:1px solid rgba(255,255,255,.25);}
                    #dash-repartidor .drv-nav-map{height:280px;width:100%;background:#e2e8f0;z-index:0;}
                    #dash-repartidor .drv-nav-map .leaflet-container{font:inherit;}
                    /* Blindaje contra el preflight de Tailwind (img{max-width:100%}):
                       sin esto los tiles de 256px se deforman y el mapa se ve roto. */
                    #dash-repartidor .drv-nav-map img{max-width:none !important;}
                    #dash-repartidor .drv-nav-map .leaflet-tile{max-width:none !important;}
                    #dash-repartidor .drv-nav-attr{background:rgba(12,42,77,.96);color:rgba(255,255,255,.75);font-size:10.5px;padding:7px 14px;text-align:right;}
                    #dash-repartidor .drv-nav-attr a{color:#fdba74;text-decoration:none;}
                    #dash-repartidor .drv-nav-attr a:hover{text-decoration:underline;}
                    #dash-repartidor .drv-nav-pin{display:flex;align-items:center;justify-content:center;border-radius:50%;box-shadow:0 2px 8px rgba(15,23,42,.35);border:3px solid #fff;}
                    #dash-repartidor .drv-nav-pin-dest{width:38px;height:38px;background:#ea580c;color:#fff;}
                    #dash-repartidor .drv-nav-pin-driver{width:44px;height:44px;background:#ea580c;color:#fff;font-size:22px;}
                    #dash-repartidor .drv-nav-divicon{background:none;border:none;}
                    #dash-repartidor .drv-nav-driver{transition:transform 4.8s linear;}
                    #dash-repartidor .drv-nav-label{position:absolute;left:50%;bottom:calc(100% + 6px);transform:translateX(-50%);white-space:nowrap;background:#fff;color:#0f172a;font-size:11.5px;font-weight:700;padding:5px 10px;border-radius:9999px;box-shadow:0 4px 14px rgba(15,23,42,.22);border:1px solid #e2e8f0;pointer-events:none;}

                    /* ── Empty / loading ── */
                    #dash-repartidor .drv-empty{background:#fff;border:2px dashed #e2e8f0;border-radius:14px;padding:48px 26px;text-align:center;}
                    #dash-repartidor .drv-empty-icon{width:80px;height:80px;border-radius:50%;background:#FFF1E8;display:flex;align-items:center;justify-content:center;margin:0 auto 18px;color:#D24C19;}
                    #dash-repartidor .drv-empty-icon svg{width:34px;height:34px;}
                    #dash-repartidor .drv-empty-title{font-size:18px;font-weight:800;color:#0f172a;letter-spacing:-.3px;}
                    #dash-repartidor .drv-empty-sub{font-size:13.5px;color:#94a3b8;margin-top:9px;max-width:440px;margin-left:auto;margin-right:auto;line-height:1.65;}
                    #dash-repartidor .drv-loading{padding:34px;text-align:center;color:#94a3b8;font-size:13px;font-weight:600;}

                    /* Móvil: tabs solo con ícono + contador, en una sola fila
                       centrada. En escritorio se conservan los textos completos. */
                    @media (max-width:768px){
                        #dash-repartidor .drv-tabs-wrap{display:flex;justify-content:center;}
                        #dash-repartidor .drv-tabs{display:flex;flex-wrap:nowrap;justify-content:center;width:auto;max-width:100%;}
                        #dash-repartidor .drv-tab{flex:0 0 auto;gap:8px;padding:10px 18px;}
                        #dash-repartidor .drv-tab-ico{display:block;}
                        #dash-repartidor .drv-tab-label{display:none;}
                    }

                    @media (max-width:640px){
                        #dash-repartidor .drv-header{padding:14px 16px;}
                        #dash-repartidor .drv-kpis{padding:16px 16px 4px;grid-template-columns:repeat(2,1fr);gap:10px;}
                        #dash-repartidor .drv-kpi{padding:13px;flex-direction:column;align-items:flex-start;gap:8px;}
                        #dash-repartidor .drv-tabs-wrap,#dash-repartidor .drv-radar-row,#dash-repartidor .drv-section-head,#dash-repartidor .drv-list{padding-left:16px;padding-right:16px;}
                        #dash-repartidor .drv-card{padding:16px;}
                        #dash-repartidor .drv-fee-value{font-size:26px;}
                    }
                </style>

                <div class="drv-shell">

                    {{-- ═══ Header ═══ --}}
                    <header class="drv-header">
                        <div class="drv-brand">
                            <div class="drv-logo">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                            </div>
                            <div>
                                <div class="drv-title">PideAca <span class="drv-badge">DRIVER PRO</span></div>
                                <div class="drv-subtitle">Terminal Central de Repartos</div>
                            </div>
                        </div>
                        <div class="drv-head-actions">
                            <button type="button" class="drv-pill" id="drv-conn-btn" onclick="drvToggleConnection()">
                                <span class="drv-dot" id="drv-conn-dot"></span>
                                <span id="drv-conn-text">EN LÍNEA</span>
                            </button>
                            <button type="button" class="drv-pill" id="drv-pause-btn" onclick="drvToggleConnection()">Pausar</button>
                            <div class="drv-driver">
                                <div class="drv-avatar" title="{{ $user->name }}">{{ $initials }}</div>
                                <div class="drv-driver-meta">
                                    <span class="drv-driver-name">{{ $user->name }}</span>
                                    <span class="drv-driver-id">ID: DRV-{{ str_pad((string) $user->id, 4, '0', STR_PAD_LEFT) }}</span>
                                </div>
                            </div>
                        </div>
                    </header>

                    {{-- ═══ Barra de contexto: vehículo, zona, radar y GPS ═══ --}}
                    {{-- El vehículo es el que el repartidor configuró en su perfil --}}
                    {{-- (Mi Panel > Mi Vehículo): acá se muestra como ficha de solo --}}
                    {{-- lectura, con acceso directo a la edición. --}}
                    @php
                        $hasVehicle = filled($user->vehicle_type);
                        $vehicleLabel = $user->vehicleTypeLabel();
                        $vehiclePlate = $user->vehicle_plate;
                    @endphp
                    <div class="drv-toolbar" data-vehicle-configured="{{ $hasVehicle ? '1' : '0' }}">
                        <div class="drv-tool" id="drv-vehicle-tool">
                            <span class="drv-tool-label">Vehículo:</span>
                            @if($hasVehicle)
                                <span class="drv-vehicle-badge" id="drv-vehicle-badge" title="Unidad con la que trabajás (configurada en Mi Vehículo)">
                                    🚘 {{ $vehicleLabel }}@if($vehiclePlate) • <span class="drv-vehicle-plate">{{ $vehiclePlate }}</span>@endif
                                </span>
                                <button type="button" class="drv-vehicle-edit" onclick="drvGoVehicleProfile()" title="Cambiar vehículo" aria-label="Cambiar vehículo">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"></path></svg>
                                    Cambiar
                                </button>
                            @else
                                <button type="button" class="drv-vehicle-setup" id="drv-vehicle-setup" onclick="drvGoVehicleProfile()">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4"></path><path d="M12 17h.01"></path><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path></svg>
                                    Configurar vehículo
                                </button>
                                <span class="save-msg" style="display:inline;color:#b91c1c;font-weight:700;">Configurá tu unidad antes de recibir pedidos.</span>
                            @endif
                        </div>
                        <label class="drv-tool drv-tool--grow">
                            <span class="drv-tool-label">Zona de cobertura:</span>
                            <input type="text" class="drv-tool-input" id="drv-zone" placeholder="Ej: Almagro &amp; Caballito" />
                        </label>
                        <button type="button" class="drv-radar" id="drv-radar-btn" onclick="drvToggleRadar()">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M19.07 4.93a10 10 0 0 1 0 14.14M15.54 8.46a5 5 0 0 1 0 7.07"></path></svg>
                            Radar Sonoro DiDi
                        </button>
                        <span class="drv-live" id="drv-gps"><span class="drv-dot"></span> GPS Activo (100% Precisión)</span>
                    </div>

                    {{-- ═══ KPIs ═══ --}}
                    @php
                        $goal = 8; // Meta diaria de pedidos (ajustable en el JS con click)
                        $goalDone = (int) $stats['deliveredToday'];
                        $goalPct = min(100, round(($goalDone / max(1, $goal)) * 100));
                    @endphp
                    <div class="drv-kpis">
                        <div class="drv-kpi accent">
                            <div class="drv-kpi-body">
                                <div class="drv-kpi-label">Ganancias hoy</div>
                                <div class="drv-kpi-value orange">{{ \App\Support\Money::format($stats['earningsToday']) }}
                                    <small class="drv-kpi-delta">+{{ $stats['deliveredToday'] }} {{ $stats['deliveredToday'] === 1 ? 'viaje' : 'viajes' }}</small>
                                </div>
                                <div class="drv-kpi-sub">Base: {{ \App\Support\Money::format($stats['baseToday']) }} | Propinas: {{ \App\Support\Money::format($stats['tipsToday']) }}</div>
                            </div>
                            <div class="drv-kpi-icon ico-earn">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
                            </div>
                        </div>

                        <div class="drv-kpi kpi-goal" id="drv-goal-card" title="Clic para cambiar la meta">
                            <div class="drv-kpi-body">
                                <div class="drv-kpi-label">Meta del día</div>
                                <div class="drv-kpi-value">{{ $goalDone }} <small class="drv-kpi-goal-of">de <span id="drv-goal-total">{{ $goal }}</span> pedidos</small></div>
                                <div class="drv-kpi-progress"><span id="drv-goal-bar" style="width:{{ $goalPct }}%;"></span></div>
                            </div>
                            <div class="drv-kpi-icon ico-done">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                            </div>
                        </div>

                        <div class="drv-kpi">
                            <div class="drv-kpi-body">
                                <div class="drv-kpi-label">Aceptación</div>
                                <div class="drv-kpi-value green">{{ $acceptanceLabel }}</div>
                            </div>
                            <div class="drv-kpi-icon ico-acc">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>
                            </div>
                        </div>

                        <div class="drv-kpi">
                            <div class="drv-kpi-body">
                                <div class="drv-kpi-label">Calificación repartidor</div>
                                <div class="drv-kpi-value orange">{{ $ratingLabel }} <small>★</small></div>
                            </div>
                            <div class="drv-kpi-icon ico-star">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                            </div>
                        </div>
                    </div>

                    {{-- ═══ Tabs ═══ --}}
                    <div class="drv-tabs-wrap">
                        <div class="drv-tabs">
                            <button type="button" class="drv-tab active" id="drv-tab-available" onclick="drvSwitchTab('available')" aria-label="Pedidos disponibles" title="Pedidos disponibles">
                                <svg class="drv-tab-ico" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
                                <span class="drv-tab-label">Pedidos Disponibles</span> <span class="drv-count" id="drv-count-available">0</span>
                            </button>
                            <button type="button" class="drv-tab" id="drv-tab-inprogress" onclick="drvSwitchTab('inprogress')" aria-label="En curso y asignados" title="En curso / Asignados">
                                <svg class="drv-tab-ico" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="19" r="3"></circle><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"></path><circle cx="18" cy="5" r="3"></circle></svg>
                                <span class="drv-tab-label">En Curso / Asignados</span> <span class="drv-count" id="drv-count-inprogress">0</span>
                            </button>
                        </div>
                    </div>

                    {{-- ═══ Fila auxiliar ═══ --}}
                    <div class="drv-radar-row">
                        <span class="drv-live"><span class="drv-dot" id="drv-live-dot"></span> Actualización en tiempo real</span>
                        <a class="drv-classic" href="{{ url('/delivery') }}">Panel clásico
                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                        </a>
                    </div>

                    {{-- ═══ Panel: disponibles ═══ --}}
                    <div id="drv-panel-available">
                        <div class="drv-section-head">
                            <span class="drv-section-dot"></span>
                            <span class="drv-section-title">Ofertas de Viaje para Aceptar</span>
                            <button type="button" class="drv-scroll-btn" onclick="drvScrollList()" title="Ver más" aria-label="Ver más pedidos">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><polyline points="19 12 12 19 5 12"></polyline></svg>
                            </button>
                            <span class="drv-section-hint">Prioridad según cercanía</span>
                        </div>
                        <div class="drv-list" id="dash-delivery-orders-list">
                            <div class="drv-loading">Buscando pedidos disponibles…</div>
                        </div>
                    </div>

                    {{-- ═══ Panel: en curso ═══ --}}
                    <div id="drv-panel-inprogress" style="display:none;">
                        <div class="drv-section-head">
                            <span class="drv-section-dot green"></span>
                            <span class="drv-section-title">Pedidos en Curso Asignados a Ti</span>
                            <span class="drv-section-hint">Sigue las instrucciones de entrega</span>
                        </div>
                        <div class="drv-list" id="dash-my-orders-list">
                            <div class="drv-loading">Cargando tus pedidos…</div>
                        </div>
                    </div>

                </div>

                <script>
                (function () {
                    /* ── Estado ── */
                    var radarOn = true;
                    var connected = true;
                    var lastAvailableIds = [];
                    var ZONE_KEY = 'drv_zone';
                    var GOAL_KEY = 'drv_goal';

                    /* ── Utilidades ── */
                    function money(v) {
                        if (window.fdMoney) return window.fdMoney(v);
                        return '$' + Number(v || 0).toLocaleString('es-AR', { maximumFractionDigits: 0 });
                    }
                    function esc(s) {
                        return String(s == null ? '' : s)
                            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                    }
                    function csrf() {
                        // El meta del layout solo existe dentro del dashboard;
                        // servida la sección por URL directa se usa el token
                        // propio de la sección y, en ultimo caso, la cookie
                        // XSRF-TOKEN que Laravel también valida.
                        var m = document.querySelector('meta[name="csrf-token"]');
                        if (m && m.content) return m.content;
                        var sec = document.getElementById('dash-repartidor');
                        if (sec && sec.dataset.csrf) return sec.dataset.csrf;
                        var ck = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
                        return ck ? decodeURIComponent(ck[1]) : '';
                    }
                    function addressLine(a) {
                        if (!a) return 'Sin dirección cargada';
                        var parts = [];
                        if (a.street) parts.push(a.street);
                        if (a.number) parts.push(a.number);
                        if (a.floor_apartment) parts.push(a.floor_apartment);
                        return parts.length ? parts.join(' ') : 'Sin dirección cargada';
                    }
                    function statusLabel(s) {
                        var map = {
                            pending: 'Pendiente', confirmed: 'Confirmado', in_preparation: 'En preparación',
                            on_the_way: 'En camino', delivered: 'Entregado', cancelled: 'Cancelado'
                        };
                        return map[s] || (s || '—');
                    }
                    function deliveryLabel(s) {
                        var map = { pending: 'Sin asignar', assigned: 'Asignado', on_the_way: 'En camino', delivered: 'Entregado' };
                        return map[s] || (s || '—');
                    }

                    /* ── Vehículo: acceso directo a "Mi Panel > Mi Vehículo" ── */
                    // En el dashboard unificado el panel de perfil vive en la misma
                    // página: se abre con showDashSection/showProfilePanel. Servida
                    // la sección por fuera, se redirige al dashboard.
                    window.drvGoVehicleProfile = function () {
                        if (typeof showDashSection === 'function' && typeof showProfilePanel === 'function') {
                            showDashSection('perfil');
                            showProfilePanel('vehiculo');
                            var sb = document.getElementById('profile-sidebar');
                            if (sb) sb.scrollIntoView({ behavior: 'smooth', block: 'start' });
                            return;
                        }
                        window.location.href = '{{ url("/") }}';
                    };

                    function vehicleConfigured() {
                        var bar = document.querySelector('.drv-toolbar');
                        return !bar || bar.dataset.vehicleConfigured === '1';
                    }

                    /* ── Radar sonoro ── */
                    window.drvToggleRadar = function () {
                        radarOn = !radarOn;
                        var b = document.getElementById('drv-radar-btn');
                        b.classList.toggle('off', !radarOn);
                        if (radarOn) beep(660, 0.12);
                    };
                    function beep(freq, dur) {
                        if (!radarOn) return;
                        try {
                            var Ctx = window.AudioContext || window.webkitAudioContext;
                            if (!Ctx) return;
                            if (!window.__drvCtx) window.__drvCtx = new Ctx();
                            var ctx = window.__drvCtx;
                            var osc = ctx.createOscillator(), gain = ctx.createGain();
                            osc.type = 'sine';
                            osc.frequency.value = freq || 880;
                            gain.gain.setValueAtTime(0.0001, ctx.currentTime);
                            gain.gain.exponentialRampToValueAtTime(0.18, ctx.currentTime + 0.02);
                            gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + (dur || 0.3));
                            osc.connect(gain); gain.connect(ctx.destination);
                            osc.start(); osc.stop(ctx.currentTime + (dur || 0.3) + 0.05);
                        } catch (e) { /* silencio */ }
                    }

                    /* ── Conexión ── */
                    window.drvToggleConnection = function () {
                        connected = !connected;
                        document.getElementById('drv-conn-dot').classList.toggle('paused', !connected);
                        document.getElementById('drv-conn-text').textContent = connected ? 'EN LÍNEA' : 'PAUSADO';
                        document.getElementById('drv-pause-btn').textContent = connected ? 'Pausar' : 'Reanudar';
                        document.getElementById('drv-live-dot').style.background = connected ? '#22c55e' : '#f59e0b';
                    };

                    /* ── Barra de contexto: vehículo (ficha de solo lectura) y zona (local) ── */
                    // El vehículo se muestra como ficha informativa tomada del perfil;
                    // su edición vive en "Mi Panel > Mi Vehículo" (drvGoVehicleProfile).
                    function initToolbar() {
                        var z = document.getElementById('drv-zone');
                        try {
                            if (localStorage.getItem(ZONE_KEY) && z) z.value = localStorage.getItem(ZONE_KEY);
                        } catch (e) { /* sin storage */ }
                        if (z) z.addEventListener('input', function () {
                            try { localStorage.setItem(ZONE_KEY, z.value); } catch (e) {}
                        });
                    }

                    /* ── GPS: estado de precisión en la barra + watcher en vivo ── */
                    // El watcher alimenta drvLivePos para el mapa de navegación
                    // (paso 2. En entrega): cada fix mueve el marcador, recorta
                    // la ruta restante y refresca el badge de distancia/ETA.
                    var drvLivePos = null; // {lat, lng, acc} o null sin señal
                    var drvWatchStarted = false;
                    function initGps() {
                        var el = document.getElementById('drv-gps');
                        if (!el) return;
                        if (!navigator.geolocation) {
                            el.innerHTML = '<span class="drv-dot paused"></span> GPS no disponible';
                            return;
                        }
                        navigator.geolocation.getCurrentPosition(function (pos) {
                            var acc = Math.round(pos.coords.accuracy);
                            el.innerHTML = '<span class="drv-dot"></span> GPS Activo (' + acc + 'm de precisión)';
                        }, function () {
                            el.innerHTML = '<span class="drv-dot paused"></span> GPS sin señal';
                        }, { enableHighAccuracy: true, timeout: 8000 });
                        drvWatchStart();
                    }
                    function drvWatchStart() {
                        if (drvWatchStarted || !navigator.geolocation) return;
                        drvWatchStarted = true;
                        try {
                            navigator.geolocation.watchPosition(function (pos) {
                                drvLivePos = {
                                    lat: pos.coords.latitude,
                                    lng: pos.coords.longitude,
                                    acc: Math.round(pos.coords.accuracy || 0)
                                };
                                var el = document.getElementById('drv-gps');
                                if (el) el.innerHTML = '<span class="drv-dot"></span> GPS Activo (' + drvLivePos.acc + 'm de precisión)';
                                drvNavRefreshAll();
                            }, function () {
                                var el = document.getElementById('drv-gps');
                                if (el && !drvLivePos) el.innerHTML = '<span class="drv-dot paused"></span> GPS sin señal';
                            }, { enableHighAccuracy: true, maximumAge: 5000, timeout: 15000 });
                        } catch (e) { /* sin watcher: el mapa usa el fallback */ }
                    }

                    /* ── Meta del día: clic para ajustar ── */
                    function initGoal() {
                        var card = document.getElementById('drv-goal-card');
                        var totalEl = document.getElementById('drv-goal-total');
                        var bar = document.getElementById('drv-goal-bar');
                        if (!card || !totalEl || !bar) return;
                        var goal = 8;
                        try {
                            var stored = parseInt(localStorage.getItem(GOAL_KEY), 10);
                            if (stored > 0) goal = stored;
                        } catch (e) {}
                        var done = parseInt(card.querySelector('.drv-kpi-value').textContent, 10) || 0;
                        function paint() {
                            totalEl.textContent = goal;
                            bar.style.width = Math.min(100, Math.round((done / Math.max(1, goal)) * 100)) + '%';
                        }
                        paint();
                        card.addEventListener('click', function () {
                            var val = prompt('Meta de pedidos del día:', goal);
                            var n = parseInt(val, 10);
                            if (n > 0) {
                                goal = n;
                                try { localStorage.setItem(GOAL_KEY, String(goal)); } catch (e) {}
                                paint();
                            }
                        });
                    }

                    /* ── Tabs ── */
                    window.drvSwitchTab = function (tab) {
                        var av = tab === 'available';
                        document.getElementById('drv-tab-available').classList.toggle('active', av);
                        document.getElementById('drv-tab-inprogress').classList.toggle('active', !av);
                        document.getElementById('drv-panel-available').style.display = av ? 'block' : 'none';
                        document.getElementById('drv-panel-inprogress').style.display = av ? 'none' : 'block';
                        if (!av) { loadMyOrders(); setTimeout(drvNavInvalidate, 60); } else loadAvailable();
                    };
                    window.drvScrollList = function () {
                        var el = document.getElementById('dash-delivery-orders-list');
                        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    };

                    /* ── Tarjeta de pedido disponible ── */
                    function cardHtml(o) {
                        var shop = o.provider || {};
                        var addr = o.address || {};
                        var fee = money(o.delivery_fee || 500);
                        return ''
                            + '<article class="drv-card">'
                            +   '<div class="drv-card-top">'
                            +     '<div style="min-width:0;">'
                            +       '<span class="drv-order-no">#' + esc(o.order_number || o.id) + '</span>'
                            +       '<div class="drv-shop">' + esc(shop.business_name || 'Comercio') + '</div>'
                            +       '<div class="drv-shop-sub">' + esc(shop.zone || 'Zona de entrega') + '</div>'
                            +     '</div>'
                            +     '<div class="drv-fee">'
                            +       '<div class="drv-fee-value">' + fee + '</div>'
                            +       '<div class="drv-fee-label">Tarifa de envío</div>'
                            +     '</div>'
                            +   '</div>'

                            +   '<div class="drv-route">'
                            +     '<div class="drv-rail"><span class="drv-node origin"></span><span class="drv-line"></span><span class="drv-node dest"></span></div>'
                            +     '<div class="drv-legs">'
                            +       '<div>'
                            +         '<div class="drv-leg-label">Origen · Recogida</div>'
                            +         '<div class="drv-leg-main">' + esc(shop.business_name || 'Restaurante') + '</div>'
                            +         '<div class="drv-leg-sub">' + esc(shop.zone || 'Punto de retiro del pedido') + '</div>'
                            +       '</div>'
                            +       '<div>'
                            +         '<div class="drv-leg-label">Destino · Cliente</div>'
                            +         '<div class="drv-leg-main">' + esc(addressLine(addr)) + '</div>'
                            +         '<div class="drv-leg-sub">' + esc(addr.postal_code || 'Entrega a domicilio') + '</div>'
                            +       '</div>'
                            +     '</div>'
                            +   '</div>'

                            +   '<div class="drv-chips">'
                            +     '<span class="drv-chip hot">' + esc(statusLabel(o.status)) + '</span>'
                            +     '<span class="drv-chip">Pago: ' + esc(o.payment_method || 'efectivo') + '</span>'
                            +     (o.total ? '<span class="drv-chip">Total ' + money(o.total) + '</span>' : '')
                            +   '</div>'

                            +   '<button type="button" class="drv-take" onclick="drvTakeOrder(' + o.id + ')">'
                            +     '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>'
                            +     'Tomar pedido'
                            +   '</button>'
                            + '</article>';
                    }

                    /* ── Helpers de la tarjeta de viaje ── */
                    function stepIndexOf(status) {
                        if (status === 'delivered') return 3;
                        if (status === 'picked_up' || status === 'on_the_way') return 2;
                        return 1;
                    }
                    function addrLocality(a) {
                        if (!a) return '';
                        var bits = [];
                        if (a.region && a.region.name) bits.push(a.region.name);
                        else if (a.postal_code) bits.push(a.postal_code);
                        if (a.department && a.department.name && bits.indexOf(a.department.name) === -1) bits.push(a.department.name);
                        if (a.province && a.province.name && bits.indexOf(a.province.name) === -1) bits.push(a.province.name);
                        return bits.join(', ');
                    }
                    function addrFull(a) {
                        if (!a) return 'Sin dirección cargada';
                        var line = [a.street, a.number].filter(Boolean).join(' ');
                        if (a.floor_apartment) line += (line ? ', ' : '') + a.floor_apartment;
                        var loc = addrLocality(a);
                        return [line, loc].filter(Boolean).join(', ') || 'Sin dirección cargada';
                    }

                    /* ── Navegación en vivo del repartidor (paso 2. En entrega) ── */
                    // Misma librería y estilo que el mapa del cliente (fdTrack*):
                    // Leaflet + OSM, polilínea naranja, pins redondos y badge
                    // con distancia/ETA. Origen = GPS vivo del watcher; sin
                    // señal se usa el punto de retiro (o punto simulado cercano)
                    // para que el mapa siempre se visualice sin romperse.
                    var drvNavMaps = {}; // orderId -> {map, driver, route, dest, order}
                    function drvNavNum(v) {
                        var n = parseFloat(v);
                        return isFinite(n) ? n : null;
                    }
                    function drvNavDest(o) {
                        var a = o ? o.address : null;
                        var la = a ? drvNavNum(a.latitude) : null;
                        var ln = a ? drvNavNum(a.longitude) : null;
                        return (la === null || ln === null) ? null : { lat: la, lng: ln };
                    }
                    function drvNavPickup(o) {
                        var pa = (o && o.provider && o.provider.user) ? o.provider.user.primary_address : null;
                        var la = pa ? drvNavNum(pa.latitude) : null;
                        var ln = pa ? drvNavNum(pa.longitude) : null;
                        return (la === null || ln === null) ? null : { lat: la, lng: ln };
                    }
                    function drvHaversineKm(a, b) {
                        var R = 6371;
                        var dLa = (b.lat - a.lat) * Math.PI / 180;
                        var dLn = (b.lng - a.lng) * Math.PI / 180;
                        var s = Math.sin(dLa / 2) * Math.sin(dLa / 2)
                            + Math.cos(a.lat * Math.PI / 180) * Math.cos(b.lat * Math.PI / 180)
                            * Math.sin(dLn / 2) * Math.sin(dLn / 2);
                        return 2 * R * Math.asin(Math.sqrt(s));
                    }
                    function drvNavOriginFor(o, dest) {
                        if (drvLivePos) return { lat: drvLivePos.lat, lng: drvLivePos.lng, simulated: false };
                        var p = drvNavPickup(o);
                        if (p) return { lat: p.lat, lng: p.lng, simulated: true, label: 'punto de retiro' };
                        return { lat: dest.lat + 0.0045, lng: dest.lng + 0.0045, simulated: true, label: 'ubicación simulada' };
                    }
                    function drvNavEtaText(km) {
                        var mins = Math.max(1, Math.round(km / 25 * 60));
                        var dist = km < 1 ? (Math.round(km * 1000) + ' m') : (km.toFixed(1).replace('.', ',') + ' km');
                        return '🛵 ' + dist + ' · ~' + mins + ' min';
                    }
                    function drvNavBadge(orderId, origin, dest) {
                        var el = document.getElementById('drv-nav-eta-' + orderId);
                        if (!el) return;
                        var km = drvHaversineKm({ lat: origin.lat, lng: origin.lng }, dest);
                        el.textContent = drvNavEtaText(km) + (origin.simulated ? ' · 📍 Sin GPS: desde ' + origin.label : '');
                        el.classList.toggle('sim', !!origin.simulated);
                    }
                    function drvNavHtml(o) {
                        if (!drvNavDest(o)) return '';
                        return '<div class="drv-nav">'
                            + '<div class="drv-nav-head"><span class="drv-nav-badge" id="drv-nav-eta-' + o.id + '">🛵 Calculando ruta…</span></div>'
                            + '<div class="drv-nav-map" id="drv-nav-map-' + o.id + '"></div>'
                            + '<div class="drv-nav-attr">© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> · ruta en vivo estilo DiDi</div>'
                            + '</div>';
                    }
                    function drvNavInit(orderId, o) {
                        var el = document.getElementById('drv-nav-map-' + orderId);
                        var dest = drvNavDest(o);
                        if (!el || !dest) return;
                        if (typeof L === 'undefined') {
                            el.innerHTML = '<div style="padding:30px;text-align:center;color:#94a3b8;font-size:13px;">No se pudo cargar el mapa (sin conexión a la librería).</div>';
                            return;
                        }
                        // Defensa contra "Map container is already initialized":
                        // si había una instancia previa para este pedido se
                        // destruye antes de crear la nueva.
                        drvNavStop(orderId);
                        var origin = drvNavOriginFor(o, dest);
                        var map = L.map(el, { scrollWheelZoom: false }).setView([origin.lat, origin.lng], 15);
                        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                            maxZoom: 19,
                            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                        }).addTo(map);
                        var destIcon = L.divIcon({
                            className: 'drv-nav-divicon',
                            html: '<div class="drv-nav-pin drv-nav-pin-dest"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75"/></svg></div>',
                            iconSize: [38, 38], iconAnchor: [19, 19]
                        });
                        var driverIcon = L.divIcon({
                            className: 'drv-nav-divicon drv-nav-driver',
                            html: '<div class="drv-nav-pin drv-nav-pin-driver">🛵</div><div class="drv-nav-label"><b>Vos</b></div>',
                            iconSize: [44, 44], iconAnchor: [22, 22]
                        });
                        L.marker([dest.lat, dest.lng], { icon: destIcon, title: 'Cliente' }).addTo(map).bindPopup('Destino del cliente');
                        var driverMk = L.marker([origin.lat, origin.lng], { icon: driverIcon, title: 'Tu ubicación' }).addTo(map);
                        var route = L.polyline([[origin.lat, origin.lng], [dest.lat, dest.lng]], {
                            color: '#ea580c', weight: 5, opacity: 0.9, lineJoin: 'round'
                        }).addTo(map);
                        map.fitBounds(L.latLngBounds([[origin.lat, origin.lng], [dest.lat, dest.lng]]).pad(0.3));
                        drvNavMaps[orderId] = { map: map, driver: driverMk, route: route, dest: dest, order: o };
                        drvNavBadge(orderId, origin, dest);
                        // El mapa se monta condicionalmente al entrar al paso 2:
                        // se le da un ciclo a que el navegador pinte el
                        // contenedor y luego se recalcula el tamaño real para
                        // que los tiles y marcadores no queden en gris.
                        setTimeout(function () {
                            var st = drvNavMaps[orderId];
                            if (st && st.map) { try { st.map.invalidateSize(); } catch (e) {} }
                        }, 200);
                    }
                    // true solo si la instancia sigue atada a un nodo visible
                    // en el DOM (el polling reemplaza el innerHTML y destruye
                    // los contenedores: sin este cheque el mapa pintaría sobre
                    // un nodo desmontado y el div visible quedaría gris).
                    function drvNavAlive(orderId) {
                        var st = drvNavMaps[orderId];
                        if (!st || !st.map) return false;
                        try {
                            var c = st.map.getContainer();
                            return !!(c && c.isConnected);
                        } catch (e) { return false; }
                    }
                    function drvNavRefresh(orderId) {
                        var st = drvNavMaps[orderId];
                        if (!st || !st.map) return;
                        if (!drvNavAlive(orderId)) { drvNavStop(orderId); return; }
                        var origin = drvNavOriginFor(st.order, st.dest);
                        st.driver.setLatLng([origin.lat, origin.lng]);
                        st.route.setLatLngs([[origin.lat, origin.lng], [st.dest.lat, st.dest.lng]]);
                        drvNavBadge(orderId, origin, st.dest);
                    }
                    function drvNavRefreshAll() {
                        Object.keys(drvNavMaps).forEach(function (id) { drvNavRefresh(Number(id)); });
                    }
                    function drvNavInvalidate() {
                        Object.keys(drvNavMaps).forEach(function (id) {
                            var st = drvNavMaps[Number(id)];
                            if (st && st.map) { try { st.map.invalidateSize(); } catch (e) {} }
                        });
                    }
                    function drvNavStop(orderId) {
                        var st = drvNavMaps[orderId];
                        if (!st) return;
                        try { if (st.map) st.map.remove(); } catch (e) {}
                        delete drvNavMaps[orderId];
                    }
                    // Crea el mapa solo en tarjetas con paso activo 2. En entrega
                    // y destino con coordenadas; limpia los que ya no apliquen.
                    // Si la instancia quedo atada a un nodo destruido por el
                    // re-render se recrea sobre el div visible actual.
                    function drvNavSync(list) {
                        var ids = {};
                        (list || []).forEach(function (o) {
                            if (stepIndexOf(o.delivery_status) === 2 && drvNavDest(o)) ids[Number(o.id)] = o;
                        });
                        Object.keys(drvNavMaps).forEach(function (id) {
                            if (!ids[id] || !document.getElementById('drv-nav-map-' + id)) drvNavStop(Number(id));
                        });
                        Object.keys(ids).forEach(function (id) {
                            var nid = Number(id);
                            if (!drvNavAlive(nid)) { drvNavStop(nid); drvNavInit(nid, ids[id]); }
                            else { drvNavMaps[nid].order = ids[id]; drvNavRefresh(nid); }
                        });
                    }
                    // Destruye todas las instancias antes de reemplazar el
                    // innerHTML: evita pintar sobre nodos desmontados (gris).
                    function drvNavTeardown() {
                        Object.keys(drvNavMaps).forEach(function (id) { drvNavStop(Number(id)); });
                    }

                    /* ── Hora prometida por el comercio (la ven comercio, */
                    /* repartidor y cliente). Se usa el helper global si está. ── */
                    function drvPromisedEta(o, delivered) {
                        if (delivered || !o || !o.estimated_delivery_at) return '';
                        var txt = '', overdue = false;
                        if (typeof window.fdEtaText === 'function') {
                            var e = window.fdEtaText(o.estimated_delivery_at, false);
                            if (!e.at) return '';
                            txt = e.text;
                            overdue = e.overdue;
                        } else {
                            var at = new Date(String(o.estimated_delivery_at).replace(' ', 'T'));
                            if (!at || isNaN(at.getTime())) return '';
                            var hh = at.getHours(), mm = at.getMinutes();
                            var hora = (hh < 10 ? '0' : '') + hh + ':' + (mm < 10 ? '0' : '') + mm + ' hs';
                            var diff = at.getTime() - Date.now();
                            overdue = diff <= 0;
                            if (overdue) {
                                txt = 'Demorado · debió llegar ' + hora;
                            } else {
                                var mins = Math.round(diff / 60000);
                                txt = 'Llega ≈ ' + hora + ' · faltan ' + (mins >= 60 ? Math.floor(mins / 60) + ' h ' + (mins % 60) + ' min' : mins + ' min');
                            }
                        }
                        var style = overdue
                            ? 'background:#fee2e2;color:#b91c1c;border:1px solid #fecaca;'
                            : 'background:#e0f2fe;color:#0c4a6e;border:1px solid #bae6fd;';
                        return '<span class="drv-eta" data-eta-at="' + esc(o.estimated_delivery_at) + '" style="display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;border-radius:9999px;padding:3px 10px;white-space:nowrap;' + style + '">⏱ ' + esc(txt) + '</span>';
                    }

                    /* ── Tarjeta de viaje en curso ── */
                    function myCardHtml(o) {
                        var shop = o.provider || {};
                        var shopUser = shop.user || {};
                        var pickupAddr = shopUser.primary_address || null;
                        var dest = o.address || {};
                        var customer = o.user || {};
                        var hasPin = o.has_delivery_pin === true;
                        var cur = stepIndexOf(o.delivery_status);
                        var delivered = cur === 3;

                        var pickupLine = pickupAddr
                            ? addrFull(pickupAddr)
                            : (shop.zone || 'Punto de retiro en el comercio');

                        var labels = ['1. En retiro', '2. En entrega', '3. Entregado'];
                        var steps = '';
                        for (var i = 1; i <= 3; i++) {
                            var cls = i < cur ? 'done' : (i === cur ? 'current' : '');
                            steps += '<div class="drv-step ' + cls + '">' + labels[i - 1] + '</div>';
                        }

                        var actions = '';
                        if (delivered) {
                            actions += '<span class="drv-chip ok" style="margin-left:auto;padding:12px 18px;font-size:13px;">✓ Entregado</span>';
                        } else if (cur === 1) {
                            actions += '<button type="button" class="drv-btn drv-btn-pickup" onclick="drvPickup(' + o.id + ')">'
                                + '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>'
                                + 'Ya retiré el pedido</button>';
                        } else {
                            actions += '<button type="button" class="drv-btn drv-btn-done" onclick="drvOpenPin(' + o.id + ')">'
                                + '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>'
                                + 'Completar Entrega</button>';
                        }

                        var pinRow = '';
                        if (hasPin && !delivered) {
                            pinRow = '<div class="drv-pin-row" id="drv-pin-row-' + o.id + '" hidden>'
                                + '<span class="drv-pin-hint">Pedile al cliente el PIN de entrega y ingresalo acá para confirmar.</span>'
                                + '<input type="password" class="drv-pin" id="drv-pin-' + o.id + '" placeholder="PIN de entrega" maxlength="12" autocomplete="off" />'
                                + '<button type="button" class="drv-btn drv-btn-done" onclick="drvConfirmDelivery(' + o.id + ')">'
                                + '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>'
                                + 'Confirmar entrega</button>'
                                + '</div>';
                        }

                        return ''
                            + '<article class="drv-card drv-card--trip">'
                            +   '<div class="drv-trip-top">'
                            +     '<div class="drv-trip-left">'
                            +       '<span class="drv-badge-progress"><span class="pulse"></span>' + (delivered ? 'Viaje Completado' : 'Viaje en Progreso') + '</span>'
                            +       '<span class="drv-order-no">#' + esc(o.order_number || o.id) + '</span>'
                            +       drvPromisedEta(o, delivered)
                            +     '</div>'
                            +     '<div class="drv-gain">'
                            +       '<span class="drv-gain-label">Ganancia al finalizar:</span>'
                            +       '<span class="drv-gain-value">' + money(o.delivery_fee || 500) + '</span>'
                            +     '</div>'
                            +   '</div>'

                            +   '<div class="drv-steps">' + steps + '</div>'

                            +   '<div class="drv-info">'
                            +     '<div>'
                            +       '<div class="drv-info-label">Retirar en</div>'
                            +       '<div class="drv-info-name">' + esc(shop.business_name || 'Comercio') + '</div>'
                            +       '<div class="drv-info-line">' + esc(pickupLine) + '</div>'
                            +     '</div>'
                            +     '<div>'
                            +       '<div class="drv-info-label">Entregar a</div>'
                            +       '<div class="drv-info-name">' + esc(customer.name || 'Cliente') + '</div>'
                            +       '<div class="drv-info-line">' + esc(addrFull(dest)) + '</div>'
                            +       (customer.phone
                                ? '<div class="drv-info-phone"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>Tel: ' + esc(customer.phone) + '</div>'
                                : '')
                            +     '</div>'
                            +   '</div>'

                            // Paso 2. En entrega: mapa en vivo estilo DiDi entre
                            // el GPS del repartidor y el cliente (con fallback).
                            +   (cur === 2 ? drvNavHtml(o) : '')

                            +   '<div class="drv-actions">' + actions + '</div>'
                            +   pinRow
                            + '</article>';
                    }

                    function emptyHtml() {
                        return ''
                            + '<div class="drv-empty">'
                            +   '<div class="drv-empty-icon">'
                            +     '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>'
                            +   '</div>'
                            +   '<div class="drv-empty-title">No hay pedidos disponibles por ahora</div>'
                            +   '<div class="drv-empty-sub">Mantente conectado en esta pantalla. Las solicitudes de Pizzerías y Restaurantes aparecerán aquí al instante.</div>'
                            + '</div>';
                    }
                    function emptyMyHtml() {
                        return ''
                            + '<div class="drv-empty">'
                            +   '<div class="drv-empty-icon">'
                            +     '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>'
                            +   '</div>'
                            +   '<div class="drv-empty-title">Todavía no tenés pedidos en curso</div>'
                            +   '<div class="drv-empty-sub">Cuando tomes una oferta de la pestaña anterior, el pedido aparecerá acá para que puedas gestionarlo y confirmar la entrega.</div>'
                            + '</div>';
                    }

                    /* ── Cargas ── */
                    function loadAvailable() {
                        var box = document.getElementById('dash-delivery-orders-list');
                        fetch('{{ route("api.delivery.orders") }}', { headers: { 'Accept': 'application/json' } })
                            .then(function (r) { return r.json(); })
                            .then(function (json) {
                                var list = (json && json.success && json.orders) ? json.orders : [];
                                document.getElementById('drv-count-available').textContent = list.length;

                                var newOnes = list.filter(function (o) { return lastAvailableIds.indexOf(o.id) === -1; });
                                if (lastAvailableIds.length && newOnes.length && connected) beep(880, 0.16);
                                lastAvailableIds = list.map(function (o) { return o.id; });

                                box.innerHTML = list.length ? list.map(cardHtml).join('') : emptyHtml();
                            })
                            .catch(function () { box.innerHTML = emptyHtml(); });
                    }

                    function loadMyOrders() {
                        var box = document.getElementById('dash-my-orders-list');
                        if (!box) return;

                        // Si el repartidor está tipeando el PIN no se re-renderiza:
                        // el polling cada 10s le borraría lo escrito.
                        var typingPin = box.querySelector('.drv-pin-row:not([hidden])');

                        fetch('{{ route("api.delivery.orders.mine") }}', { headers: { 'Accept': 'application/json' } })
                            .then(function (r) { return r.json(); })
                            .then(function (json) {
                                var list = (json && json.success && json.orders) ? json.orders : [];
                                document.getElementById('drv-count-inprogress').textContent = list.length;
                                if (typingPin && box.querySelector('.drv-pin-row:not([hidden])')) return;
                                // El re-render destruye los divs de los mapas:
                                // se desmontan primero para recrearlos limpios.
                                drvNavTeardown();
                                box.innerHTML = list.length ? list.map(myCardHtml).join('') : emptyMyHtml();
                                // Mapas de navegación estilo DiDi en el paso 2.
                                // En entrega (se destruyen los que ya no apliquen).
                                drvNavSync(list);
                            })
                            .catch(function () { if (!box.querySelector('.drv-pin-row:not([hidden])')) box.innerHTML = emptyMyHtml(); });
                    }

                    window.drvLoadAll = function () { loadAvailable(); loadMyOrders(); };

                    /* ── Acciones ── */
                    window.drvTakeOrder = function (orderId) {
                        // Sin unidad configurada no se pueden recibir pedidos:
                        // primero hay que completar "Mi Vehículo".
                        if (!vehicleConfigured()) {
                            alert('Configurá tu vehículo (tipo de unidad y, si querés, la patente) en Mi Panel > Mi Vehículo antes de tomar pedidos.');
                            drvGoVehicleProfile();
                            return;
                        }
                        fetch('{{ url("/api/v1/delivery/orders") }}/' + orderId + '/take', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }
                        })
                            .then(function (r) { return r.json(); })
                            .then(function (json) {
                                if (!json.success) { alert(json.message || 'No se pudo tomar el pedido.'); return; }
                                beep(1046, 0.2);
                                alert('¡Pedido tomado con éxito! Ya está en tus pedidos en curso.');
                                drvLoadAll();
                                drvSwitchTab('inprogress');
                            });
                    };

                    /* Paso 1 -> 2: el repartidor confirma que retiró el pedido. */
                    window.drvPickup = function (orderId) {
                        fetch('{{ url("/api/v1/delivery/orders") }}/' + orderId + '/pickup', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }
                        })
                            .then(function (r) { return r.json(); })
                            .then(function (json) {
                                if (!json.success) { alert(json.message || 'No se pudo actualizar el pedido.'); return; }
                                beep(988, 0.18);
                                drvLoadAll();
                            });
                    };

                    /* Abre el campo del PIN sin perder lo que el repartidor ya tipeó. */
                    window.drvOpenPin = function (orderId) {
                        var row = document.getElementById('drv-pin-row-' + orderId);
                        if (!row) { drvConfirmDelivery(orderId); return; }
                        row.hidden = false;
                        var input = document.getElementById('drv-pin-' + orderId);
                        if (input) input.focus();
                    };

                    window.drvConfirmDelivery = function (orderId) {
                        var input = document.getElementById('drv-pin-' + orderId);
                        var pin = input ? (input.value || '').trim() : '0';
                        if (input && !pin) {
                            alert('Ingresá el PIN de entrega para confirmar.');
                            input.focus();
                            return;
                        }
                        fetch('{{ url("/api/v1/delivery/orders") }}/' + orderId + '/confirm', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                            body: JSON.stringify({ delivery_pin: pin || '0' })
                        })
                            .then(function (r) { return r.json(); })
                            .then(function (json) {
                                if (!json.success) { alert(json.message || 'No se pudo confirmar la entrega.'); return; }
                                beep(1318, 0.25);
                                alert(json.message || '¡Entrega confirmada!');
                                drvLoadAll();
                            });
                    };

                    /* ── Init ── */
                    initToolbar();
                    initGps();
                    initGoal();
                    drvLoadAll();
                    setInterval(function () { if (connected) drvLoadAll(); }, 10000);
                })();
                </script>
            </section>
