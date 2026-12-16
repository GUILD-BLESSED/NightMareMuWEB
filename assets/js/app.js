document.addEventListener('DOMContentLoaded', () => {
    // 1. Login Form
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const feedback = document.getElementById('loginFeedback');
            feedback.className = 'form-feedback';
            feedback.textContent = 'Verificando credenciales...';

            const formData = new FormData(loginForm);
            formData.append('action', 'login');

            try {
                const res = await fetch('api/auth.php', { method: 'POST', body: formData });
                const data = await res.json();
                feedback.textContent = data.message;
                feedback.classList.add(data.ok ? 'ok' : 'err');
                if (data.ok) {
                    setTimeout(() => window.location.reload(), 600);
                }
            } catch (err) {
                feedback.textContent = 'Error de red al conectar con el servidor.';
                feedback.classList.add('err');
            }
        });
    }

    // 2. Register Form
    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
        registerForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const feedback = document.getElementById('registerFeedback');
            feedback.className = 'form-feedback';
            feedback.textContent = 'Creando cuenta en SQL Server...';

            const formData = new FormData(registerForm);
            formData.append('action', 'register');

            try {
                const res = await fetch('api/auth.php', { method: 'POST', body: formData });
                const data = await res.json();
                feedback.textContent = data.message;
                feedback.classList.add(data.ok ? 'ok' : 'err');
                if (data.ok) {
                    setTimeout(() => window.location.reload(), 700);
                }
            } catch (err) {
                feedback.textContent = 'Error de red al registrar la cuenta.';
                feedback.classList.add('err');
            }
        });
    }

    // 3. Logout Buttons (barra superior y panel de jugador)
    async function performLogout() {
        const formData = new FormData();
        formData.append('action', 'logout');
        try {
            await fetch('api/auth.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            });
        } catch (e) {
            // Igual recargamos para reflejar el estado actual
        }
        window.location.href = 'index.php';
    }

    document.querySelectorAll('[data-logout], #logoutBtn, #logoutBtnHub').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            performLogout();
        });
    });

    // 4. Real-time Chat (Polling every 3.5 seconds)
    const chatBox = document.getElementById('chatMessages');
    const chatForm = document.getElementById('chatForm');

    async function loadChatMessages() {
        if (!chatBox) return;
        try {
            const res = await fetch('api/chat.php');
            const data = await res.json();
            if (!data.ok) {
                chatBox.innerHTML = `<div class="news-box-notice">${escapeHtml(data.error)}</div>`;
                return;
            }
            if (!data.messages || data.messages.length === 0) {
                chatBox.innerHTML = `<div class="chat-msg-item"><span class="chat-user">Sistema:</span> Aún no hay mensajes en la Plaza de Lorencia.</div>`;
                return;
            }
            const wasAtBottom = chatBox.scrollHeight - chatBox.scrollTop <= chatBox.clientHeight + 40;
            chatBox.innerHTML = data.messages.map(m => `
                <div class="chat-msg-item">
                    <span class="chat-time">[${escapeHtml(m.time_str || '')}]</span>
                    <span class="chat-user">${escapeHtml(m.username)}:</span>
                    <span>${escapeHtml(m.message)}</span>
                </div>
            `).join('');
            if (wasAtBottom) {
                chatBox.scrollTop = chatBox.scrollHeight;
            }
        } catch (e) {
            // Silencioso en reintentos
        }
    }

    if (chatBox) {
        loadChatMessages();
        setInterval(loadChatMessages, 3500);
    }

    if (chatForm) {
        chatForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const input = document.getElementById('chatInput');
            const msg = input.value.trim();
            if (!msg) return;

            const formData = new FormData();
            formData.append('message', msg);
            input.value = '';

            try {
                const res = await fetch('api/chat.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.ok) {
                    loadChatMessages();
                } else if (data.error) {
                    alert(data.error);
                }
            } catch (e) {
                alert('No se pudo enviar el mensaje.');
            }
        });
    }

    // 5. Copy Binance Wallet / ID
    document.querySelectorAll('[data-copy]').forEach(btn => {
        btn.addEventListener('click', () => {
            const text = btn.getAttribute('data-copy');
            navigator.clipboard.writeText(text).then(() => {
                const orig = btn.textContent;
                btn.textContent = '¡COPIADO!';
                setTimeout(() => btn.textContent = orig, 1500);
            });
        });
    });

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // 6. Abrir / Cerrar opciones del Panel de Jugador
    const workspace = document.getElementById('moduleWorkspace');
    const wsTitle = document.getElementById('wsTitle');
    const wsDesc = document.getElementById('wsDesc');
    const closeWsBtn = document.getElementById('closeWorkspaceBtn');

    function openModulePanel(modKey, title, desc) {
        if (!workspace) return;
        wsTitle.textContent = title || 'Módulo';
        wsDesc.textContent = desc || '';

        document.querySelectorAll('.module-subpanel').forEach(sp => {
            sp.style.display = 'none';
        });

        const specific = document.getElementById('modPanel_' + modKey);
        if (specific) {
            specific.style.display = 'block';
        } else {
            const ph = document.getElementById('modPanel_placeholder');
            if (ph) ph.style.display = 'block';
        }

        workspace.classList.add('active');
        workspace.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    document.querySelectorAll('[data-open-module]').forEach(btn => {
        btn.addEventListener('click', () => {
            if ((btn.dataset.openModule || '') === 'taller') {
                window.location.href = 'workshop.php';
                return;
            }
            openModulePanel(
                btn.dataset.openModule || '',
                btn.dataset.moduleTitle || 'Módulo',
                btn.dataset.moduleDesc || ''
            );
        });
    });

    if (closeWsBtn && workspace) {
        closeWsBtn.addEventListener('click', () => {
            workspace.classList.remove('active');
        });
    }

    // 7. Lógica del módulo Repartir Puntos
    const apCharSelect = document.getElementById('apCharacter');
    const addPointsForm = document.getElementById('addPointsForm');
    const maxServerPoints = Number(window.MU_MAX_POINTS || 65000);

    const statMap = [
        { inputId: 'inStr', curId: 'curStr', prevId: 'prevStr', attr: 'str' },
        { inputId: 'inAgi', curId: 'curAgi', prevId: 'prevAgi', attr: 'agi' },
        { inputId: 'inVit', curId: 'curVit', prevId: 'prevVit', attr: 'vit' },
        { inputId: 'inEne', curId: 'curEne', prevId: 'prevEne', attr: 'ene' },
        { inputId: 'inCmd', curId: 'curCmd', prevId: 'prevCmd', attr: 'cmd' },
    ];

    function getSelectedCharOption() {
        if (!apCharSelect || apCharSelect.selectedIndex < 0) return null;
        return apCharSelect.options[apCharSelect.selectedIndex];
    }

    function recalcPointsUI() {
        const opt = getSelectedCharOption();
        if (!opt) return;

        const freePts = parseInt(opt.dataset.points || '0', 10);
        const isDl = opt.dataset.isDl === '1';
        const classEl = document.getElementById('apCharClass');
        if (classEl) {
            classEl.textContent = opt.dataset.className || '—';
        }

        const cmdCard = document.getElementById('cmdCardBox');
        const inCmd = document.getElementById('inCmd');
        if (cmdCard && inCmd) {
            if (!isDl) {
                inCmd.value = '0';
                inCmd.disabled = true;
                cmdCard.classList.add('disabled-stat');
                cmdCard.querySelectorAll('.btn-quick-pts').forEach(b => b.disabled = true);
            } else {
                inCmd.disabled = false;
                cmdCard.classList.remove('disabled-stat');
                cmdCard.querySelectorAll('.btn-quick-pts').forEach(b => b.disabled = false);
            }
        }

        let totalAdded = 0;
        statMap.forEach(item => {
            const inp = document.getElementById(item.inputId);
            const curVal = parseInt(opt.dataset[item.attr] || '0', 10);
            let addVal = Math.max(0, parseInt(inp?.value || '0', 10) || 0);

            if (curVal + addVal > maxServerPoints) {
                addVal = Math.max(0, maxServerPoints - curVal);
                if (inp) inp.value = String(addVal);
            }

            totalAdded += addVal;

            const curEl = document.getElementById(item.curId);
            const prevEl = document.getElementById(item.prevId);
            if (curEl) curEl.textContent = curVal.toLocaleString();
            if (prevEl) prevEl.textContent = (curVal + addVal).toLocaleString();
        });

        const remaining = freePts - totalAdded;
        const freeEl = document.getElementById('apFreePoints');
        const addEl = document.getElementById('apTotalToAdd');
        const remEl = document.getElementById('apRemainingPoints');
        const submitBtn = document.getElementById('apSubmitBtn');

        if (freeEl) freeEl.textContent = freePts.toLocaleString();
        if (addEl) addEl.textContent = totalAdded.toLocaleString();
        if (remEl) {
            remEl.textContent = remaining.toLocaleString();
            remEl.style.color = remaining < 0 ? 'var(--danger)' : 'var(--success)';
        }
        if (submitBtn) {
            submitBtn.disabled = remaining < 0 || totalAdded <= 0;
        }
    }

    if (apCharSelect) {
        apCharSelect.addEventListener('change', () => {
            statMap.forEach(item => {
                const inp = document.getElementById(item.inputId);
                if (inp) inp.value = '0';
            });
            const fb = document.getElementById('apFeedback');
            if (fb) {
                fb.textContent = '';
                fb.className = 'form-feedback';
            }
            recalcPointsUI();
        });

        statMap.forEach(item => {
            const inp = document.getElementById(item.inputId);
            if (inp) {
                inp.addEventListener('input', recalcPointsUI);
            }
        });

        document.querySelectorAll('.btn-quick-pts').forEach(btn => {
            btn.addEventListener('click', () => {
                const opt = getSelectedCharOption();
                const targetInp = document.getElementById(btn.dataset.target || '');
                if (!opt || !targetInp || targetInp.disabled) return;

                const meta = statMap.find(s => s.inputId === targetInp.id);
                if (!meta) return;

                const freePts = parseInt(opt.dataset.points || '0', 10);
                const curStat = parseInt(opt.dataset[meta.attr] || '0', 10);

                let otherAdded = 0;
                statMap.forEach(s => {
                    if (s.inputId !== targetInp.id) {
                        const el = document.getElementById(s.inputId);
                        otherAdded += Math.max(0, parseInt(el?.value || '0', 10) || 0);
                    }
                });

                const availableForThis = Math.max(0, freePts - otherAdded);
                const capByMax = Math.max(0, maxServerPoints - curStat);
                const maxAllowed = Math.min(availableForThis, capByMax);

                const currentInputVal = Math.max(0, parseInt(targetInp.value || '0', 10) || 0);
                if (btn.dataset.max === '1') {
                    targetInp.value = String(maxAllowed);
                } else {
                    const inc = parseInt(btn.dataset.add || '0', 10);
                    targetInp.value = String(Math.min(maxAllowed, currentInputVal + inc));
                }
                recalcPointsUI();
            });
        });

        const resetBtn = document.getElementById('apResetInputsBtn');
        if (resetBtn) {
            resetBtn.addEventListener('click', () => {
                statMap.forEach(item => {
                    const inp = document.getElementById(item.inputId);
                    if (inp) inp.value = '0';
                });
                recalcPointsUI();
            });
        }

        recalcPointsUI();
    }

    if (addPointsForm) {
        addPointsForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fb = document.getElementById('apFeedback');
            const submitBtn = document.getElementById('apSubmitBtn');
            if (fb) {
                fb.className = 'form-feedback';
                fb.textContent = 'Guardando puntos en SQL Server...';
            }
            if (submitBtn) submitBtn.disabled = true;

            const formData = new FormData(addPointsForm);
            try {
                const res = await fetch('api/add_points.php', {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin'
                });
                const data = await res.json();
                if (fb) {
                    fb.textContent = data.message || '';
                    fb.classList.add(data.ok ? 'ok' : 'err');
                }
                if (data.ok && data.character) {
                    const ch = data.character;
                    const opt = getSelectedCharOption();
                    if (opt && opt.value === ch.name) {
                        opt.dataset.points = String(ch.points);
                        opt.dataset.str = String(ch.strength);
                        opt.dataset.agi = String(ch.dexterity);
                        opt.dataset.vit = String(ch.vitality);
                        opt.dataset.ene = String(ch.energy);
                        opt.dataset.cmd = String(ch.leadership);
                    }

                    const row = document.querySelector(`#myCharsTable tr[data-char-row="${CSS.escape(ch.name)}"]`);
                    if (row) {
                        const setCol = (col, val) => {
                            const cell = row.querySelector(`[data-col="${col}"]`);
                            if (cell) cell.textContent = String(val);
                        };
                        setCol('points', ch.points);
                        setCol('str', ch.strength);
                        setCol('agi', ch.dexterity);
                        setCol('vit', ch.vitality);
                        setCol('ene', ch.energy);
                        setCol('cmd', ch.leadership);
                    }

                    statMap.forEach(item => {
                        const inp = document.getElementById(item.inputId);
                        if (inp) inp.value = '0';
                    });
                    recalcPointsUI();
                } else if (submitBtn) {
                    submitBtn.disabled = false;
                }
            } catch (err) {
                if (fb) {
                    fb.textContent = 'Error de red al guardar los puntos.';
                    fb.classList.add('err');
                }
                if (submitBtn) submitBtn.disabled = false;
            }
        });
    }

    // 8. Lógica del Módulo WebShop (Catálogo, Filtros, Cálculo en Vivo y Compra)
    const wsCatalogGrid = document.getElementById('wsCatalogGrid');
    const wsSearchInput = document.getElementById('wsSearchInput');
    const wsCategoryFilter = document.getElementById('wsCategoryFilter');
    const wsBuyForm = document.getElementById('webshopBuyForm');

    if (wsCatalogGrid && wsBuyForm) {
        let activeItem = null;

        const EXC_LABELS = {
            weapon: [
                { bit: 1, label: 'Mana / +8' },
                { bit: 2, label: 'Vida / +8' },
                { bit: 3, label: 'Velocidad Ataque +7' },
                { bit: 4, label: 'Daño +2%' },
                { bit: 5, label: 'Daño / Nivel +20' },
                { bit: 6, label: 'Excelente Daño +10%' },
            ],
            set: [
                { bit: 1, label: 'Aumenta Zen +40%' },
                { bit: 2, label: 'Defensa Éxito +10%' },
                { bit: 3, label: 'Reflejar Daño +5%' },
                { bit: 4, label: 'Reducción Daño +4%' },
                { bit: 5, label: 'Aumenta Mana +4%' },
                { bit: 6, label: 'Aumenta HP +4%' },
            ],
            shield: [
                { bit: 1, label: 'Aumenta Zen +40%' },
                { bit: 2, label: 'Defensa Éxito +10%' },
                { bit: 3, label: 'Reflejar Daño +5%' },
                { bit: 4, label: 'Reducción Daño +4%' },
                { bit: 5, label: 'Aumenta Mana +4%' },
                { bit: 6, label: 'Aumenta HP +4%' },
            ],
            wing: [
                { bit: 1, label: 'HP +115 / +125' },
                { bit: 2, label: 'Mana +115 / +125' },
                { bit: 3, label: 'Ignora Defensa +3/5%' },
                { bit: 4, label: 'AG +50' },
                { bit: 5, label: 'Velocidad Ataque +5' },
                { bit: 6, label: 'Opción Exc 6' },
            ],
            misc: [
                { bit: 1, label: 'Opción Exc 1' },
                { bit: 2, label: 'Opción Exc 2' },
                { bit: 3, label: 'Opción Exc 3' },
                { bit: 4, label: 'Opción Exc 4' },
                { bit: 5, label: 'Opción Exc 5' },
                { bit: 6, label: 'Opción Exc 6' },
            ],
        };

        function filterCatalog() {
            const q = (wsSearchInput?.value || '').trim().toLowerCase();
            const cat = wsCategoryFilter?.value || '';
            wsCatalogGrid.querySelectorAll('.ws-item-card').forEach(card => {
                const name = card.dataset.name || '';
                const c = card.dataset.cat || '';
                const okName = !q || name.includes(q) || c.toLowerCase().includes(q);
                const okCat = !cat || c === cat;
                card.style.display = (okName && okCat) ? '' : 'none';
            });
        }

        if (wsSearchInput) wsSearchInput.addEventListener('input', filterCatalog);
        if (wsCategoryFilter) wsCategoryFilter.addEventListener('change', filterCatalog);

        function recalcShopPrice() {
            if (!activeItem) return;
            const lvl = parseInt(document.getElementById('wsLevel')?.value || '0', 10) || 0;
            const opt = parseInt(document.getElementById('wsOption')?.value || '0', 10) || 0;
            const sock = parseInt(document.getElementById('wsSockets')?.value || '0', 10) || 0;
            const anc = parseInt(document.getElementById('wsAncient')?.value || '0', 10) || 0;

            const luck = (activeItem.allow_luck && document.getElementById('wsLuck')?.checked) ? 1 : 0;
            const skill = (activeItem.allow_skill && document.getElementById('wsSkill')?.checked) ? 1 : 0;
            const harm = (activeItem.allow_harmony && document.getElementById('wsHarmony')?.checked) ? 1 : 0;
            const o380 = (activeItem.allow_opt380 && document.getElementById('wsOpt380')?.checked) ? 1 : 0;

            const checkedExc = Array.from(document.querySelectorAll('.ws-exc-cb:checked'));
            const excCount = Math.min(activeItem.max_exc_opts || 0, checkedExc.length);

            const total = (activeItem.base_price || 0)
                + lvl * (activeItem.price_per_level || 0)
                + opt * (activeItem.price_per_option || 0)
                + sock * (activeItem.price_per_socket || 0)
                + (anc > 0 ? (activeItem.price_ancient || 0) : 0)
                + luck * (activeItem.price_luck || 0)
                + skill * (activeItem.price_skill || 0)
                + harm * (activeItem.price_harmony || 0)
                + o380 * (activeItem.price_opt380 || 0)
                + excCount * (activeItem.price_per_exc || 0);

            const totalEl = document.getElementById('wsTotalPrice');
            if (totalEl) {
                totalEl.textContent = `${total.toLocaleString()} ${activeItem.coin_type || 'WCoinC'}`;
            }
        }

        function selectShopItem(cardEl) {
            const raw = cardEl.getAttribute('data-item');
            if (!raw) return;
            let item;
            try { item = JSON.parse(raw); } catch (e) { return; }
            activeItem = item;

            wsCatalogGrid.querySelectorAll('.ws-item-card').forEach(c => c.classList.remove('selected'));
            cardEl.classList.add('selected');

            document.getElementById('wsItemId').value = String(item.id);
            document.getElementById('wsCustCode').textContent = `SECCIÓN ${item.sec} : INDEX ${item.idx} (${item.x}x${item.y})`;
            document.getElementById('wsCustName').textContent = item.name;
            const custImg = document.getElementById('wsCustImg');
            if (custImg) custImg.src = item.img || 'assets/img/items/_default.svg';

            // Level select
            const lvlSel = document.getElementById('wsLevel');
            lvlSel.innerHTML = '';
            const maxL = Math.max(0, Math.min(15, item.max_level || 0));
            for (let i = 0; i <= maxL; i++) {
                const o = document.createElement('option');
                o.value = String(i);
                o.textContent = `+${i}` + (i > 0 && item.price_per_level > 0 ? ` (+${i * item.price_per_level})` : '');
                lvlSel.appendChild(o);
            }

            // Option select
            const optSel = document.getElementById('wsOption');
            optSel.innerHTML = '';
            const maxO = Math.max(0, Math.min(7, item.max_option || 0));
            for (let i = 0; i <= maxO; i++) {
                const o = document.createElement('option');
                o.value = String(i);
                o.textContent = `+${i * 4}` + (i > 0 && item.price_per_option > 0 ? ` (+${i * item.price_per_option})` : '');
                optSel.appendChild(o);
            }

            // Sockets select
            const sockSel = document.getElementById('wsSockets');
            const maxS = Math.max(0, Math.min(5, item.max_sockets || 0));
            sockSel.innerHTML = '';
            for (let i = 0; i <= maxS; i++) {
                const o = document.createElement('option');
                o.value = String(i);
                o.textContent = i === 0 ? 'Sin sockets' : `${i} Socket(s) vacíos (FF)`;
                sockSel.appendChild(o);
            }
            document.getElementById('wsGrpSockets').style.display = maxS > 0 ? '' : 'none';

            // Ancient
            const ancSel = document.getElementById('wsAncient');
            ancSel.value = '0';
            document.getElementById('wsGrpAncient').style.display = item.allow_ancient ? '' : 'none';

            // Checkboxes
            const setCheckVis = (lblId, cbId, allowed) => {
                const lbl = document.getElementById(lblId);
                const cb = document.getElementById(cbId);
                if (cb) cb.checked = false;
                if (lbl) lbl.style.display = allowed ? '' : 'none';
            };
            setCheckVis('wsLblLuck', 'wsLuck', !!item.allow_luck);
            setCheckVis('wsLblSkill', 'wsSkill', !!item.allow_skill);
            setCheckVis('wsLblHarmony', 'wsHarmony', !!item.allow_harmony);
            setCheckVis('wsLblOpt380', 'wsOpt380', !!item.allow_opt380);

            // Excellent list
            const excWrap = document.getElementById('wsExcWrap');
            const excList = document.getElementById('wsExcList');
            const maxExc = Math.max(0, Math.min(6, item.max_exc_opts || 0));
            document.getElementById('wsExcMaxLbl').textContent = String(maxExc);
            excList.innerHTML = '';
            if (maxExc > 0) {
                excWrap.style.display = '';
                const defs = EXC_LABELS[item.opt_type] || EXC_LABELS.misc;
                defs.forEach(d => {
                    const lbl = document.createElement('label');
                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.name = 'exc[]';
                    cb.value = String(d.bit);
                    cb.className = 'ws-exc-cb';
                    cb.addEventListener('change', () => {
                        const checked = excList.querySelectorAll('.ws-exc-cb:checked');
                        if (checked.length > maxExc) {
                            cb.checked = false;
                        }
                        recalcShopPrice();
                    });
                    lbl.appendChild(cb);
                    lbl.appendChild(document.createTextNode(' ' + d.label));
                    excList.appendChild(lbl);
                });
            } else {
                excWrap.style.display = 'none';
            }

            document.getElementById('wsBuyBtn').disabled = false;
            const fb = document.getElementById('wsFeedback');
            if (fb) { fb.textContent = ''; fb.className = 'form-feedback'; }

            recalcShopPrice();
        }

        wsCatalogGrid.querySelectorAll('.ws-select-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const card = btn.closest('.ws-item-card');
                if (card) selectShopItem(card);
            });
        });

        ['wsLevel', 'wsOption', 'wsSockets', 'wsAncient', 'wsLuck', 'wsSkill', 'wsHarmony', 'wsOpt380'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', recalcShopPrice);
        });

        const firstCard = wsCatalogGrid.querySelector('.ws-item-card');
        if (firstCard) selectShopItem(firstCard);

        wsBuyForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!activeItem) return;
            const fb = document.getElementById('wsFeedback');
            const btn = document.getElementById('wsBuyBtn');
            if (fb) { fb.className = 'form-feedback'; fb.textContent = 'Procesando compra y enviando ítem al inventario...'; }
            if (btn) btn.disabled = true;

            const fd = new FormData(wsBuyForm);
            try {
                const res = await fetch('api/webshop.php', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                });
                const data = await res.json();
                if (fb) {
                    fb.textContent = data.message || '';
                    fb.classList.add(data.ok ? 'ok' : 'err');
                }
                if (data.ok && data.coin_type && typeof data.new_balance !== 'undefined') {
                    const balEl = document.getElementById('wsBal' + data.coin_type);
                    if (balEl) balEl.textContent = Number(data.new_balance).toLocaleString();
                }
            } catch (err) {
                if (fb) {
                    fb.textContent = 'Error de red al procesar la compra.';
                    fb.classList.add('err');
                }
            } finally {
                if (btn) btn.disabled = false;
            }
        });
    }

});
