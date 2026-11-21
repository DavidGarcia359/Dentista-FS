<?php /** @var string|null $title */ ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0B2447">
<link rel="manifest" href="/manifest.json">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<title><?= htmlspecialchars(($title ?? 'Dental FS') . ' · Dental FS', ENT_QUOTES) ?></title>

<!-- Tipografía: Figtree local en /vendor (funciona sin internet) -->
<link href="/vendor/fonts-local.css" rel="stylesheet">

<!-- Tema y accesibilidad: antes del CSS para evitar parpadeo. Persisten en localStorage. -->
<script>
    (function () {
        var LIGHT_TONES = ['clinical', 'pure', 'warm', 'sage', 'contrast'];
        var DARK_TONES = ['night', 'amoled', 'slate', 'sepia', 'contrast'];
        var DEFAULT_STATE = {
            theme: null,
            lightTone: 'clinical',
            darkTone: 'night',
            fontSize: 16,
            zoom: 100
        };

        function clampNum(val, min, max, fallback) {
            var n = parseInt(val, 10);
            if (!Number.isFinite(n)) return fallback;
            return Math.min(max, Math.max(min, n));
        }

        function readState() {
            var theme = null;
            var lightTone = DEFAULT_STATE.lightTone;
            var darkTone = DEFAULT_STATE.darkTone;
            var fontSize = DEFAULT_STATE.fontSize;
            var zoom = DEFAULT_STATE.zoom;

            try {
                var storedTheme = localStorage.getItem('dentalfs-theme');
                if (storedTheme === 'light' || storedTheme === 'dark') theme = storedTheme;

                var storedLight = localStorage.getItem('dentalfs-light-tone');
                if (LIGHT_TONES.indexOf(storedLight) !== -1) lightTone = storedLight;

                var storedDark = localStorage.getItem('dentalfs-dark-tone');
                if (DARK_TONES.indexOf(storedDark) !== -1) darkTone = storedDark;

                fontSize = clampNum(localStorage.getItem('dentalfs-font-size'), 14, 20, DEFAULT_STATE.fontSize);
                zoom = clampNum(localStorage.getItem('dentalfs-zoom'), 85, 120, DEFAULT_STATE.zoom);
            } catch (e) {}

            var dark = theme ? theme === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            return {
                theme: dark ? 'dark' : 'light',
                hasExplicitTheme: theme !== null,
                lightTone: lightTone,
                darkTone: darkTone,
                fontSize: fontSize,
                zoom: zoom
            };
        }

        function applyState(state) {
            var root = document.documentElement;
            root.classList.toggle('dark', state.theme === 'dark');
            root.setAttribute('data-light-tone', state.lightTone);
            root.setAttribute('data-dark-tone', state.darkTone);
            root.style.setProperty('--ui-font-size', state.fontSize + 'px');
            root.style.fontSize = state.fontSize + 'px';
            if (state.zoom === 100) {
                root.style.removeProperty('--ui-zoom');
                root.style.zoom = '';
                root.removeAttribute('data-zoomed');
            } else {
                var factor = (state.zoom / 100).toFixed(2);
                root.style.setProperty('--ui-zoom', factor);
                root.style.zoom = factor;
                root.setAttribute('data-zoomed', 'true');
            }
            window.dispatchEvent(new CustomEvent('dentalfs:appearance-changed', { detail: state }));
        }

        var initial = readState();
        applyState(initial);

        window.DentalAppearance = {
            LIGHT_TONES: LIGHT_TONES,
            DARK_TONES: DARK_TONES,
            get: readState,
            apply: function () {
                var s = readState();
                applyState(s);
                return s;
            },
            set: function (patch) {
                try {
                    if (patch.theme === 'light' || patch.theme === 'dark') {
                        localStorage.setItem('dentalfs-theme', patch.theme);
                    }
                    if (patch.lightTone && LIGHT_TONES.indexOf(patch.lightTone) !== -1) {
                        localStorage.setItem('dentalfs-light-tone', patch.lightTone);
                    }
                    if (patch.darkTone && DARK_TONES.indexOf(patch.darkTone) !== -1) {
                        localStorage.setItem('dentalfs-dark-tone', patch.darkTone);
                    }
                    if (patch.fontSize !== undefined) {
                        localStorage.setItem('dentalfs-font-size', String(clampNum(patch.fontSize, 14, 20, DEFAULT_STATE.fontSize)));
                    }
                    if (patch.zoom !== undefined) {
                        localStorage.setItem('dentalfs-zoom', String(clampNum(patch.zoom, 85, 120, DEFAULT_STATE.zoom)));
                    }
                } catch (e) {}
                var next = readState();
                applyState(next);
                return next;
            },
            reset: function () {
                try {
                    localStorage.removeItem('dentalfs-light-tone');
                    localStorage.removeItem('dentalfs-dark-tone');
                    localStorage.removeItem('dentalfs-font-size');
                    localStorage.removeItem('dentalfs-zoom');
                } catch (e) {}
                var next = readState();
                applyState(next);
                return next;
            }
        };
    })();
</script>

<!-- Tailwind: local en /vendor (funciona sin internet, sin CDNs) -->
<script src="/vendor/tailwind.js"></script>
<script>
    tailwind.config = {
        darkMode: 'class',
        theme: {
            extend: {
                fontFamily: { sans: ['Figtree', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
                colors: {
                    navy: { DEFAULT: 'rgb(var(--color-navy-rgb) / <alpha-value>)', dark: 'var(--color-navy-dark)', light: 'var(--color-navy-light)' },
                    gold: { DEFAULT: 'rgb(var(--color-gold-rgb) / <alpha-value>)', light: 'var(--color-gold-light)', dark: 'var(--color-gold-dark)' },
                    surface: 'rgb(var(--color-surface-rgb) / <alpha-value>)',
                    night: {
                        DEFAULT: 'rgb(var(--color-night-rgb) / <alpha-value>)',
                        card: 'rgb(var(--color-night-card-rgb) / <alpha-value>)',
                        elevated: 'rgb(var(--color-night-elevated-rgb) / <alpha-value>)',
                        text: 'rgb(var(--color-night-text-rgb) / <alpha-value>)',
                        muted: 'rgb(var(--color-night-muted-rgb) / <alpha-value>)',
                    },
                },
            },
        },
    };
</script>

<!-- Componentes globales de Alpine (definidos antes de alpine.min.js para funcionar en swaps HTMX desde el primer render) -->
<script>
    window.agendaDayBoard = function (timeline, defaultProvider, meta) {
        var m = meta || {};
        return {
            timeline: timeline || {},
            availTimeline: timeline || {},
            availMeta: {
                date: m.date || '',
                todayDate: m.todayDate || '',
                tomorrowDate: m.tomorrowDate || '',
                fechaLarga: m.fechaLarga || '',
                clinicName: m.clinicName || 'Dental FS',
                isToday: !!m.isToday,
                isPast: !!m.isPast,
                closed: !!m.closed,
                nowTime: m.nowTime || '00:00',
                providers: Array.isArray(m.providers) ? m.providers : []
            },
            slotMenu: false,
            slotProviderId: String(defaultProvider || 0),
            slotProviderName: '',
            slotHora: '',
            blockModal: false,
            blockProvider: String(defaultProvider || 0),
            selectedIndices: [],
            blockReason: '',
            availModal: false,
            availDate: m.date || '',
            availFechaLarga: m.fechaLarga || '',
            availIsToday: !!m.isToday,
            availIsPast: !!m.isPast,
            availClosed: !!m.closed,
            availNowTime: m.nowTime || '00:00',
            availLoading: false,
            availProvider: 'all',
            availFormat: 'slots',
            availHidePast: false,
            availText: '',
            availCopied: false,
            availCopiedDoctorId: '',
            openSlotAction(providerId, providerName, hora) {
                this.slotProviderId = String(providerId);
                this.slotProviderName = providerName;
                this.slotHora = hora;
                this.slotMenu = true;
            },
            openBlock(providerId = null, startHora = null) {
                if (providerId !== null) {
                    this.blockProvider = String(providerId);
                }
                this.selectedIndices = [];
                if (startHora) {
                    const slots = this.currentSlots();
                    const idx = slots.findIndex(s => s.start === startHora && s.state === 'free');
                    if (idx !== -1) {
                        this.selectedIndices = [idx];
                    }
                }
                this.blockModal = true;
            },
            openQuickStatus(detail) {
                window.dispatchEvent(new CustomEvent('dentalfs:open-status', { detail: detail || {} }));
            },
            openAvailability() {
                this.availProvider = 'all';
                this.availCopied = false;
                this.availCopiedDoctorId = '';
                this.availModal = true;
                if (this.availMeta.isPast && this.availMeta.todayDate) {
                    this.availDate = this.availMeta.todayDate;
                    this.loadAvailabilityForDate(this.availDate);
                    return;
                }
                this.availDate = this.availMeta.date;
                this.availFechaLarga = this.availMeta.fechaLarga;
                this.availIsToday = this.availMeta.isToday;
                this.availIsPast = this.availMeta.isPast;
                this.availClosed = this.availMeta.closed;
                this.availNowTime = this.availMeta.nowTime;
                this.availTimeline = this.timeline || {};
                this.syncAvailHidePast();
                this.rebuildAvailabilityText();
            },
            syncAvailHidePast() {
                if (this.availIsToday) {
                    const hasFuture = this.availMeta.providers.some(pv => {
                        const list = this.availTimeline[String(pv.id)] || [];
                        return list.some(s => s.state === 'free' && s.start >= this.availNowTime);
                    });
                    this.availHidePast = hasFuture;
                } else {
                    this.availHidePast = false;
                }
            },
            parseIsoDate(iso) {
                const p = String(iso || '').split('-').map(Number);
                if (p.length !== 3) return null;
                return new Date(p[0], p[1] - 1, p[2]);
            },
            toIsoDate(d) {
                const y = d.getFullYear();
                const m = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                return y + '-' + m + '-' + day;
            },
            stepAvailDay(delta) {
                const base = this.parseIsoDate(this.availDate || this.availMeta.todayDate || this.availMeta.date);
                if (!base) return;
                base.setDate(base.getDate() + delta);
                const next = this.toIsoDate(base);
                if (this.availMeta.todayDate && next < this.availMeta.todayDate) {
                    this.availDate = this.availMeta.todayDate;
                } else {
                    this.availDate = next;
                }
                this.loadAvailabilityForDate(this.availDate);
            },
            setAvailQuickDate(iso) {
                if (!iso) return;
                this.availDate = iso;
                this.loadAvailabilityForDate(iso);
            },
            async loadAvailabilityForDate(targetDate = null) {
                const d = targetDate || this.availDate;
                if (!d) return;
                if (this.availMeta.todayDate && d < this.availMeta.todayDate) {
                    this.availDate = this.availMeta.todayDate;
                }
                const queryDate = this.availDate;
                if (queryDate === this.availMeta.date && !this.availMeta.closed && Object.keys(this.timeline || {}).length > 0) {
                    this.availTimeline = this.timeline;
                    this.availFechaLarga = this.availMeta.fechaLarga;
                    this.availIsToday = this.availMeta.isToday;
                    this.availIsPast = this.availMeta.isPast;
                    this.availClosed = this.availMeta.closed;
                    this.availNowTime = this.availMeta.nowTime;
                    this.syncAvailHidePast();
                    this.rebuildAvailabilityText();
                    return;
                }
                this.availLoading = true;
                this.availCopied = false;
                this.availCopiedDoctorId = '';
                try {
                    const res = await fetch('/dashboard/agenda/timeline?fecha=' + encodeURIComponent(queryDate) + '&todos=1');
                    if (!res.ok) return;
                    const data = await res.json();
                    this.availDate = data.date || queryDate;
                    this.availFechaLarga = data.fechaLarga || queryDate;
                    this.availIsToday = !!data.isToday;
                    this.availIsPast = !!data.isPast;
                    this.availClosed = !!data.closed;
                    this.availNowTime = data.nowTime || this.availNowTime;
                    this.availTimeline = data.timelines || {};
                    this.syncAvailHidePast();
                    this.rebuildAvailabilityText();
                } finally {
                    this.availLoading = false;
                }
            },
            freeSlotsFor(pid) {
                if (this.availClosed) return [];
                const list = this.availTimeline[String(pid)] || [];
                return list.filter(s => {
                    if (s.state !== 'free') return false;
                    if (this.availIsToday && this.availHidePast && s.start < this.availNowTime) {
                        return false;
                    }
                    return true;
                });
            },
            groupSlots(slots) {
                const ranges = [];
                for (const s of slots) {
                    const last = ranges[ranges.length - 1];
                    if (last && last.end === s.start) {
                        last.end = s.end;
                    } else {
                        ranges.push({ start: s.start, end: s.end });
                    }
                }
                return ranges;
            },
            filteredAvailProviders() {
                if (this.availProvider === 'all') {
                    return this.availMeta.providers;
                }
                return this.availMeta.providers.filter(pv => String(pv.id) === String(this.availProvider));
            },
            formatProviderFreeLine(pid) {
                const free = this.freeSlotsFor(pid);
                if (free.length === 0) return 'Sin horarios disponibles';
                if (this.availFormat === 'ranges') {
                    return this.groupSlots(free).map(r => r.start + '–' + r.end).join(', ');
                }
                return free.map(s => s.start).join(', ');
            },
            buildTextForProviders(providersList) {
                const fechaTexto = this.availFechaLarga
                    ? this.availFechaLarga.charAt(0).toLowerCase() + this.availFechaLarga.slice(1)
                    : this.availDate;
                if (this.availClosed) {
                    return 'Hola, el ' + fechaTexto + ' el consultorio permanece cerrado. ¿Te gustaría consultar otra fecha?';
                }
                const isSingle = providersList.length === 1;
                const singleName = isSingle ? providersList[0].name : '';
                const header = isSingle
                    ? 'Hola, estos son los horarios disponibles con ' + singleName + ' en ' + this.availMeta.clinicName + ' para el ' + fechaTexto + ':'
                    : 'Hola, estos son los horarios disponibles en ' + this.availMeta.clinicName + ' para el ' + fechaTexto + ':';
                const lines = [header, ''];
                let anyFree = false;
                for (const pv of providersList) {
                    const free = this.freeSlotsFor(pv.id);
                    const spec = pv.specialty ? ' (' + pv.specialty + ')' : '';
                    if (free.length > 0) {
                        anyFree = true;
                        lines.push('• ' + pv.name + spec + ': ' + this.formatProviderFreeLine(pv.id));
                    } else {
                        lines.push('• ' + pv.name + spec + ': Sin horarios disponibles');
                    }
                }
                lines.push('');
                if (anyFree) {
                    lines.push(isSingle
                        ? '¿A qué hora te gustaría agendar tu cita?'
                        : '¿Con qué dentista y a qué hora te gustaría agendar tu cita?');
                } else {
                    lines.push('Por el momento no quedan espacios libres este día. ¿Te gustaría revisar otra fecha?');
                }
                return lines.join('\n');
            },
            rebuildAvailabilityText() {
                this.availText = this.buildTextForProviders(this.filteredAvailProviders());
            },
            copyTextToClipboard(text, onDone) {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(onDone).catch(() => {
                        this.fallbackCopy(text);
                        onDone();
                    });
                } else {
                    this.fallbackCopy(text);
                    onDone();
                }
            },
            copyAvailabilityText() {
                const text = this.availText || '';
                this.copyTextToClipboard(text, () => {
                    this.availCopied = true;
                    setTimeout(() => { this.availCopied = false; }, 2200);
                });
            },
            copySingleProvider(pv) {
                if (!pv) return;
                this.availProvider = String(pv.id);
                this.rebuildAvailabilityText();
                const text = this.availText || '';
                this.copyTextToClipboard(text, () => {
                    this.availCopied = true;
                    this.availCopiedDoctorId = String(pv.id);
                    setTimeout(() => {
                        this.availCopied = false;
                        if (this.availCopiedDoctorId === String(pv.id)) {
                            this.availCopiedDoctorId = '';
                        }
                    }, 2200);
                });
            },
            fallbackCopy(text) {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.setAttribute('readonly', '');
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); } catch (e) {}
                document.body.removeChild(ta);
            },
            whatsappShareHref() {
                return 'https://wa.me/?text=' + encodeURIComponent(this.availText || '');
            },
            selectProvider(pid) {
                this.blockProvider = String(pid);
                this.selectedIndices = [];
            },
            currentSlots() {
                return this.timeline[this.blockProvider] || [];
            },
            tapSlot(idx) {
                const slots = this.currentSlots();
                if (!slots[idx] || slots[idx].state !== 'free') return;
                const pos = this.selectedIndices.indexOf(idx);
                if (pos !== -1) {
                    this.selectedIndices.splice(pos, 1);
                } else {
                    this.selectedIndices.push(idx);
                    this.selectedIndices.sort((a, b) => a - b);
                }
            },
            isSelected(idx) {
                return this.selectedIndices.includes(idx);
            },
            mergedRanges() {
                const slots = this.currentSlots();
                const sorted = [...this.selectedIndices].sort((a, b) => a - b);
                const ranges = [];
                for (const i of sorted) {
                    const s = slots[i];
                    if (!s) continue;
                    const last = ranges[ranges.length - 1];
                    if (last && last.end === s.start) {
                        last.end = s.end;
                    } else {
                        ranges.push({ start: s.start, end: s.end });
                    }
                }
                return ranges;
            },
            summaryText() {
                return this.mergedRanges().map(r => r.start + '–' + r.end).join(', ');
            },
            slotsPayload() {
                return JSON.stringify(this.mergedRanges());
            }
        };
    };

    window.patientCombobox = function (patients, initialId) {
        const list = Array.isArray(patients) ? patients : [];
        const initId = initialId && String(initialId) !== '0' ? String(initialId) : '';
        const found = initId ? list.find(p => String(p.id) === initId) : null;

        return {
            patients: list,
            selectedId: found ? String(found.id) : '',
            query: found ? found.label : '',
            open: false,
            highlightIdx: 0,
            norm(str) {
                return String(str || '')
                    .toLowerCase()
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '');
            },
            filtered() {
                const q = this.norm(this.query).trim();
                if (!q) return this.patients;
                const sel = this.patients.find(p => String(p.id) === String(this.selectedId));
                if (sel && this.norm(sel.label) === q) {
                    return this.patients;
                }
                return this.patients.filter(p => this.norm(p.label).includes(q));
            },
            onFocus(e) {
                this.open = true;
                this.highlightIdx = 0;
                if (this.selectedId && e && e.target) {
                    setTimeout(() => e.target.select(), 10);
                }
            },
            onInput() {
                this.open = true;
                this.highlightIdx = 0;
                const q = this.norm(this.query).trim();
                const exact = this.patients.find(
                    p => this.norm(p.label) === q || this.norm(p.name) === q || String(p.phone) === q
                );
                this.selectedId = exact ? String(exact.id) : '';
            },
            select(p) {
                if (!p) return;
                this.selectedId = String(p.id);
                this.query = p.label;
                this.open = false;
            },
            clear(inputEl) {
                this.selectedId = '';
                this.query = '';
                this.open = true;
                this.highlightIdx = 0;
                if (inputEl) inputEl.focus();
            },
            moveDown() {
                const items = this.filtered();
                if (!this.open) {
                    this.open = true;
                    return;
                }
                if (items.length > 0) {
                    this.highlightIdx = (this.highlightIdx + 1) % items.length;
                }
            },
            moveUp() {
                const items = this.filtered();
                if (!this.open) {
                    this.open = true;
                    return;
                }
                if (items.length > 0) {
                    this.highlightIdx = (this.highlightIdx - 1 + items.length) % items.length;
                }
            },
            confirmHighlight() {
                const items = this.filtered();
                if (items.length > 0) {
                    const idx = Math.min(this.highlightIdx, items.length - 1);
                    this.select(items[idx]);
                }
            },
            onBlur() {
                setTimeout(() => {
                    this.open = false;
                    if (!this.selectedId && this.query.trim() !== '') {
                        const items = this.filtered();
                        if (items.length === 1) {
                            this.select(items[0]);
                        }
                    }
                }, 150);
            }
        };
    };

    window.quickStatusModal = function (cfg) {
        const opts = cfg || {};
        return {
            open: false,
            canManagePayments: !!opts.canManagePayments,
            canUploadFiles: !!opts.canUploadFiles,
            canWriteNotes: !!opts.canWriteNotes,
            appt: null,
            newStatus: 'confirmed',
            notes: '',
            payMethod: 'cash',
            payAmount: '',
            selectedFiles: [],
            openFor(detail) {
                if (!detail || !detail.id) return;
                const cur = String(detail.status || 'scheduled');
                if (cur === 'completed' || cur === 'cancelled' || cur === 'no_show') return;
                this.appt = detail;
                if (detail.targetStatus) {
                    this.newStatus = String(detail.targetStatus);
                } else if (cur === 'scheduled' || cur === 'rescheduled') {
                    this.newStatus = 'confirmed';
                } else if (cur === 'confirmed') {
                    this.newStatus = 'in_attention';
                } else if (cur === 'in_attention') {
                    this.newStatus = 'completed';
                } else {
                    this.newStatus = 'confirmed';
                }
                this.notes = '';
                const est = parseFloat(detail.estimatedPrice || 0);
                this.payAmount = est > 0 ? est.toFixed(2) : '';
                this.payMethod = this.canManagePayments ? 'cash' : 'none';
                this.selectedFiles = [];
                this.$nextTick(() => {
                    if (this.$refs.fileInput) {
                        this.$refs.fileInput.value = '';
                    }
                });
                this.open = true;
            },
            close() {
                this.open = false;
            },
            actionUrl() {
                return this.appt ? '/dashboard/agenda/citas/' + this.appt.id + '/estatus' : '#';
            },
            handleFiles(evt) {
                const files = Array.from((evt && evt.target && evt.target.files) ? evt.target.files : []);
                this.selectedFiles = [];
                files.forEach(file => {
                    const kb = Math.max(1, Math.round(file.size / 1024));
                    const sizeLabel = kb >= 1024 ? (kb / 1024).toFixed(1) + ' MB' : kb + ' KB';
                    const isImage = file.type && file.type.startsWith('image/');
                    const item = {
                        name: file.name,
                        sizeLabel: sizeLabel,
                        isImage: !!isImage,
                        isPdf: file.type === 'application/pdf' || /\.pdf$/i.test(file.name),
                        previewUrl: ''
                    };
                    this.selectedFiles.push(item);
                    if (isImage) {
                        const reader = new FileReader();
                        reader.onload = (e) => {
                            item.previewUrl = String((e && e.target && e.target.result) || '');
                        };
                        reader.readAsDataURL(file);
                    }
                });
            },
            clearFiles() {
                this.selectedFiles = [];
                if (this.$refs.fileInput) {
                    this.$refs.fileInput.value = '';
                }
            },
            canSubmit() {
                if (!this.appt || !this.newStatus) return false;
                if (this.newStatus === 'completed' && this.canManagePayments && this.payMethod !== 'none') {
                    const amt = parseFloat(this.payAmount);
                    return Number.isFinite(amt) && amt > 0;
                }
                return true;
            }
        };
    };

    (function () {
        var boostScroll = null;

        function setProgress(active) {
            var bar = document.getElementById('htmx-progress');
            if (!bar) return;
            if (active) {
                bar.classList.remove('opacity-0', 'scale-x-0');
                bar.classList.add('opacity-100', 'scale-x-75');
            } else {
                bar.classList.remove('scale-x-75');
                bar.classList.add('scale-x-100');
                setTimeout(function () {
                    var b = document.getElementById('htmx-progress');
                    if (!b) return;
                    b.classList.remove('opacity-100', 'scale-x-100');
                    b.classList.add('opacity-0', 'scale-x-0');
                }, 140);
            }
        }

        document.addEventListener('htmx:beforeRequest', function (evt) {
            setProgress(true);
            if (evt.detail && evt.detail.boosted) {
                boostScroll = { path: window.location.pathname, y: window.scrollY };
            }
        });

        document.addEventListener('htmx:afterSwap', function (evt) {
            if (!window.Alpine || !evt.detail || !evt.detail.target) return;
            var root = evt.detail.target;
            var nodes = [];
            if (root.matches && root.matches('[x-data]')) {
                nodes.push(root);
            }
            if (root.querySelectorAll) {
                nodes = nodes.concat(Array.prototype.slice.call(root.querySelectorAll('[x-data]')));
            }
            nodes.forEach(function (el) {
                if (!el._x_dataStack) {
                    try { window.Alpine.initTree(el); } catch (e) {}
                }
            });
        });

        document.addEventListener('htmx:afterSettle', function (evt) {
            setProgress(false);
            if (evt.detail && evt.detail.boosted && boostScroll) {
                var saved = boostScroll;
                boostScroll = null;
                if (window.location.pathname === saved.path) {
                    window.scrollTo(0, saved.y);
                }
            }
        });

        document.addEventListener('htmx:responseError', function () {
            boostScroll = null;
            setProgress(false);
        });
        document.addEventListener('htmx:sendError', function () {
            boostScroll = null;
            setProgress(false);
        });
    })();
</script>

<!-- Alpine: local en /vendor (funciona sin internet) -->
<script defer src="/vendor/alpine.min.js"></script>

<!-- HTMX: local en /vendor (funciona sin internet) -->
<script defer src="/vendor/htmx.min.js"></script>

<!-- Service Worker: cache de assets estáticos (Fase 3). -->
<script>
    if ('serviceWorker' in navigator) {
        if ('caches' in window) {
            caches.delete('dentalfs-v1').catch(function () {});
        }
        navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' }).then(function (reg) {
            reg.update();
        }).catch(function () {});
    }
</script>

<!-- Tokens y componentes (CSS plano: el CDN no soporta @apply) -->
<style>
    :root {
        color-scheme: light;
        --ui-font-size: 16px;
        --color-navy: #0B2447;
        --color-navy-rgb: 11 36 71;
        --color-navy-dark: #071A35;
        --color-navy-light: #12315F;
        --color-gold: #D4AF37;
        --color-gold-rgb: 212 175 55;
        --color-gold-light: #E6C97C;
        --color-gold-dark: #A8871F;
        /* Modo claro predeterminado (Azul Clínico): fondo azul grisáceo y tarjetas tintadas. */
        --color-surface: #E3EAF5;
        --color-surface-rgb: 227 234 245;
        --color-card-light: #F6F9FD;
        --color-panel-light: #FFFFFF;
        --color-input-light: #FFFFFF;
        --color-subtle-light: #EEF3FA;
        --color-line: #C7D3E4;
        --text-base: #2C3A52;
        --text-muted: #55647D;

        /* Modo oscuro predeterminado (Azul Noche): siempre independiente del tono claro. */
        --color-night: #0B1526;
        --color-night-rgb: 11 21 38;
        --color-night-card: #111E34;
        --color-night-card-rgb: 17 30 52;
        --color-night-elevated: #182A44;
        --color-night-elevated-rgb: 24 42 68;
        --color-night-text: #E2E9F3;
        --color-night-text-rgb: 226 233 243;
        --color-night-muted: #9FB0C8;
        --color-night-muted-rgb: 159 176 200;
        --color-night-line: rgb(255 255 255 / .11);
    }

    /* Tonos claros independientes (solo afectan variables de modo claro). */
    html:not(.dark)[data-light-tone="pure"] {
        --color-surface: #F3F5F8;
        --color-surface-rgb: 243 245 248;
        --color-card-light: #FFFFFF;
        --color-panel-light: #FFFFFF;
        --color-input-light: #FFFFFF;
        --color-subtle-light: #F1F5F9;
        --color-line: #D4DCE6;
        --text-base: #1E293B;
        --text-muted: #475569;
    }

    html:not(.dark)[data-light-tone="warm"] {
        --color-surface: #F3ECE0;
        --color-surface-rgb: 243 236 224;
        --color-card-light: #FBF8F2;
        --color-panel-light: #FFFDF8;
        --color-input-light: #FFFDF9;
        --color-subtle-light: #EFE6D8;
        --color-line: #D7C8B2;
        --text-base: #2E251B;
        --text-muted: #635544;
    }

    html:not(.dark)[data-light-tone="sage"] {
        --color-surface: #E2EFEA;
        --color-surface-rgb: 226 239 234;
        --color-card-light: #F5FAF8;
        --color-panel-light: #FAFCFB;
        --color-input-light: #FFFFFF;
        --color-subtle-light: #E8F3EF;
        --color-line: #B9D3C9;
        --text-base: #1B342D;
        --text-muted: #45665D;
        --color-navy: #0E322C;
        --color-navy-rgb: 14 50 44;
        --color-navy-dark: #08221D;
        --color-navy-light: #164840;
    }

    html:not(.dark)[data-light-tone="contrast"] {
        --color-surface: #FFFFFF;
        --color-surface-rgb: 255 255 255;
        --color-card-light: #FFFFFF;
        --color-panel-light: #FFFFFF;
        --color-input-light: #FFFFFF;
        --color-subtle-light: #EDF2F7;
        --color-line: #475569;
        --text-base: #090E17;
        --text-muted: #1E293B;
        --color-navy: #051329;
        --color-navy-rgb: 5 19 41;
        --color-navy-dark: #020A17;
        --color-navy-light: #0F2952;
    }

    /* Tonos oscuros independientes (solo afectan variables de modo oscuro). */
    .dark {
        color-scheme: dark;
        --text-base: #D3DCE8;
    }

    html.dark[data-dark-tone="amoled"] {
        --color-night: #000000;
        --color-night-rgb: 0 0 0;
        --color-night-card: #0B0F17;
        --color-night-card-rgb: 11 15 23;
        --color-night-elevated: #151B26;
        --color-night-elevated-rgb: 21 27 38;
        --color-night-text: #F0F6FC;
        --color-night-text-rgb: 240 246 252;
        --color-night-muted: #9CA8BA;
        --color-night-muted-rgb: 156 168 186;
        --color-night-line: rgb(255 255 255 / .16);
        --text-base: #E6EDF5;
    }

    html.dark[data-dark-tone="slate"] {
        --color-night: #17191E;
        --color-night-rgb: 23 25 30;
        --color-night-card: #21242B;
        --color-night-card-rgb: 33 36 43;
        --color-night-elevated: #2B303A;
        --color-night-elevated-rgb: 43 48 58;
        --color-night-text: #ECEEF2;
        --color-night-text-rgb: 236 238 242;
        --color-night-muted: #A4ABB8;
        --color-night-muted-rgb: 164 171 184;
        --color-night-line: rgb(255 255 255 / .12);
        --text-base: #DCE0E7;
    }

    html.dark[data-dark-tone="sepia"] {
        --color-night: #161310;
        --color-night-rgb: 22 19 16;
        --color-night-card: #211C17;
        --color-night-card-rgb: 33 28 23;
        --color-night-elevated: #2D2620;
        --color-night-elevated-rgb: 45 38 32;
        --color-night-text: #ECE4D8;
        --color-night-text-rgb: 236 228 216;
        --color-night-muted: #B8AA99;
        --color-night-muted-rgb: 184 170 153;
        --color-night-line: rgb(240 224 200 / .15);
        --text-base: #E4DBCE;
    }

    html.dark[data-dark-tone="contrast"] {
        --color-night: #05070B;
        --color-night-rgb: 5 7 11;
        --color-night-card: #0F141E;
        --color-night-card-rgb: 15 20 30;
        --color-night-elevated: #1A2333;
        --color-night-elevated-rgb: 26 35 51;
        --color-night-text: #FFFFFF;
        --color-night-text-rgb: 255 255 255;
        --color-night-muted: #CBD5E1;
        --color-night-muted-rgb: 203 213 225;
        --color-night-line: rgb(226 232 240 / .34);
        --text-base: #F8FAFC;
    }

    html {
        background-color: var(--color-surface);
        font-size: var(--ui-font-size, 16px);
        overflow-x: clip;
    }
    html.dark { background-color: var(--color-night); }

    body {
        color: var(--text-base);
        overflow-x: clip;
    }

    /* Compensación de alturas vh cuando hay zoom activo para evitar recortes en modales y agenda. */
    html[data-zoomed="true"] .min-h-screen {
        min-height: calc(100dvh / var(--ui-zoom, 1)) !important;
    }
    html[data-zoomed="true"] .max-h-\[92vh\] {
        max-height: calc(92dvh / var(--ui-zoom, 1)) !important;
    }
    html[data-zoomed="true"] .h-\[calc\(100vh-17rem\)\] {
        height: max(360px, calc((100dvh / var(--ui-zoom, 1)) - 17rem)) !important;
    }

    /* Evita el parpadeo de los elementos Alpine antes de montarse. */
    [x-cloak] { display: none !important; }

    /* Botones tactiles grandes (tablet-first): altura minima 44px. */
    .btn-touch {
        display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
        border-radius: .75rem; font-weight: 600; min-height: 44px; padding: .75rem 1rem;
        max-width: 100%; text-align: center;
        transition: background-color .15s ease, color .15s ease, transform .05s ease;
    }
    .btn-touch:active { transform: scale(.95); }
    .btn-touch-primary { background: var(--color-navy); color: #fff; }
    .btn-touch-primary:hover { background: var(--color-navy-light); }
    .dark .btn-touch-primary { border: 1px solid rgb(255 255 255 / .18); }
    /* Texto navy sobre dorado para mantener contraste. */
    .btn-touch-gold { background: var(--color-gold); color: var(--color-navy-dark); }
    .btn-touch-gold:hover { background: var(--color-gold-light); }

    .card {
        background: var(--color-card-light); border-radius: 1rem; border: 1px solid var(--color-line);
        box-shadow: 0 1px 2px rgb(0 0 0 / .05);
    }
    .dark .card { background: var(--color-night-card); border-color: var(--color-night-line); }

    /* Campos de texto destacados y adaptados al tono activo. */
    input, select, textarea { background: var(--color-input-light); }
    .dark input, .dark select, .dark textarea {
        background: var(--color-night-elevated);
        color: var(--color-night-text);
        border-color: var(--color-night-line);
    }

    /* Integración de tonos claros sobre utilidades genéricas de Tailwind. */
    html:not(.dark):not([data-light-tone="clinical"]) .bg-white:not(.tone-fixed) {
        background-color: var(--color-panel-light) !important;
    }
    html:not(.dark):not([data-light-tone="clinical"]) .bg-gray-50:not(.tone-fixed) {
        background-color: var(--color-subtle-light) !important;
    }
    html:not(.dark)[data-light-tone="contrast"] .text-gray-500:not(.tone-fixed),
    html:not(.dark)[data-light-tone="contrast"] .text-gray-600:not(.tone-fixed) {
        color: var(--text-muted) !important;
    }
    html:not(.dark)[data-light-tone="contrast"] [class*="border-gray-"]:not(.tone-fixed),
    html:not(.dark)[data-light-tone="contrast"] input,
    html:not(.dark)[data-light-tone="contrast"] select,
    html:not(.dark)[data-light-tone="contrast"] textarea {
        border-color: var(--color-line) !important;
    }

    /* Cohesión de topbar y bordes en tonos oscuros alternativos. */
    html.dark[data-dark-tone="amoled"] nav.bg-navy { background-color: #080C14 !important; }
    html.dark[data-dark-tone="slate"] nav.bg-navy { background-color: #1D212A !important; }
    html.dark[data-dark-tone="sepia"] nav.bg-navy { background-color: #241D17 !important; }
    html.dark[data-dark-tone="contrast"] nav.bg-navy { background-color: #05070B !important; }
    html.dark[data-dark-tone="contrast"] [class*="dark:border-white/"]:not(.tone-fixed) {
        border-color: var(--color-night-line) !important;
    }

    .section-title {
        font-size: 1.25rem; font-weight: 600; line-height: 1.25; color: var(--color-navy);
        border-inline-start: 4px solid var(--color-gold); padding-inline-start: .625rem;
    }
    .dark .section-title { color: var(--color-night-text); }

    /* Confort visual (cuidado de la vista): el blanco puro deslumbra en oscuro.
       !important gana al CDN de Tailwind (inyectado despues en el head). */
    .dark .dark\:text-white, .dark .dark\:text-gray-100 { color: var(--color-night-text) !important; }
    .dark input, .dark select, .dark textarea { caret-color: var(--color-gold); }
    ::selection { background-color: rgb(212 175 55 / .25); }
    .dark ::selection { background-color: rgb(212 175 55 / .35); color: var(--color-night-text); }
    body, .min-h-screen { transition: background-color .25s ease, color .25s ease, border-color .25s ease; }
</style>
